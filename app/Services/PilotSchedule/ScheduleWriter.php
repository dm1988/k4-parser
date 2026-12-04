<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ReconciliationItem;
use App\DTOs\ScheduleObservationData;
use App\Enums\ObservationDecision;
use App\Enums\ReconciliationAction;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Models\Aircraft;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\ScheduleObservation;
use App\Models\ScheduleTrip;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes one reconciled observation to the owner's schedule inside the caller's transaction.
 * A created record keeps the observation as its baseline; later evidence becomes the current
 * observation. Calendar UIDs and public IDs are never rewritten.
 */
class ScheduleWriter
{
    public const DECISION_AUTO = 'auto';

    public const DECISION_NEW = 'new';

    public const DECISION_SKIP = 'skip';

    public function __construct(private ScheduleReconciler $reconciler) {}

    /**
     * Apply the planned action, or the reviewer's decision: `new`, `skip`, or a
     * `leg:{public_id}` / `activity:{public_id}` reference to the matched or candidate record.
     */
    public function apply(User $user, ScheduleImport $import, ReconciliationItem $item, string $decision, ?ScheduleObservation $record = null): ObservationDecision
    {
        $observation = $item->observation;
        $record ??= $import->observations()->create([
            'occurrence_key' => $observation->occurrenceKey,
            'subject' => $observation->subject,
            'payload' => $observation->toArray(),
            'decision' => ObservationDecision::Pending,
        ]);

        if ($decision === self::DECISION_AUTO && $item->action === ReconciliationAction::Review) {
            $decision = self::DECISION_SKIP;
        }

        if ($decision === self::DECISION_SKIP) {
            $record->update(['decision' => ObservationDecision::Pending, 'decided_at' => null]);

            return ObservationDecision::Pending;
        }

        $target = match (true) {
            $decision === self::DECISION_NEW => null,
            $decision === self::DECISION_AUTO => $item->target,
            default => $this->chosenTarget($item, $decision),
        };

        if ($decision === self::DECISION_AUTO && $item->action === ReconciliationAction::Create) {
            $target = null;
        }

        $kind = $import->source_kind;
        $outcome = $observation->isLeg()
            ? $this->writeLeg($user, $kind, $observation, $target instanceof PilotFlightLeg ? $target : null, $record)
            : $this->writeActivity($user, $kind, $observation, $target instanceof ScheduleActivity ? $target : null, $record);

        $record->update([
            'decision' => $outcome['decision'],
            'pilot_flight_leg_id' => $outcome['record'] instanceof PilotFlightLeg ? $outcome['record']->id : null,
            'schedule_activity_id' => $outcome['record'] instanceof ScheduleActivity ? $outcome['record']->id : null,
            'decided_at' => now(),
        ]);

        return $outcome['decision'];
    }

    public function cancel(PilotFlightLeg|ScheduleActivity $record): void
    {
        $record->update(['disposition' => ScheduleDisposition::Cancelled, 'revision' => $record->revision + 1]);
    }

    private function chosenTarget(ReconciliationItem $item, string $decision): PilotFlightLeg|ScheduleActivity
    {
        foreach (array_filter([$item->target, ...$item->candidates]) as $record) {
            if ($decision === $this->decisionReference($record)) {
                return $record;
            }
        }

        throw ValidationException::withMessages(['decisions' => 'Choose one of the listed assignments for '.$item->observation->label().'.']);
    }

    public function decisionReference(PilotFlightLeg|ScheduleActivity $record): string
    {
        return ($record instanceof PilotFlightLeg ? 'leg:' : 'activity:').$record->public_id;
    }

    /**
     * @return array{decision: ObservationDecision, record: PilotFlightLeg}
     */
    private function writeLeg(User $user, ScheduleSourceKind $kind, ScheduleObservationData $observation, ?PilotFlightLeg $leg, ScheduleObservation $record): array
    {
        $trip = $this->trip($user, $observation);
        $attributes = [
            'schedule_trip_id' => $trip->id ?? $leg?->schedule_trip_id,
            'leg_sequence' => $observation->legSequence ?? $leg?->leg_sequence,
            'carrier' => $observation->flight->carrier ?? $leg?->carrier,
            'flight_number' => $observation->flight->number ?? $leg?->flight_number,
            'flight_suffix' => $observation->flight->suffix ?? $leg?->flight_suffix,
            'flight_designator' => $observation->flight?->display() ?? $leg?->flight_designator,
            'origin' => $observation->origin,
            'destination' => $observation->destination,
            'service_date' => $observation->startsAt?->toDateString() ?? $observation->serviceDate,
            'scheduled_departure_at' => $observation->startsAt,
            'scheduled_arrival_at' => $observation->endsAt,
            'block_minutes' => $observation->blockMinutes ?? $leg?->block_minutes,
            'tail_number' => $observation->tailNumber ?? $leg?->tail_number,
            'participation' => $observation->participation,
            'disposition' => $kind->disposition(),
            'authority' => $kind,
            'current_observation_id' => $record->id,
        ];
        $attributes['aircraft_id'] = $this->aircraftId($attributes['tail_number']);

        if ($leg === null) {
            $publicId = strtolower((string) Str::ulid());
            $leg = $user->pilotFlightLegs()->make([...$attributes,
                'calendar_uid' => $this->calendarUid($user, $observation, 'leg', $publicId),
                'baseline_observation_id' => $record->id,
            ]);
            $leg->public_id = $publicId;
            $leg->save();

            return ['decision' => ObservationDecision::Created, 'record' => $leg];
        }

        $changes = $this->reconciler->legChanges($leg, $observation, $kind);

        if ($leg->authority->outranks($kind) || $changes === []) {
            $leg->update(array_filter([
                'baseline_observation_id' => $leg->baseline_observation_id ?? $record->id,
                'current_observation_id' => $leg->authority->outranks($kind) ? null : $record->id,
            ]));

            return ['decision' => ObservationDecision::Unchanged, 'record' => $leg];
        }

        $leg->update([...$attributes, 'revision' => $leg->revision + 1, 'baseline_observation_id' => $leg->baseline_observation_id ?? $record->id]);

        return ['decision' => ObservationDecision::Updated, 'record' => $leg];
    }

    /**
     * @return array{decision: ObservationDecision, record: ScheduleActivity}
     */
    private function writeActivity(User $user, ScheduleSourceKind $kind, ScheduleObservationData $observation, ?ScheduleActivity $activity, ScheduleObservation $record): array
    {
        $trip = $this->trip($user, $observation);
        $observedKind = $observation->activityKind ?? ScheduleActivityKind::Duty;
        $attributes = [
            'schedule_trip_id' => $trip->id ?? $activity?->schedule_trip_id,
            'kind' => $activity !== null && $activity->kind === ScheduleActivityKind::FlightDuty && $observedKind === ScheduleActivityKind::Duty ? $activity->kind : $observedKind,
            'station' => $observation->station ?? $activity?->station,
            'starts_at' => $observation->allDay ? null : $observation->startsAt,
            'ends_at' => $observation->allDay ? null : $observation->endsAt,
            'service_date' => $observation->serviceDate,
            'all_day' => $observation->allDay,
            'details' => [...($activity->details ?? []), ...$observation->details, 'title' => $observation->title],
            'disposition' => $kind->disposition(),
            'authority' => $kind,
            'current_observation_id' => $record->id,
        ];

        if ($activity === null) {
            $publicId = strtolower((string) Str::ulid());
            $activity = $user->scheduleActivities()->make([...$attributes,
                'calendar_uid' => $this->calendarUid($user, $observation, 'activity', $publicId),
                'baseline_observation_id' => $record->id,
            ]);
            $activity->public_id = $publicId;
            $activity->save();

            return ['decision' => ObservationDecision::Created, 'record' => $activity];
        }

        $changes = $this->reconciler->activityChanges($activity, $observation, $kind);

        if ($activity->authority->outranks($kind) || $changes === []) {
            $activity->update(array_filter([
                'baseline_observation_id' => $activity->baseline_observation_id ?? $record->id,
                'current_observation_id' => $activity->authority->outranks($kind) ? null : $record->id,
            ]));

            return ['decision' => ObservationDecision::Unchanged, 'record' => $activity];
        }

        $activity->update([...$attributes, 'revision' => $activity->revision + 1, 'baseline_observation_id' => $activity->baseline_observation_id ?? $record->id]);

        return ['decision' => ObservationDecision::Updated, 'record' => $activity];
    }

    private function trip(User $user, ScheduleObservationData $observation): ?ScheduleTrip
    {
        if ($observation->tripRef === null) {
            return null;
        }

        $date = $observation->interval()[0]->toDateString();
        $trip = $user->scheduleTrips()->firstOrCreate(['occurrence_ref' => $observation->tripRef], [
            'pairing_code' => $observation->pairingCode,
            'source_period' => $observation->sourcePeriod,
            'starts_on' => $date,
            'ends_on' => $date,
        ]);
        $endDate = $observation->interval()[1]->subSecond()->toDateString();

        if ($trip->starts_on === null || $trip->starts_on->toDateString() > $date || $trip->ends_on === null || $trip->ends_on->toDateString() < $endDate) {
            $trip->update([
                'starts_on' => min(array_filter([$trip->starts_on?->toDateString(), $date])),
                'ends_on' => max(array_filter([$trip->ends_on?->toDateString(), $endDate])),
            ]);
        }

        return $trip;
    }

    /**
     * Reuse a bid or award event UID when the same occurrence was proven by the package; a
     * roster-only record derives its UID from its own public ID.
     */
    private function calendarUid(User $user, ScheduleObservationData $observation, string $subject, string $publicId): string
    {
        $proposed = $observation->calendarUid;
        $table = $subject === 'leg' ? $user->pilotFlightLegs() : $user->scheduleActivities();

        if ($proposed !== null && ! $table->where('calendar_uid', $proposed)->exists()) {
            return $proposed;
        }

        return hash('sha256', 'pilot-schedule:'.$subject.':'.$publicId);
    }

    private function aircraftId(?string $tail): ?int
    {
        return $tail === null ? null : Aircraft::query()->where('tail_number', $tail)->value('id');
    }
}
