<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleObservationData;
use App\Enums\ObservationDecision;
use App\Enums\ReconciliationAction;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleCorrectionAction;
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
 * observation. Calendar UIDs and public IDs are never rewritten. Applying evidence settles
 * each corrected field it reports; when the pilot chose to apply it over a correction or a
 * removal, that choice is added to the record's correction history.
 */
class ScheduleWriter
{
    public const DECISION_AUTO = 'auto';

    public const DECISION_NEW = 'new';

    public const DECISION_SKIP = 'skip';

    public function __construct(private ScheduleReconciler $reconciler, private ScheduleCorrections $corrections) {}

    /**
     * Apply the planned action, or the reviewer's decision: `new`, `skip`, or a
     * `leg:{public_id}` / `activity:{public_id}` reference to the matched or candidate record.
     *
     * @param  array<string, int>  $joinedTrips  Trip IDs keyed by trip reference, from `joinedTrips()`.
     */
    public function apply(User $user, ScheduleImport $import, ReconciliationItem $item, string $decision, ?ScheduleObservation $record = null, array $joinedTrips = []): ObservationDecision
    {
        $observation = $item->observation;
        $record ??= $import->observations()->create([
            'occurrence_key' => $observation->occurrenceKey,
            'subject' => $observation->subject,
            'payload' => $observation->toArray(),
            'decision' => ObservationDecision::Pending,
        ]);

        if ($this->skips($item, $decision)) {
            $record->update(['decision' => ObservationDecision::Pending, 'decided_at' => null]);

            return ObservationDecision::Pending;
        }

        $target = $this->target($item, $decision);
        $kind = $import->source_kind;
        $outcome = $observation->isLeg()
            ? $this->writeLeg($user, $kind, $observation, $target instanceof PilotFlightLeg ? $target : null, $record, $joinedTrips)
            : $this->writeActivity($user, $kind, $observation, $target instanceof ScheduleActivity ? $target : null, $record, $joinedTrips);

        $record->update([
            'decision' => $outcome['decision'],
            'pilot_flight_leg_id' => $outcome['record'] instanceof PilotFlightLeg ? $outcome['record']->id : null,
            'schedule_activity_id' => $outcome['record'] instanceof ScheduleActivity ? $outcome['record']->id : null,
            'decided_at' => now(),
        ]);

        return $outcome['decision'];
    }

    /**
     * The decision an import applies to a plan item: the planned action, or for an item that
     * needs review, the reviewer's choice and otherwise skip.
     *
     * @param  array<string, string>  $decisions  Reviewer choices keyed by occurrence key.
     */
    public function decisionFor(ReconciliationItem $item, array $decisions): string
    {
        return $item->action === ReconciliationAction::Review
            ? ($decisions[$item->observation->occurrenceKey] ?? self::DECISION_SKIP)
            : self::DECISION_AUTO;
    }

    /**
     * Undecided items can list the same candidate, but only one of them can update it.
     *
     * @param  list<ReconciliationItem>  $items
     * @param  array<string, string>  $decisions  Reviewer choices keyed by occurrence key.
     */
    public function ensureDistinctTargets(array $items, array $decisions): void
    {
        $chosen = [];

        foreach ($items as $item) {
            $decision = $this->decisionFor($item, $decisions);
            $target = $this->skips($item, $decision) ? null : $this->target($item, $decision);

            if ($target === null) {
                continue;
            }

            $reference = $this->decisionReference($target);

            if (isset($chosen[$reference])) {
                throw ValidationException::withMessages(['decisions' => 'Two items cannot update the same assignment. Choose a different option for '.$item->observation->label().'.']);
            }

            $chosen[$reference] = true;
        }
    }

    /**
     * The trips that the plan's trip references join. When an observation updates a record
     * that another kind of source already filed under a trip, its trip reference joins that
     * trip, so the rest of the source's trip lands there too. A partial roster therefore never
     * splits a trip the award filed between the award's trip and a roster trip.
     *
     * @param  list<ReconciliationItem>  $items
     * @param  array<string, string>  $decisions  Reviewer choices keyed by occurrence key.
     * @return array<string, int> Trip IDs keyed by trip reference.
     */
    public function joinedTrips(array $items, array $decisions): array
    {
        $joined = [];

        foreach ($items as $item) {
            $reference = $item->observation->tripRef;
            $decision = $this->decisionFor($item, $decisions);

            if ($reference === null || isset($joined[$reference]) || $this->skips($item, $decision)) {
                continue;
            }

            $trip = $this->target($item, $decision)?->trip;

            if ($trip !== null && ! self::sameSourceFamily($trip->occurrence_ref, $reference)) {
                $joined[$reference] = $trip->id;
            }
        }

        return $joined;
    }

    public function cancel(PilotFlightLeg|ScheduleActivity $record): void
    {
        $record->update(['disposition' => ScheduleDisposition::Cancelled, 'revision' => $record->revision + 1]);
    }

    private function skips(ReconciliationItem $item, string $decision): bool
    {
        return $decision === self::DECISION_SKIP || ($decision === self::DECISION_AUTO && $item->action === ReconciliationAction::Review);
    }

    /**
     * The saved record a decision updates, or null when it creates one.
     */
    private function target(ReconciliationItem $item, string $decision): PilotFlightLeg|ScheduleActivity|null
    {
        return match (true) {
            $decision === self::DECISION_NEW => null,
            $decision === self::DECISION_AUTO => $item->action === ReconciliationAction::Create ? null : $item->target,
            default => $this->chosenTarget($item, $decision),
        };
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

    /**
     * The changes a decision is about to make to a saved record, for the import's receipt.
     *
     * @return list<string>
     */
    public function plannedChanges(ReconciliationItem $item, string $decision, ScheduleSourceKind $kind): array
    {
        $target = $this->skips($item, $decision) ? null : $this->target($item, $decision);

        return match (true) {
            $target instanceof PilotFlightLeg => $this->reconciler->legChanges($target, $item->observation, $kind),
            $target instanceof ScheduleActivity => $this->reconciler->activityChanges($target, $item->observation, $kind),
            default => [],
        };
    }

    /**
     * A saved assignment with its planned UTC time.
     */
    public function describe(PilotFlightLeg|ScheduleActivity $record): string
    {
        if ($record instanceof PilotFlightLeg) {
            return $record->displayDesignator().' '.$record->routeLabel().' · '.$record->scheduled_departure_at->utc()->format('M j H:i').'Z';
        }

        return ($record->details['title'] ?? $record->kind->label()).' · '
            .($record->starts_at !== null ? $record->starts_at->utc()->format('M j H:i').'Z' : $record->service_date->format('M j').' all day');
    }

    public function decisionReference(PilotFlightLeg|ScheduleActivity $record): string
    {
        return ($record instanceof PilotFlightLeg ? 'leg:' : 'activity:').$record->public_id;
    }

    /**
     * @param  array<string, int>  $joinedTrips
     * @return array{decision: ObservationDecision, record: PilotFlightLeg}
     */
    private function writeLeg(User $user, ScheduleSourceKind $kind, ScheduleObservationData $observation, ?PilotFlightLeg $leg, ScheduleObservation $record, array $joinedTrips): array
    {
        $trip = $this->trip($user, $observation, $leg, $joinedTrips);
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

            if (! $leg->authority->outranks($kind)) {
                $leg->update(['corrected_fields' => $this->corrections->remainingAfter($leg, $observation)]);
            }

            return ['decision' => ObservationDecision::Unchanged, 'record' => $leg];
        }

        $accepted = $this->acceptedOverPilot($leg, $observation, $kind);
        $leg->update([...$attributes, 'corrected_fields' => $this->corrections->remainingAfter($leg, $observation), 'revision' => $leg->revision + 1, 'baseline_observation_id' => $leg->baseline_observation_id ?? $record->id]);
        $this->recordAccepted($leg, $accepted, $record);

        return ['decision' => ObservationDecision::Updated, 'record' => $leg];
    }

    /**
     * @param  array<string, int>  $joinedTrips
     * @return array{decision: ObservationDecision, record: ScheduleActivity}
     */
    private function writeActivity(User $user, ScheduleSourceKind $kind, ScheduleObservationData $observation, ?ScheduleActivity $activity, ScheduleObservation $record, array $joinedTrips): array
    {
        $trip = $this->trip($user, $observation, $activity, $joinedTrips);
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

            if (! $activity->authority->outranks($kind)) {
                $activity->update(['details' => $attributes['details'], 'corrected_fields' => $this->corrections->remainingAfter($activity, $observation)]);
            }

            return ['decision' => ObservationDecision::Unchanged, 'record' => $activity];
        }

        $accepted = $this->acceptedOverPilot($activity, $observation, $kind);
        $activity->update([...$attributes, 'corrected_fields' => $this->corrections->remainingAfter($activity, $observation), 'revision' => $activity->revision + 1, 'baseline_observation_id' => $activity->baseline_observation_id ?? $record->id]);
        $this->recordAccepted($activity, $accepted, $record);

        return ['decision' => ObservationDecision::Updated, 'record' => $activity];
    }

    /**
     * The pilot's corrections and removal that applying this observation overrides. The
     * reconciler leaves such a match for review, so it is only applied by the pilot's choice.
     *
     * @return array<string, array{from: ?string, to: ?string}>
     */
    private function acceptedOverPilot(PilotFlightLeg|ScheduleActivity $target, ScheduleObservationData $observation, ScheduleSourceKind $kind): array
    {
        $changes = [];

        foreach ($this->corrections->conflicts($target, $observation) as $field) {
            $changes[$field] = ['from' => $this->corrections->current($target, $field), 'to' => $this->corrections->observed($observation, $field)];
        }

        if ($target->disposition === ScheduleDisposition::Removed) {
            $changes['disposition'] = ['from' => ScheduleDisposition::Removed->value, 'to' => $kind->disposition()->value];
        }

        return $changes;
    }

    /**
     * @param  array<string, array{from: ?string, to: ?string}>  $accepted
     */
    private function recordAccepted(PilotFlightLeg|ScheduleActivity $target, array $accepted, ScheduleObservation $record): void
    {
        if ($accepted !== []) {
            $this->corrections->record($target, ScheduleCorrectionAction::ImportAccepted, $accepted, import: $record->import);
        }
    }

    /**
     * The trip an observation files its record under. A record stays in a trip that another
     * kind of source filed, and a reference joined to such a trip lands there; otherwise the
     * trip reference names the trip, so a new pairing from the same kind of source refiles it.
     *
     * @param  array<string, int>  $joinedTrips
     */
    private function trip(User $user, ScheduleObservationData $observation, PilotFlightLeg|ScheduleActivity|null $existing, array $joinedTrips): ?ScheduleTrip
    {
        if ($observation->tripRef === null) {
            return null;
        }

        $date = $observation->interval()[0]->toDateString();
        $current = $existing?->trip;
        $trip = match (true) {
            $current !== null && ! self::sameSourceFamily($current->occurrence_ref, $observation->tripRef) => $current,
            isset($joinedTrips[$observation->tripRef]) => $user->scheduleTrips()->findOrFail($joinedTrips[$observation->tripRef]),
            default => $user->scheduleTrips()->firstOrCreate(['occurrence_ref' => $observation->tripRef], [
                'pairing_code' => $observation->pairingCode,
                'source_period' => $observation->sourcePeriod,
                'starts_on' => $date,
                'ends_on' => $date,
            ]),
        };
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
     * Whether two trip references come from the same kind of source, such as `roster:` or `bids:`.
     */
    private static function sameSourceFamily(string $reference, string $otherReference): bool
    {
        return Str::before($reference, ':') === Str::before($otherReference, ':');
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
