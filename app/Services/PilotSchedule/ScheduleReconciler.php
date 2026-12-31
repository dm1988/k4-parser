<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleObservationData;
use App\DTOs\ScheduleRemovalScope;
use App\DTOs\ScheduleTimeChange;
use App\Enums\ObservationDecision;
use App\Enums\ReconciliationAction;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Matches parsed observations to the owner's schedule conservatively. A stable occurrence
 * reference or a unique strong match is applied; tied candidates, a changed city pair, a
 * large time shift, or a participation change is left for the pilot to review.
 *
 * The pilot's own changes outrank later evidence: a match to an assignment the pilot removed,
 * or one that disagrees with a field the pilot corrected, is left for review rather than
 * applied, and records the pilot removed are never offered for cancellation.
 */
class ScheduleReconciler
{
    /** Departure difference still treated as the same flight. */
    private const STRONG_SHIFT_MINUTES = 360;

    /** Bounded search window around an observed departure. */
    private const CANDIDATE_WINDOW_HOURS = 18;

    /** @var array<string, list<string>> */
    private array $carriers = [];

    public function __construct(private CarrierAliases $carrierAliases, private ScheduleCorrections $corrections) {}

    /**
     * @param  list<ScheduleObservationData>  $observations
     */
    public function plan(User $user, ScheduleSourceKind $kind, array $observations, ScheduleRemovalScope $removalScope): ReconciliationPlan
    {
        if ($observations === []) {
            return new ReconciliationPlan([], []);
        }

        [$legs, $activities] = $this->candidates($user, $observations);
        $this->carriers = $this->carrierAliases->groups([
            ...$legs->pluck('carrier')->all(),
            ...array_map(static fn (ScheduleObservationData $observation): ?string => $observation->flight?->carrier, $observations),
        ]);
        $items = $this->match($observations, $kind, $legs, $activities);
        $observed = [];

        foreach ($items as $item) {
            foreach (array_filter([$item->target, ...$item->candidates]) as $record) {
                $observed[$this->reference($record)] = true;
            }
        }

        return new ReconciliationPlan($items, $this->removals($user, $removalScope, $observed));
    }

    /**
     * Match each observation to at most one record. An undecided observation holds none of its
     * candidates, so a later one can still match its own record, and is matched again whenever
     * another observation takes a record. The result therefore does not depend on which of them
     * the source lists first.
     *
     * @param  list<ScheduleObservationData>  $observations
     * @param  Collection<int, PilotFlightLeg>  $legs
     * @param  Collection<int, ScheduleActivity>  $activities
     * @return list<ReconciliationItem>
     */
    private function match(array $observations, ScheduleSourceKind $kind, Collection $legs, Collection $activities): array
    {
        $items = [];
        $claimed = [];
        $undecided = $observations;

        do {
            $claimedBefore = count($claimed);

            foreach ($undecided as $index => $observation) {
                $item = $observation->isLeg()
                    ? $this->matchLeg($observation, $kind, $legs, $claimed)
                    : $this->matchActivity($observation, $kind, $activities, $claimed);
                $items[$index] = $item;
                $match = $item->matchedRecord();

                if ($match !== null) {
                    $claimed[$this->reference($match)] = true;
                }

                if ($match !== null || $item->action !== ReconciliationAction::Review) {
                    unset($undecided[$index]);
                }
            }
        } while ($undecided !== [] && count($claimed) > $claimedBefore);

        return array_values($items);
    }

    /**
     * Load the owner's records inside the bounded window, including those the pilot removed so a
     * reimport finds them instead of adding a duplicate, plus any record sharing a stable
     * occurrence reference or calendar UID, including cancelled ones that can be reinstated.
     *
     * @param  list<ScheduleObservationData>  $observations
     * @return array{0: Collection<int, PilotFlightLeg>, 1: Collection<int, ScheduleActivity>}
     */
    private function candidates(User $user, array $observations): array
    {
        $from = min(array_map(static fn (ScheduleObservationData $observation): CarbonImmutable => $observation->interval()[0], $observations))->subHours(self::CANDIDATE_WINDOW_HOURS);
        $until = max(array_map(static fn (ScheduleObservationData $observation): CarbonImmutable => $observation->interval()[1], $observations))->addHours(self::CANDIDATE_WINDOW_HOURS);
        $uids = array_values(array_filter(array_map(static fn (ScheduleObservationData $observation): ?string => $observation->calendarUid, $observations)));
        $tripRefs = array_values(array_unique(array_filter(array_map(static fn (ScheduleObservationData $observation): ?string => $observation->tripRef, $observations))));

        $legs = $user->pilotFlightLegs()->with(['trip', 'observations'])->where('disposition', '!=', ScheduleDisposition::Duplicate)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $window) => $window->where('disposition', '!=', ScheduleDisposition::Cancelled)->whereBetween('scheduled_departure_at', [$from, $until]))
                ->orWhereIn('calendar_uid', $uids)
                ->orWhereHas('trip', fn (Builder $trip) => $trip->whereIn('occurrence_ref', $tripRefs)))
            ->orderBy('scheduled_departure_at')->orderBy('id')->get();

        $activities = $user->scheduleActivities()->where('disposition', '!=', ScheduleDisposition::Duplicate)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $window) => $window->where('disposition', '!=', ScheduleDisposition::Cancelled)->whereBetween('service_date', [$from->subDay()->startOfDay(), $until->startOfDay()]))
                ->orWhereIn('calendar_uid', $uids))
            ->orderBy('service_date')->orderBy('id')->get();

        return [$legs, $activities];
    }

    /**
     * @param  Collection<int, PilotFlightLeg>  $legs
     * @param  array<string, true>  $claimed
     */
    private function matchLeg(ScheduleObservationData $observation, ScheduleSourceKind $kind, Collection $legs, array $claimed): ReconciliationItem
    {
        $available = $legs->reject(fn (PilotFlightLeg $leg): bool => isset($claimed[$this->reference($leg)]));
        $exact = $available->filter(fn (PilotFlightLeg $leg): bool => ($observation->tripRef !== null && $observation->legSequence !== null
            && $leg->trip?->occurrence_ref === $observation->tripRef && $leg->leg_sequence === $observation->legSequence)
            || ($observation->calendarUid !== null && $leg->calendar_uid === $observation->calendarUid));

        if ($exact->count() === 1) {
            return $this->legOutcome($observation, $kind, $exact->first());
        }

        $nearby = $available->filter(fn (PilotFlightLeg $leg): bool => $leg->disposition !== ScheduleDisposition::Cancelled
            && abs($leg->scheduled_departure_at->diffInMinutes($observation->startsAt)) <= self::CANDIDATE_WINDOW_HOURS * 60);
        $strong = $nearby->filter(fn (PilotFlightLeg $leg): bool => $this->sameFlight($leg, $observation)
            && $leg->origin === $observation->origin && $leg->destination === $observation->destination
            && $leg->participation === $observation->participation
            && abs($leg->scheduled_departure_at->diffInMinutes($observation->startsAt)) <= self::STRONG_SHIFT_MINUTES);

        if ($strong->count() === 1) {
            return $this->legOutcome($observation, $kind, $strong->first());
        }

        if ($strong->count() > 1) {
            return new ReconciliationItem($observation, ReconciliationAction::Review, candidates: $strong->values()->all(),
                reason: 'Several assignments match this flight.');
        }

        $weak = $nearby->filter(fn (PilotFlightLeg $leg): bool => $this->sameFlight($leg, $observation)
            || ($leg->origin === $observation->origin && $leg->destination === $observation->destination));

        if ($weak->isNotEmpty()) {
            return new ReconciliationItem($observation, ReconciliationAction::Review, candidates: $weak->values()->all(),
                reason: $this->weakReason($weak->first(), $observation));
        }

        return new ReconciliationItem($observation, ReconciliationAction::Create);
    }

    /**
     * @param  Collection<int, ScheduleActivity>  $activities
     * @param  array<string, true>  $claimed
     */
    private function matchActivity(ScheduleObservationData $observation, ScheduleSourceKind $kind, Collection $activities, array $claimed): ReconciliationItem
    {
        $available = $activities->reject(fn (ScheduleActivity $activity): bool => isset($claimed[$this->reference($activity)]));
        $exact = $observation->calendarUid === null ? collect()
            : $available->filter(fn (ScheduleActivity $activity): bool => $activity->calendar_uid === $observation->calendarUid);

        if ($exact->count() === 1) {
            return $this->activityOutcome($observation, $kind, $exact->first());
        }

        [$start, $end] = $observation->interval();
        $overlapping = $available->filter(function (ScheduleActivity $activity) use ($observation, $start, $end): bool {
            [$activityStart, $activityEnd] = $this->activityInterval($activity);

            return $activity->disposition !== ScheduleDisposition::Cancelled
                && $activity->kind->matchFamily() === $observation->activityKind?->matchFamily()
                && ($observation->station === null || $activity->station === null || $activity->station === $observation->station)
                && ($activityStart->equalTo($start) || ($activityStart < $end && $start < $activityEnd));
        });

        if ($overlapping->count() === 1 && $this->reserveCodesDiffer($overlapping->first(), $observation)) {
            return new ReconciliationItem($observation, ReconciliationAction::Review, candidates: [$overlapping->first()],
                reason: 'The windows overlap but the codes differ: '.$observation->details['activity_code'].' in this file, '.$overlapping->first()->details['activity_code'].' on your schedule.');
        }

        if ($overlapping->count() === 1) {
            return $this->activityOutcome($observation, $kind, $overlapping->first());
        }

        if ($overlapping->count() > 1) {
            return new ReconciliationItem($observation, ReconciliationAction::Review, candidates: $overlapping->values()->all(),
                reason: 'Several assignments overlap this period.');
        }

        return new ReconciliationItem($observation, ReconciliationAction::Create);
    }

    private function legOutcome(ScheduleObservationData $observation, ScheduleSourceKind $kind, PilotFlightLeg $leg): ReconciliationItem
    {
        if (($guard = $this->pilotChangeGuard($observation, $kind, $leg)) !== null) {
            return $guard;
        }

        $changes = $this->legChanges($leg, $observation, $kind);

        return new ReconciliationItem($observation, $changes === [] ? ReconciliationAction::Unchanged : ReconciliationAction::Update, $leg, $changes,
            reason: $leg->authority->outranks($kind) ? 'Kept the '.strtolower($leg->authority->label()).' details, which take precedence.' : null,
            timeChanges: $changes === [] ? [] : $this->legTimeChanges($leg, $observation));
    }

    private function activityOutcome(ScheduleObservationData $observation, ScheduleSourceKind $kind, ScheduleActivity $activity): ReconciliationItem
    {
        if (($guard = $this->pilotChangeGuard($observation, $kind, $activity)) !== null) {
            return $guard;
        }

        $changes = $this->activityChanges($activity, $observation, $kind);

        return new ReconciliationItem($observation, $changes === [] ? ReconciliationAction::Unchanged : ReconciliationAction::Update, $activity, $changes,
            reason: $activity->authority->outranks($kind) ? 'Kept the '.strtolower($activity->authority->label()).' details, which take precedence.' : null,
            timeChanges: $changes === [] ? [] : $this->activityTimeChanges($activity, $observation));
    }

    /**
     * A review item when applying the observation would undo the pilot's removal or overwrite
     * a corrected field. Lower-authority evidence changes nothing, so it needs no review.
     */
    private function pilotChangeGuard(ScheduleObservationData $observation, ScheduleSourceKind $kind, PilotFlightLeg|ScheduleActivity $record): ?ReconciliationItem
    {
        if ($record->authority->outranks($kind)) {
            return null;
        }

        $reason = $record->disposition === ScheduleDisposition::Removed
            ? 'You removed this assignment from your schedule. Apply this item only to restore it.'
            : $this->corrections->conflictReason($record, $observation);

        return $reason === null ? null : new ReconciliationItem($observation, ReconciliationAction::Review, candidates: [$record], reason: $reason, heldForPilot: true);
    }

    /**
     * Field changes this observation would apply. Lower-authority evidence changes nothing.
     *
     * @return list<string>
     */
    public function legChanges(PilotFlightLeg $leg, ScheduleObservationData $observation, ScheduleSourceKind $kind): array
    {
        if ($leg->authority->outranks($kind)) {
            return [];
        }

        $changes = [];

        if ($leg->disposition->isOffSchedule()) {
            $changes[] = 'Reinstated';
        }

        foreach ($this->legTimeChanges($leg, $observation) as $timeChange) {
            $changes[] = $timeChange->summary();
        }

        if ($leg->origin !== $observation->origin || $leg->destination !== $observation->destination) {
            $changes[] = 'Route '.$leg->routeLabel().' → '.$observation->origin.'–'.$observation->destination;
        }

        if ($observation->flight !== null && $leg->flight_designator !== $observation->flight->display()) {
            $changes[] = 'Flight '.($leg->flight_designator ?? 'none').' → '.$observation->flight->display();
        }

        if ($observation->tailNumber !== null && $leg->tail_number !== $observation->tailNumber) {
            $changes[] = 'Tail '.($leg->tail_number ?? 'not recorded').' → '.$observation->tailNumber;
        }

        if ($observation->blockMinutes !== null && $leg->block_minutes !== $observation->blockMinutes) {
            $block = static fn (?int $minutes): string => $minutes === null ? 'not recorded' : sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
            $changes[] = 'Block '.$block($leg->block_minutes).' → '.$block($observation->blockMinutes);
        }

        if ($observation->participation !== null && $leg->participation !== $observation->participation) {
            $changes[] = $leg->participation->label().' → '.$observation->participation->label();
        }

        return [...$changes, ...$this->authorityChanges($leg, $kind)];
    }

    /**
     * Changes this observation would apply, including the title and hotel, which calendar
     * downloads show. Other details are saved without counting as a change.
     *
     * @return list<string>
     */
    public function activityChanges(ScheduleActivity $activity, ScheduleObservationData $observation, ScheduleSourceKind $kind): array
    {
        if ($activity->authority->outranks($kind)) {
            return [];
        }

        $changes = [];

        if ($activity->disposition->isOffSchedule()) {
            $changes[] = 'Reinstated';
        }

        if ($activity->kind->matchFamily() === 'off' && $observation->activityKind !== null && $activity->kind !== $observation->activityKind) {
            $changes[] = $activity->kind->label().' → '.$observation->activityKind->label();
        }

        foreach ($this->activityTimeChanges($activity, $observation) as $timeChange) {
            $changes[] = $timeChange->summary();
        }

        if ($observation->station !== null && $activity->station !== $observation->station) {
            $changes[] = 'Station '.($activity->station ?? 'unknown').' → '.$observation->station;
        }

        $title = $activity->details['title'] ?? $activity->kind->label();

        if ($title !== $observation->title) {
            $changes[] = 'Title '.$title.' → '.$observation->title;
        }

        $hotel = $activity->details['hotel'] ?? null;
        $observedHotel = $observation->details['hotel'] ?? null;

        if ($observedHotel !== null && $hotel !== $observedHotel) {
            $changes[] = 'Hotel '.($hotel ?? 'not recorded').' → '.$observedHotel;
        }

        return [...$changes, ...$this->authorityChanges($activity, $kind)];
    }

    /**
     * @return list<ScheduleTimeChange>
     */
    private function legTimeChanges(PilotFlightLeg $leg, ScheduleObservationData $observation): array
    {
        $changes = [];
        $report = $observation->reportsAt();
        $savedReport = $report === null ? null : $this->savedReport($leg);

        if ($savedReport !== null && ! $savedReport->equalTo($report)) {
            $changes[] = new ScheduleTimeChange('Report', $savedReport, $report, isReport: true);
        }

        if (! $leg->scheduled_departure_at->equalTo($observation->startsAt)) {
            $changes[] = new ScheduleTimeChange('Departure', $leg->scheduled_departure_at, $observation->startsAt);
        }

        if ($observation->endsAt !== null && ! $this->sameInstant($leg->scheduled_arrival_at, $observation->endsAt)) {
            $changes[] = new ScheduleTimeChange('Arrival', $leg->scheduled_arrival_at, $observation->endsAt);
        }

        return $changes;
    }

    /**
     * @return list<ScheduleTimeChange>
     */
    private function activityTimeChanges(ScheduleActivity $activity, ScheduleObservationData $observation): array
    {
        $changes = [];
        $isDuty = in_array($observation->activityKind, [ScheduleActivityKind::FlightDuty, ScheduleActivityKind::Duty], true);
        $isReport = $isDuty || in_array($observation->activityKind, [ScheduleActivityKind::Reserve, ScheduleActivityKind::Training], true);

        if ($activity->all_day !== $observation->allDay || ! $this->sameInstant($activity->starts_at, $observation->startsAt)) {
            $changes[] = new ScheduleTimeChange($isDuty ? 'Report' : 'Start', $activity->starts_at, $observation->startsAt, $isReport, 'all day');
        }

        if ($activity->all_day !== $observation->allDay || ! $this->sameInstant($activity->ends_at, $observation->endsAt)) {
            $changes[] = new ScheduleTimeChange($isDuty ? 'Release' : 'End', $activity->ends_at, $observation->endsAt, missing: 'all day');
        }

        return $changes;
    }

    /**
     * The report time the latest applied evidence gave for this flight. Not every source
     * prints one, so an import that omits it does not clear it.
     */
    private function savedReport(PilotFlightLeg $leg): ?CarbonImmutable
    {
        foreach ($leg->loadMissing('observations')->observations as $evidence) {
            $report = $evidence->decision === ObservationDecision::Pending || $evidence->decision === ObservationDecision::Dismissed
                ? null
                : ScheduleObservationData::fromArray($evidence->occurrence_key, $evidence->payload)->reportsAt();

            if ($report !== null) {
                return $report;
            }
        }

        return null;
    }

    /**
     * Rosters name a flight duty reserve and a plain reserve with different codes, such as
     * FDR1 and R1. With different windows they may be two assignments, so the pilot decides.
     */
    private function reserveCodesDiffer(ScheduleActivity $activity, ScheduleObservationData $observation): bool
    {
        $saved = $activity->details['activity_code'] ?? null;
        $observed = $observation->details['activity_code'] ?? null;

        return $activity->kind === ScheduleActivityKind::Reserve && $saved !== null && $observed !== null && $saved !== $observed
            && (! $this->sameInstant($activity->starts_at, $observation->startsAt) || ! $this->sameInstant($activity->ends_at, $observation->endsAt));
    }

    /**
     * @return list<string>
     */
    private function authorityChanges(PilotFlightLeg|ScheduleActivity $record, ScheduleSourceKind $kind): array
    {
        $changes = [];

        if (! $record->disposition->isOffSchedule() && $record->disposition !== $kind->disposition()) {
            $changes[] = $record->disposition->label().' → '.$kind->disposition()->label();
        }

        if ($record->authority !== $kind) {
            $changes[] = 'Source '.$record->authority->label().' → '.$kind->label();
        }

        return $changes;
    }

    /**
     * Records in the source's authoritative scope that it no longer contains. The pilot
     * approves each removal; nothing outside the scope is offered.
     *
     * @param  array<string, true>  $observed  Records the source matched or may have matched.
     * @return list<PilotFlightLeg|ScheduleActivity>
     */
    private function removals(User $user, ScheduleRemovalScope $scope, array $observed): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $legs = $user->pilotFlightLegs()->active();
        $activities = $user->scheduleActivities()->active();

        if ($scope->bidPackageId !== null) {
            $fromPackage = fn (Builder $observation) => $observation->whereHas('import', fn (Builder $import) => $import->where('bid_package_id', $scope->bidPackageId));
            $legs->where('disposition', ScheduleDisposition::Proposed)->whereHas('currentObservation', $fromPackage);
            $activities->where('disposition', ScheduleDisposition::Proposed)->whereHas('currentObservation', $fromPackage);
        } else {
            $legs->where('scheduled_departure_at', '>=', $scope->from)->where('scheduled_departure_at', '<', $scope->until);
            $activities->where(fn (Builder $query) => $query
                ->where(fn (Builder $timed) => $timed->where('all_day', false)->where('starts_at', '>=', $scope->from)->where('starts_at', '<', $scope->until))
                ->orWhere(fn (Builder $allDay) => $allDay->where('all_day', true)->whereBetween('service_date', [$scope->from->startOfDay(), $scope->until->subSecond()->startOfDay()])));
        }

        return [
            ...$legs->orderBy('scheduled_departure_at')->orderBy('id')->get()->reject(fn (PilotFlightLeg $leg): bool => isset($observed[$this->reference($leg)]))->values()->all(),
            ...$activities->orderBy('service_date')->orderBy('id')->get()->reject(fn (ScheduleActivity $activity): bool => isset($observed[$this->reference($activity)]))->values()->all(),
        ];
    }

    private function sameFlight(PilotFlightLeg $leg, ScheduleObservationData $observation): bool
    {
        if ($leg->flight_number === null || $observation->flight === null) {
            return false;
        }

        if ($leg->flight_number !== $observation->flight->number) {
            return false;
        }

        if ($leg->flight_suffix !== null && $observation->flight->suffix !== null && $leg->flight_suffix !== $observation->flight->suffix) {
            return false;
        }

        if ($leg->carrier === null || $observation->flight->carrier === null) {
            return true;
        }

        return in_array($observation->flight->carrier, $this->carriers[$leg->carrier] ?? [$leg->carrier], true);
    }

    private function weakReason(PilotFlightLeg $leg, ScheduleObservationData $observation): string
    {
        return match (true) {
            $leg->origin !== $observation->origin || $leg->destination !== $observation->destination => 'The flight number matches but the route changed.',
            $leg->participation !== $observation->participation => 'The route matches but operating or deadhead participation changed.',
            $this->sameFlight($leg, $observation) => 'The flight matches but its time moved by more than six hours.',
            default => 'The route and time match a different flight number.',
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function activityInterval(ScheduleActivity $activity): array
    {
        if ($activity->all_day || $activity->starts_at === null) {
            $day = $activity->service_date->startOfDay();

            return [$day, $day->addDay()];
        }

        return [$activity->starts_at, $activity->ends_at ?? $activity->starts_at];
    }

    private function sameInstant(?CarbonImmutable $left, ?CarbonImmutable $right): bool
    {
        return $left === null || $right === null ? $left === $right : $left->equalTo($right);
    }

    private function reference(PilotFlightLeg|ScheduleActivity $record): string
    {
        return $record::class.':'.$record->getKey();
    }
}
