<?php

namespace App\Services\PayAudit;

use App\Enums\LogbookEntryKind;
use App\Enums\PayAuditInputType;
use App\Models\CompensationPeriodRevision;
use App\Models\LogbookEntryRevision;
use App\Models\PayAuditInput;
use App\Models\User;
use App\Services\Logbook\LogbookTotals;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reads the pilot's current confirmed logbook revisions for a pay audit. It never writes to the
 * logbook. Each activity records whether it counts toward the compensation context, its actual
 * block basis, its departure day and the published month that day falls in. Flights on the same
 * schedule trip as a selected flight are loaded as context so a duty crossing the selection edge
 * stays visible.
 *
 * @phpstan-type Activity array{
 *     entry_id: int,
 *     entry_public_id: string,
 *     revision_id: int,
 *     revision_number: int,
 *     amending: bool,
 *     kind: string,
 *     flight_date: string,
 *     departure_date: string,
 *     designator: ?string,
 *     route: ?string,
 *     tail_number: ?string,
 *     aircraft_type: ?string,
 *     out_at: ?string,
 *     in_at: ?string,
 *     scope: 'in_range'|'context',
 *     completed: bool,
 *     inclusion: 'included'|'excluded'|'needs_review'|'separate_rule',
 *     inclusion_reason: string,
 *     block_state: 'known'|'needs_evidence'|'not_applicable',
 *     block_basis: ?string,
 *     block_seconds: ?int,
 *     reported_total_seconds: ?int,
 *     total_difference_seconds: ?int,
 *     block_note: ?string,
 *     leg_public_id: ?string,
 *     leg_id: ?int,
 *     leg_revision: ?int,
 *     leg_sequence: ?int,
 *     participation: ?string,
 *     scheduled_departure_at: ?string,
 *     scheduled_arrival_at: ?string,
 *     scheduled_seconds: ?int,
 *     trip: ?array{id: int, pairing: ?string, starts_on: string, ends_on: string},
 *     attributed_period: ?string,
 *     attribution: 'departure_day'|'conditional'|'no_published_month',
 *     attribution_note: ?string,
 *     input_ids: list<int>
 * }
 */
class ConfirmedFlightAdapter
{
    /** Changes when the classification or block logic changes, so saved runs name it. */
    public const VERSION = 'confirmed-logbook-3';

    /**
     * The current confirmed revisions dated in a range, and the others on their schedule trips.
     * Read once for the widest range an audit needs, they serve every range inside it.
     *
     * @return Collection<int, LogbookEntryRevision>
     */
    public function revisions(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $selected = LogbookTotals::confirmedRevisions($user)
            ->select('logbook_entry_revisions.*')
            ->where(fn (Builder $query) => $query
                ->whereBetween('logbook_entry_revisions.flight_date', [$from->toDateString().' 00:00:00', $to->toDateString().' 00:00:00'])
                ->orWhere(fn (Builder $query) => $query
                    ->where('logbook_entry_revisions.out_at', '>=', $from->toDateTimeString())
                    ->where('logbook_entry_revisions.out_at', '<', $to->addDay()->toDateTimeString())))
            ->with(['entry.leg.trip'])
            ->get();

        $tripIds = $this->tripIds($selected);
        $context = $tripIds === [] ? collect() : LogbookTotals::confirmedRevisions($user)
            ->select('logbook_entry_revisions.*')
            ->whereNotIn('logbook_entry_revisions.id', $selected->modelKeys())
            ->whereHas('entry.leg', fn (Builder $leg) => $leg->whereIn('schedule_trip_id', $tripIds))
            ->with(['entry.leg.trip'])
            ->get();

        return $selected->toBase()->concat($context);
    }

    /**
     * @param  Collection<int, CompensationPeriodRevision>  $periods  Published months around the selection.
     * @param  Collection<int, PayAuditInput>  $inputs  The pilot's active assertions for the context.
     * @param  Collection<int, LogbookEntryRevision>|null  $revisions  From revisions() for a range that contains the selection; read for the selection when null.
     * @return list<Activity>
     */
    public function activities(User $user, PayAuditSelection $selection, Collection $periods, Collection $inputs, ?Collection $revisions = null): array
    {
        $from = $selection->startsOn;
        $to = $selection->endsOn;
        $revisions ??= $this->revisions($user, $from, $to);
        $selected = $revisions->filter(fn (LogbookEntryRevision $revision): bool => $this->isDatedIn($revision, $from, $to));
        $selectedIds = $selected->map(fn (LogbookEntryRevision $revision): int => $revision->id)->all();
        $tripIds = $this->tripIds($selected);
        $context = $revisions->filter(fn (LogbookEntryRevision $revision): bool => ! in_array($revision->id, $selectedIds, true)
            && in_array($revision->entry->leg?->schedule_trip_id, $tripIds, true));

        $inputsByEntry = $inputs->groupBy('logbook_entry_id');
        $activities = $selected->concat($context)
            ->map(fn (LogbookEntryRevision $revision): array => $this->activity($user, $revision, $selection, $periods, $inputsByEntry->get($revision->logbook_entry_id, collect())))
            ->sortBy([['departure_date', 'asc'], ['out_at', 'asc'], ['entry_id', 'asc']])
            ->values()
            ->all();

        return $activities;
    }

    /**
     * Matches revisions() for one range: the flight date falls in it, or OUT falls in its UTC Days.
     */
    private function isDatedIn(LogbookEntryRevision $revision, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        $date = $revision->flight_date->toDateString();

        if ($date >= $from->toDateString() && $date <= $to->toDateString()) {
            return true;
        }

        return $revision->out_at !== null
            && $revision->out_at->utc()->toDateTimeString() >= $from->toDateTimeString()
            && $revision->out_at->utc()->toDateTimeString() < $to->addDay()->toDateTimeString();
    }

    /**
     * @param  iterable<LogbookEntryRevision>  $revisions
     * @return list<int>
     */
    private function tripIds(iterable $revisions): array
    {
        $tripIds = [];

        foreach ($revisions as $revision) {
            $tripId = $revision->entry->leg?->schedule_trip_id;

            if ($tripId !== null) {
                $tripIds[$tripId] = $tripId;
            }
        }

        return array_values($tripIds);
    }

    /**
     * @param  Collection<int, CompensationPeriodRevision>  $periods
     * @param  Collection<int, PayAuditInput>  $inputs
     * @return Activity
     */
    private function activity(User $user, LogbookEntryRevision $revision, PayAuditSelection $selection, Collection $periods, Collection $inputs): array
    {
        $entry = $revision->entry;
        $leg = $entry->leg !== null && $entry->leg->user_id === $user->id ? $entry->leg : null;
        $departure = $revision->out_at?->utc()->toDateString() ?? $revision->flight_date->toDateString();
        $inRange = $departure >= $selection->startsOn->toDateString() && $departure <= $selection->endsOn->toDateString();
        $inclusionInput = $inputs->first(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::Inclusion);
        $blockInput = $inputs->first(fn (PayAuditInput $input): bool => $input->type === PayAuditInputType::BlockBasis);
        [$inclusion, $inclusionReason] = $this->inclusion($revision, $leg !== null, $inclusionInput);
        $block = $this->block($revision, $blockInput, $leg !== null);
        $period = $periods->first(fn (CompensationPeriodRevision $candidate): bool => $candidate->contains($departure));
        $trip = $leg?->trip;
        [$attribution, $attributionNote] = $this->attribution($period, $trip?->starts_on?->toDateString(), $trip?->ends_on?->toDateString(), $periods);
        $usedInputs = collect([$inclusionInput, $block['input']])->filter()->map(fn (PayAuditInput $input): int => $input->id)->values()->all();

        return [
            'entry_id' => $entry->id,
            'entry_public_id' => $entry->public_id,
            'revision_id' => $revision->id,
            'revision_number' => $revision->number,
            'amending' => $entry->draft !== null,
            'kind' => $revision->kind->value,
            'flight_date' => $revision->flight_date->toDateString(),
            'departure_date' => $departure,
            'designator' => $revision->displayDesignator(),
            'route' => $revision->routeLabel(),
            'tail_number' => $revision->tail_number,
            'aircraft_type' => $revision->aircraft_type,
            'out_at' => $revision->out_at?->utc()->toIso8601ZuluString(),
            'in_at' => $revision->in_at?->utc()->toIso8601ZuluString(),
            'scope' => $inRange ? 'in_range' : 'context',
            'completed' => $departure <= $selection->cutoff->toDateString(),
            'inclusion' => $inclusion,
            'inclusion_reason' => $inclusionReason,
            'block_state' => $block['state'],
            'block_basis' => $block['basis'],
            'block_seconds' => $block['seconds'],
            'reported_total_seconds' => $revision->total_seconds,
            'total_difference_seconds' => $block['basis'] === 'out_in' && $revision->total_seconds !== null ? $revision->total_seconds - (int) $block['seconds'] : null,
            'block_note' => $block['note'],
            'leg_public_id' => $leg?->public_id,
            'leg_id' => $leg?->id,
            'leg_revision' => $leg?->revision,
            'leg_sequence' => $leg?->leg_sequence,
            'participation' => $leg?->participation->value,
            'scheduled_departure_at' => $leg?->scheduled_departure_at?->utc()->toIso8601ZuluString(),
            'scheduled_arrival_at' => $leg?->scheduled_arrival_at?->utc()->toIso8601ZuluString(),
            'scheduled_seconds' => $leg === null ? null : ScheduleEvidenceAdapter::scheduledSeconds($leg),
            'trip' => $trip === null ? null : [
                'id' => $trip->id,
                'pairing' => $trip->pairing_code,
                'starts_on' => $trip->starts_on->toDateString(),
                'ends_on' => $trip->ends_on->toDateString(),
            ],
            'attributed_period' => $period?->label,
            'attribution' => $attribution,
            'attribution_note' => $attributionNote,
            'input_ids' => $usedInputs,
        ];
    }

    /**
     * Whether the flight belongs to the compensation context. Aircraft type and flight-number
     * prefix are never evidence; a same-owner schedule leg or the pilot's assertion is.
     *
     * @return array{0: 'included'|'excluded'|'needs_review'|'separate_rule', 1: string}
     */
    private function inclusion(LogbookEntryRevision $revision, bool $linkedToLeg, ?PayAuditInput $input): array
    {
        return match (true) {
            $revision->kind === LogbookEntryKind::Simulator => ['separate_rule', 'Simulator sessions are not operating flight block. Training pay has its own rule, not calculated yet.'],
            $revision->kind === LogbookEntryKind::Positioning && $linkedToLeg => ['separate_rule', 'Linked to your saved schedule. A deadhead leg is credited under §5.H.1, not as operating block.'],
            $revision->kind === LogbookEntryKind::Positioning => ['separate_rule', 'Not linked to a deadhead leg in your saved schedule, so it is not counted as deadhead. Link it from the logbook if the company directed this travel.'],
            $revision->kind === LogbookEntryKind::Ground => ['separate_rule', 'Ground duty is paid under its own rules, not calculated yet.'],
            $input?->value === 'exclude' => ['excluded', filled($input->reason) ? 'You excluded this flight: '.$input->reason : 'You excluded this flight. Source: '.$input->source],
            $linkedToLeg => ['included', 'Linked to a flight on your saved schedule.'],
            $input?->value === 'include' => ['included', 'You confirmed this as Kalitta flying. Source: '.$input->source],
            default => ['needs_review', 'Nothing shows this flight was for Kalitta. Link it to your schedule from the logbook, or confirm it here.'],
        };
    }

    /**
     * Actual block from confirmed OUT and IN in UTC, for flights and for positioning linked to a
     * schedule leg (a non-passenger-carrier deadhead is credited from it). A reported total counts
     * only when the pilot confirmed, for this revision, that it is actual block. SIC, air time and
     * schedule times are never substituted.
     *
     * @return array{state: 'known'|'needs_evidence'|'not_applicable', basis: ?string, seconds: ?int, note: ?string, input: ?PayAuditInput}
     */
    private function block(LogbookEntryRevision $revision, ?PayAuditInput $input, bool $linkedToLeg): array
    {
        if ($revision->kind !== LogbookEntryKind::Flight && ! ($revision->kind === LogbookEntryKind::Positioning && $linkedToLeg)) {
            return ['state' => 'not_applicable', 'basis' => null, 'seconds' => null, 'note' => null, 'input' => null];
        }

        if ($revision->out_at !== null && $revision->in_at !== null) {
            if ($revision->time_basis !== 'UTC') {
                return ['state' => 'needs_evidence', 'basis' => null, 'seconds' => null, 'note' => 'OUT and IN are not recorded in UTC.', 'input' => null];
            }

            if ($revision->in_at->lessThan($revision->out_at)) {
                return ['state' => 'needs_evidence', 'basis' => null, 'seconds' => null, 'note' => 'IN is earlier than OUT.', 'input' => null];
            }

            return ['state' => 'known', 'basis' => 'out_in', 'seconds' => $revision->blockSeconds(), 'note' => null, 'input' => null];
        }

        if ($input !== null && $revision->total_seconds !== null) {
            if ($input->logbook_entry_revision_id === $revision->id) {
                return ['state' => 'known', 'basis' => 'reviewed_total', 'seconds' => $revision->total_seconds, 'note' => 'You confirmed the reported total is actual block. Source: '.$input->source, 'input' => $input];
            }

            return ['state' => 'needs_evidence', 'basis' => null, 'seconds' => null, 'note' => 'The entry was amended after you confirmed its total. Confirm the current total again.', 'input' => null];
        }

        return [
            'state' => 'needs_evidence',
            'basis' => null,
            'seconds' => null,
            'note' => $revision->total_seconds === null
                ? 'No OUT and IN times or reported total. Add the times in your logbook.'
                : 'No OUT and IN times. Add them in your logbook, or confirm the reported total is actual block.',
            'input' => null,
        ];
    }

    /**
     * The departure day decides the month for now. A duty that starts and ends in different
     * published months is flagged, because §5.M transition attribution is not calculated yet.
     *
     * @param  Collection<int, CompensationPeriodRevision>  $periods
     * @return array{0: 'departure_day'|'conditional'|'no_published_month', 1: ?string}
     */
    private function attribution(?CompensationPeriodRevision $period, ?string $tripStart, ?string $tripEnd, Collection $periods): array
    {
        if ($period === null) {
            return ['no_published_month', 'No published payroll month covers the departure day.'];
        }

        if ($tripStart !== null && $tripEnd !== null) {
            $startPeriod = $periods->first(fn (CompensationPeriodRevision $candidate): bool => $candidate->contains($tripStart));
            $endPeriod = $periods->first(fn (CompensationPeriodRevision $candidate): bool => $candidate->contains($tripEnd));

            if ($startPeriod?->id !== $endPeriod?->id) {
                return ['conditional', 'The trip runs '.$tripStart.' to '.$tripEnd.' and crosses a payroll month. Transition pay (§5.M) may move this flight to the next month; that rule is not calculated yet.'];
            }
        }

        return ['departure_day', null];
    }
}
