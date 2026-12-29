<?php

namespace App\Actions\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleCorrectionAction;
use App\Models\Aircraft;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use App\Models\User;
use App\Services\PilotSchedule\DutyLegLinker;
use App\Services\PilotSchedule\LayoverArrivals;
use App\Services\PilotSchedule\ScheduleCorrections;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the pilot's correction of an assignment on the active schedule. The imported
 * observations stay as they were; each corrected field remembers the value the import had
 * saved, and the change is appended to the assignment's history. Setting a field back to
 * its imported value withdraws that field's correction.
 */
class CorrectScheduleAssignment
{
    public function __construct(
        private ScheduleCorrections $corrections,
        private DutyLegLinker $dutyLegLinker,
        private LayoverArrivals $layoverArrivals,
    ) {}

    /**
     * @param  array<string, ?string>  $values  Validated input keyed by correctable field; instants as UTC `Y-m-d\TH:i`.
     * @return ScheduleCorrection|null The history entry, or null when nothing changed.
     */
    public function handle(User $user, PilotFlightLeg|ScheduleActivity $record, int $expectedRevision, array $values, ?string $reason = null): ?ScheduleCorrection
    {
        return DB::transaction(function () use ($user, $record, $expectedRevision, $values, $reason): ?ScheduleCorrection {
            $record = $this->corrections->lockedForChange($user, $record, $expectedRevision);

            if ($record->disposition->isOffSchedule()) {
                throw ValidationException::withMessages(['correction' => 'Restore this assignment before correcting it.']);
            }

            $fields = array_keys($this->corrections->fields($record));
            $before = array_combine($fields, array_map(fn (string $field): ?string => $this->corrections->current($record, $field), $fields));
            $interval = DutyLegLinker::interval($record);

            $record->fill($record instanceof PilotFlightLeg ? $this->legAttributes($record, $values) : $this->activityAttributes($record, $values));

            $changes = [];
            $corrected = $record->corrected_fields ?? [];

            foreach ($fields as $field) {
                $after = $this->corrections->current($record, $field);

                if ($after === $before[$field]) {
                    continue;
                }

                $changes[$field] = ['from' => $before[$field], 'to' => $after];

                if (! array_key_exists($field, $corrected)) {
                    $corrected[$field] = $before[$field];
                } elseif ($corrected[$field] === $after) {
                    unset($corrected[$field]);
                }
            }

            if ($changes === []) {
                return null;
            }

            $record->fill(['corrected_fields' => $corrected === [] ? null : $corrected, 'revision' => $record->revision + 1])->save();
            $this->layoverArrivals->alignAround($user, [DutyLegLinker::interval($record)]);
            $this->dutyLegLinker->linkAround($user, [$interval, DutyLegLinker::interval($record)]);

            return $this->corrections->record($record, ScheduleCorrectionAction::Corrected, $changes, $reason);
        });
    }

    /**
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     */
    private function legAttributes(PilotFlightLeg $leg, array $values): array
    {
        $departure = CarbonImmutable::parse((string) $values['scheduled_departure_at'], 'UTC');
        $arrival = ($values['scheduled_arrival_at'] ?? null) === null ? null : CarbonImmutable::parse($values['scheduled_arrival_at'], 'UTC');
        $tail = ScheduleObservationNormalizer::tail($values['tail_number'] ?? null);
        $attributes = [
            'origin' => ScheduleObservationNormalizer::airport($values['origin'] ?? null) ?? $leg->origin,
            'destination' => ScheduleObservationNormalizer::airport($values['destination'] ?? null) ?? $leg->destination,
            'scheduled_departure_at' => $departure,
            'scheduled_arrival_at' => $arrival,
            'service_date' => $departure->toDateString(),
            'tail_number' => $tail,
            'participation' => FlightParticipation::from((string) $values['participation']),
        ];

        $flight = FlightDesignator::parse($values['flight_designator'] ?? null);

        // An unchanged designator keeps the stored carrier and suffix parts as imported.
        if ($flight?->display() !== $leg->flight_designator) {
            $attributes += ['carrier' => $flight?->carrier, 'flight_number' => $flight?->number, 'flight_suffix' => $flight?->suffix, 'flight_designator' => $flight?->display()];
        }

        if ($tail !== $leg->tail_number) {
            $attributes['aircraft_id'] = $tail === null ? null : Aircraft::query()->where('tail_number', $tail)->value('id');
        }

        if (! $departure->equalTo($leg->scheduled_departure_at) || $arrival?->getTimestamp() !== $leg->scheduled_arrival_at?->getTimestamp()) {
            $attributes['block_minutes'] = $arrival === null ? null : (int) $departure->diffInMinutes($arrival);
        }

        return $attributes;
    }

    /**
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     */
    private function activityAttributes(ScheduleActivity $activity, array $values): array
    {
        $station = ['station' => ScheduleObservationNormalizer::airport($values['station'] ?? null)];

        if ($activity->all_day || $activity->starts_at === null) {
            return [...$station, 'service_date' => (string) $values['service_date']];
        }

        $start = CarbonImmutable::parse((string) $values['starts_at'], 'UTC');

        return [...$station,
            'starts_at' => $start,
            'ends_at' => ($values['ends_at'] ?? null) === null ? null : CarbonImmutable::parse($values['ends_at'], 'UTC'),
            'service_date' => $start->toDateString(),
        ];
    }
}
