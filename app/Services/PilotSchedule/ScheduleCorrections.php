<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleObservationData;
use App\Enums\FlightParticipation;
use App\Enums\ScheduleCorrectionAction;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use App\Models\ScheduleImport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fields a pilot can correct on a saved assignment and how their values compare. Values
 * are normalized to strings (UTC `Y-m-d\TH:i\Z` instants, `Y-m-d` dates, enum values), so a
 * correction, an import, and the history entry describe a field the same way.
 *
 * A corrected field keeps the value the import had saved before the correction. A later
 * import that disagrees with a corrected field waits for the pilot's review, and an import
 * the pilot applies settles each corrected field it observes.
 */
class ScheduleCorrections
{
    /** Correctable flight fields with their labels, in display order. */
    public const LEG_FIELDS = [
        'flight_designator' => 'Flight',
        'origin' => 'From',
        'destination' => 'To',
        'scheduled_departure_at' => 'Departure',
        'scheduled_arrival_at' => 'Arrival',
        'tail_number' => 'Tail',
        'participation' => 'Participation',
    ];

    /** Correctable activity fields with their labels, in display order. */
    public const ACTIVITY_FIELDS = [
        'service_date' => 'Date',
        'starts_at' => 'Start',
        'ends_at' => 'End',
        'station' => 'Station',
    ];

    private const INSTANT_FIELDS = ['scheduled_departure_at', 'scheduled_arrival_at', 'starts_at', 'ends_at'];

    /**
     * @return array<string, string>
     */
    public function fields(PilotFlightLeg|ScheduleActivity $record): array
    {
        return $record instanceof PilotFlightLeg ? self::LEG_FIELDS : self::ACTIVITY_FIELDS;
    }

    public function label(string $field): string
    {
        return self::LEG_FIELDS[$field] ?? self::ACTIVITY_FIELDS[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * The record's saved value of a correctable field.
     */
    public function current(PilotFlightLeg|ScheduleActivity $record, string $field): ?string
    {
        return $this->normalize($field, $record->getAttribute($field));
    }

    /**
     * The value an observation reports for a field, or null when it reports none.
     */
    public function observed(ScheduleObservationData $observation, string $field): ?string
    {
        return $this->normalize($field, match ($field) {
            'flight_designator' => $observation->flight?->display(),
            'origin' => $observation->origin,
            'destination' => $observation->destination,
            'scheduled_departure_at' => $observation->startsAt,
            'scheduled_arrival_at' => $observation->endsAt,
            'tail_number' => $observation->tailNumber,
            'participation' => $observation->participation,
            'service_date' => $observation->serviceDate,
            'starts_at' => $observation->allDay ? null : $observation->startsAt,
            'ends_at' => $observation->allDay ? null : $observation->endsAt,
            'station' => $observation->station,
            default => null,
        });
    }

    /**
     * Corrected fields that the observation reports with a different value.
     *
     * @return list<string>
     */
    public function conflicts(PilotFlightLeg|ScheduleActivity $record, ScheduleObservationData $observation): array
    {
        return array_values(array_filter(array_keys($record->corrected_fields ?? []), function (string $field) use ($record, $observation): bool {
            $observed = $this->observed($observation, $field);

            return $observed !== null && $observed !== $this->current($record, $field);
        }));
    }

    /**
     * The corrected fields left after the pilot applies an observation: each field the
     * observation reports is now imported evidence again.
     *
     * @return array<string, ?string>|null
     */
    public function remainingAfter(PilotFlightLeg|ScheduleActivity $record, ScheduleObservationData $observation): ?array
    {
        $remaining = array_filter($record->corrected_fields ?? [], fn (?string $imported, string $field): bool => $this->observed($observation, $field) === null, ARRAY_FILTER_USE_BOTH);

        return $remaining === [] ? null : $remaining;
    }

    /**
     * A one-line description of how an observation differs from the pilot's corrections.
     */
    public function conflictReason(PilotFlightLeg|ScheduleActivity $record, ScheduleObservationData $observation): ?string
    {
        $conflicts = $this->conflicts($record, $observation);

        if ($conflicts === []) {
            return null;
        }

        return 'Differs from your correction: '.implode('; ', array_map(fn (string $field): string => $this->label($field).' '
            .$this->display($field, $this->current($record, $field)).' (yours) vs '
            .$this->display($field, $this->observed($observation, $field)).' (this import)', $conflicts)).'.';
    }

    /**
     * A normalized value for display.
     */
    public function display(string $field, ?string $value): string
    {
        return match (true) {
            $value === null => 'not recorded',
            in_array($field, self::INSTANT_FIELDS, true) => CarbonImmutable::parse($value, 'UTC')->format('M j H:i').'Z',
            $field === 'service_date' => CarbonImmutable::parse($value, 'UTC')->format('M j'),
            $field === 'participation' => FlightParticipation::tryFrom($value)?->label() ?? $value,
            default => $value,
        };
    }

    /**
     * The owner's record, re-read under the owner's write lock, still at the revision the
     * pilot reviewed.
     *
     * @template TRecord of PilotFlightLeg|ScheduleActivity
     *
     * @param  TRecord  $record
     * @return TRecord
     */
    public function lockedForChange(User $user, PilotFlightLeg|ScheduleActivity $record, int $expectedRevision): PilotFlightLeg|ScheduleActivity
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
        }

        $query = $record instanceof PilotFlightLeg ? $user->pilotFlightLegs() : $user->scheduleActivities();
        $locked = $query->lockForUpdate()->findOrFail($record->getKey());

        if ($locked->revision !== $expectedRevision) {
            throw ValidationException::withMessages(['correction' => 'This assignment changed after you opened it. Review the current details and try again.']);
        }

        return $locked;
    }

    /**
     * Append an entry to the record's correction history.
     *
     * @param  array<string, array{from: ?string, to: ?string}>  $changes
     */
    public function record(PilotFlightLeg|ScheduleActivity $record, ScheduleCorrectionAction $action, array $changes, ?string $reason = null, ?ScheduleImport $import = null): ScheduleCorrection
    {
        return ScheduleCorrection::query()->create([
            'user_id' => $record->user_id,
            'pilot_flight_leg_id' => $record instanceof PilotFlightLeg ? $record->id : null,
            'schedule_activity_id' => $record instanceof ScheduleActivity ? $record->id : null,
            'schedule_import_id' => $import?->id,
            'action' => $action,
            'changes' => $changes,
            'reason' => $reason === null || trim($reason) === '' ? null : trim($reason),
            'record_revision' => $record->revision,
        ]);
    }

    private function normalize(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            $value instanceof FlightParticipation => $value->value,
            $value instanceof CarbonInterface => $value->utc()->format($field === 'service_date' ? 'Y-m-d' : 'Y-m-d\TH:i\Z'),
            default => (string) $value,
        };
    }
}
