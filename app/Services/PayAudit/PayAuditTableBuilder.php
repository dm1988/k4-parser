<?php

namespace App\Services\PayAudit;

use App\Services\CrewBids\CrewPayPeriod;
use Carbon\CarbonImmutable;

/**
 * Projects audit activities and scheduled legs into the Rainmaker-style daily table: one row for
 * every date in the selection, typed cells per registry column, column totals and period summary
 * groups. The table is stored in the saved run, so reopening, expanding or changing units never
 * recomputes it.
 *
 * Cell states: known (value set, zero allowed), unknown, needs_evidence, unsupported and
 * not_applicable (value null, with a reason). A needs_evidence or unsupported cell can carry the
 * known part as known_subtotal with the number of missing items, so a partial sum is never shown
 * as complete. Credit cells come only from credit components; a parent such as REG is composed
 * from its children's cells and is never added to them. Durations are exact seconds: a whole
 * number, or a fraction string when a weighted credit is not a whole second. A known value can
 * carry a condition it depends on.
 *
 * @phpstan-import-type Activity from ConfirmedFlightAdapter
 * @phpstan-import-type ScheduledLeg from ScheduleEvidenceAdapter
 * @phpstan-import-type ReserveActivity from ScheduleEvidenceAdapter
 * @phpstan-import-type Column from PayAuditColumnRegistry
 * @phpstan-import-type Component from PayCreditBuilder
 * @phpstan-import-type Seconds from ExactSeconds
 * @phpstan-import-type BidMonth from PayGuaranteeBuilder
 *
 * @phpstan-type Cell array{code: string, unit: string, state: 'known'|'unknown'|'needs_evidence'|'unsupported'|'not_applicable', value: Seconds|null, known_subtotal: Seconds|null, missing: int, reason: ?string, condition?: ?string}
 * @phpstan-type Detail array{
 *     key: string,
 *     source: 'logbook'|'schedule'|'mixed',
 *     kind: string,
 *     classification: string,
 *     inclusion: string,
 *     designator: ?string,
 *     sequence: ?int,
 *     equipment: ?string,
 *     tail_number: ?string,
 *     participation: ?string,
 *     route: ?string,
 *     std: ?string,
 *     sta: ?string,
 *     atd: ?string,
 *     ata: ?string,
 *     scheduled_seconds: ?int,
 *     actual_seconds: ?int,
 *     credit: Cell,
 *     entry_public_id: ?string,
 *     leg_public_id: ?string,
 *     revision_number: ?int,
 *     notes: list<string>
 * }
 * @phpstan-type Day array{date: string, completed: bool, sources: list<string>, details: ?string, equipment: list<string>, cells: array<string, Cell>, activities: list<Detail>, review: list<string>}
 * @phpstan-type Total array{code: string, unit: string, state: 'known'|'unknown'|'needs_evidence'|'unsupported', value: Seconds|null, known_subtotal: Seconds|null, missing: int, unknown_days: int, reason: ?string}
 * Tables saved before contract Months (schema 2) have no bid_months, per_month or cells; their
 * summary items carry one period `cell` and their header a single `line_guarantee`.
 * @phpstan-type Table array{
 *     version: string,
 *     columns: list<Column>,
 *     days: list<Day>,
 *     totals: array<string, Total>,
 *     header: array<string, Cell>,
 *     bid_months?: list<array{label: string, starts_on: string, ends_on: string, days: int, line: ?string, award_reason: ?string}>,
 *     summary_groups: list<array{key: string, label: string, deferred: bool, per_month?: bool, note: string, items: list<array{code: string, label: string, description: string, evidence: string, cells?: array<string, Cell>, cell?: Cell}>}>
 * }
 */
class PayAuditTableBuilder
{
    public const VERSION = 'daily-table-8+'.PayAuditColumnRegistry::VERSION;

    /** Summary groups whose values belong to a contract Month (§17.B Bid Period). */
    private const PER_MONTH_GROUPS = ['bid', 'credit', 'day_off'];

    /** The composed parents and the leaf columns each is built from. */
    private const CHILDREN = ['REG' => ['BLKCR', 'DHD', 'RSRV'], 'DOFF' => ['OTBLK', 'OTRSRV']];

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @param  list<Component>  $components
     * @param  list<ReserveActivity>  $reserve
     * @param  list<BidMonth>  $bidMonths  The contract Months the dates touch, with their guarantee comparison.
     * @param  array<string, string>  $dayStatuses  The pilot's day-off statements by Day: day_off or work_day.
     * @param  array<string, string>  $reserveStatuses  The pilot's reserve statements by Day: r1 to r4, or none.
     * @param  array<string, string>  $otherStatements  The pilot's other Day statements (vacation, training, sick leave, CBT) by Day; any statement is evidence for the Day.
     * @return Table
     */
    public function build(PayAuditSelection $selection, array $activities, array $scheduled, array $components = [], array $reserve = [], array $bidMonths = [], array $dayStatuses = [], array $reserveStatuses = [], array $otherStatements = []): array
    {
        $months = collect($bidMonths)->keyBy('label');
        $columns = PayAuditColumnRegistry::columns();
        $activitiesByDay = collect($activities)->where('scope', 'in_range')->groupBy('departure_date');
        $scheduledByDay = collect($scheduled)->groupBy('departure_date');
        $componentsByDay = collect($components)->groupBy('date');
        $reserveDays = collect($reserve)->flatMap(fn (array $activity): array => $activity['dates'])->unique()->flip();
        $days = [];

        for ($date = $selection->startsOn; $date->lessThanOrEqualTo($selection->endsOn); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[] = $this->day(
                $key,
                $key <= $selection->cutoff->toDateString(),
                $selection->cutoff,
                array_values($activitiesByDay->get($key, collect())->all()),
                array_values($scheduledByDay->get($key, collect())->all()),
                array_values($componentsByDay->get($key, collect())->all()),
                $reserveDays->has($key),
                $dayStatuses[$key] ?? null,
                $reserveStatuses[$key] ?? null,
                isset($otherStatements[$key]),
                $months->get(CrewPayPeriod::labelForDate($key))['daily'] ?? null,
                $columns,
            );
        }

        return [
            'version' => self::VERSION,
            'columns' => $columns,
            'days' => $days,
            'totals' => collect($columns)->mapWithKeys(fn (array $column): array => [$column['code'] => $this->total($column, $days)])->all(),
            'header' => [
                'credit_hours_due' => $this->unsupported('CDHRS', 'seconds', 'Not calculated yet. Needs day-off credits and premiums.'),
                ...$months->mapWithKeys(fn (array $month): array => ['line_guarantee:'.$month['label'] => $month['guarantee']])->all(),
                'gross' => $this->unsupported('GROSS', 'cents', 'Not calculated yet. Needs credits, guarantees, premiums and dated pay rates (checkpoint 4).'),
            ],
            'bid_months' => $months->map(fn (array $month): array => [
                'label' => $month['label'],
                'starts_on' => $month['starts_on'],
                'ends_on' => $month['ends_on'],
                'days' => $month['days'],
                'line' => $month['award']['line_id'],
                'award_reason' => $month['award']['reason'],
            ])->values()->all(),
            'summary_groups' => array_map(fn (array $group): array => [
                'key' => $group['key'],
                'label' => $group['label'],
                'deferred' => $group['deferred'],
                'per_month' => in_array($group['key'], self::PER_MONTH_GROUPS, true),
                'note' => $group['note'],
                'items' => array_map(fn (array $item): array => [
                    'code' => $item['code'],
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'evidence' => $item['evidence'],
                    'cells' => in_array($group['key'], self::PER_MONTH_GROUPS, true)
                        ? $months->map(fn (array $month): array => $month['items'][$item['code']] ?? $this->unsupported($item['code'], $item['unit'], $group['note']))->all()
                        : ['period' => $this->unsupported($item['code'], $item['unit'], $group['note'])],
                ], $group['items']),
            ], PayAuditColumnRegistry::summaryGroups()),
        ];
    }

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @param  list<Component>  $components
     * @param  ?string  $dayStatus  The pilot's statement: day_off (a Scheduled Duty Free Day Off) or work_day.
     * @param  ?string  $reserveStatus  The pilot's statement: the reserve type performed (r1 to r4), or none.
     * @param  bool  $hasOtherStatement  Whether the pilot made another statement (vacation, training, sick leave, CBT) about the Day.
     * @param  ?Cell  $dailyGuarantee  The day's share of its contract Month's guarantee.
     * @param  list<Column>  $columns
     * @return Day
     */
    private function day(string $date, bool $completed, CarbonImmutable $cutoff, array $activities, array $scheduled, array $components, bool $hasReserve, ?string $dayStatus, ?string $reserveStatus, bool $hasOtherStatement, ?array $dailyGuarantee, array $columns): array
    {
        $byDetail = collect($components)->groupBy('detail_key');
        $details = [
            ...array_map(fn (array $activity): array => $this->activityDetail($activity, array_values($byDetail->get('entry-'.$activity['entry_public_id'], collect())->all())), $activities),
            ...array_map(fn (array $leg): array => $this->scheduledDetail($leg, array_values($byDetail->get('leg-'.$leg['leg_public_id'], collect())->all())), $scheduled),
        ];
        usort($details, fn (array $a, array $b): int => [$a['std'] ?? $a['atd'] ?? '', $a['key']] <=> [$b['std'] ?? $b['atd'] ?? '', $b['key']]);
        $sources = collect($details)->flatMap(fn (array $detail): array => $detail['source'] === 'mixed' ? ['logbook', 'schedule'] : [$detail['source']])->unique()->sort()->values()->all();
        $dayOff = $dayStatus === 'day_off';
        $hasEvidence = $activities !== [] || $scheduled !== [] || $hasReserve || $dayOff || $reserveStatus !== null || $hasOtherStatement;
        $performedReserve = isset(PayCreditBuilder::RESERVE_TYPES[(string) $reserveStatus]);
        $reserveOnDay = $performedReserve || ($hasReserve && $reserveStatus === null);
        $flownUnstated = $dayStatus === null && collect($components)->contains(fn (array $component): bool => $component['code'] === 'BLKCR');
        $leaves = [
            'BLKCR' => $this->credit('BLKCR', $completed, $cutoff, $hasEvidence, $components),
            'DHD' => $this->credit('DHD', $completed, $cutoff, $hasEvidence, $components),
            'RSRV' => $this->reserve($completed, $cutoff, $hasEvidence, $hasReserve, $reserveStatus, $dayOff, $components),
            'OTBLK' => $this->credit('OTBLK', $completed, $cutoff, $hasEvidence, $components, $flownUnstated ? 'Assumes this was not a Scheduled Duty Free Day Off.' : null),
            'OTRSRV' => $this->dayOffReserve($completed, $cutoff, $hasEvidence, $reserveOnDay, $dayOff),
            '1N7' => $this->credit('1N7', $completed, $cutoff, $hasEvidence || collect($components)->contains('code', '1N7'), $components, 'Assumes no unrecorded company-assigned one-in-seven beyond three this Month.'),
            'TRNG' => $this->credit('TRNG', $completed, $cutoff, $hasEvidence, $components),
            'CBT' => $this->credit('CBT', $completed, $cutoff, $hasEvidence, $components),
            'VAC' => $this->credit('VAC', $completed, $cutoff, $hasEvidence, $components),
        ];
        $cells = [];

        foreach ($columns as $column) {
            $cells[$column['code']] = match ($column['code']) {
                'SKDBLK' => $this->scheduledBlock($activities, $scheduled),
                'ACTBLK' => $this->actualBlock($completed, $cutoff, $activities, $scheduled),
                'BLKCR', 'DHD', 'RSRV', 'OTBLK', 'OTRSRV', '1N7', 'TRNG', 'CBT', 'VAC' => $leaves[$column['code']],
                'REG', 'DOFF' => $this->composed($column['code'], array_map(fn (string $code): array => $leaves[$code], self::CHILDREN[$column['code']])),
                'DYMBG' => $dailyGuarantee ?? $this->cell('DYMBG', 'unknown', null, null, 0, 'No contract Month guarantee was evaluated for this day.'),
                default => $this->unsupported($column['code'], $column['unit'], $column['note']),
            };
        }

        return [
            'date' => $date,
            'completed' => $completed,
            'sources' => $sources,
            'details' => $details === [] ? null : implode(' · ', array_map(fn (array $detail): string => trim(($detail['participation'] === 'deadhead' ? 'DH ' : '').($detail['designator'] ?? ucfirst($detail['kind'])).' '.($detail['route'] ?? '')), $details)),
            'equipment' => collect($details)->pluck('equipment')->filter()->unique()->values()->all(),
            'cells' => $cells,
            'activities' => $details,
            'review' => $this->review($activities, $scheduled, $components, $completed),
        ];
    }

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @return Cell
     */
    private function scheduledBlock(array $activities, array $scheduled): array
    {
        $legs = [
            ...array_map(fn (array $activity): array => ['participation' => $activity['participation'], 'seconds' => $activity['scheduled_seconds']], array_filter($activities, fn (array $activity): bool => $activity['leg_id'] !== null)),
            ...array_map(fn (array $leg): array => ['participation' => $leg['participation'], 'seconds' => $leg['scheduled_seconds']], $scheduled),
        ];

        if ($legs === []) {
            return $this->cell('SKDBLK', 'unknown', null, null, 0, 'No saved schedule for this day.');
        }

        $operating = array_filter($legs, fn (array $leg): bool => $leg['participation'] === 'operating');
        $knownSeconds = array_sum(array_map(fn (array $leg): int => (int) $leg['seconds'], $operating));
        $missing = count(array_filter($operating, fn (array $leg): bool => $leg['seconds'] === null));

        return $missing > 0
            ? $this->cell('SKDBLK', 'needs_evidence', null, $knownSeconds, $missing, trans_choice('{1} :count scheduled leg has no scheduled times.|[2,*] :count scheduled legs have no scheduled times.', $missing, ['count' => $missing]))
            : $this->cell('SKDBLK', 'known', $knownSeconds, $knownSeconds, 0, null);
    }

    /**
     * Included flights with a known block count. A flight that needs review, a flight without a
     * known block, or a scheduled operating leg with no confirmed logbook entry is a missing input.
     *
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @return Cell
     */
    private function actualBlock(bool $completed, CarbonImmutable $cutoff, array $activities, array $scheduled): array
    {
        if (! $completed) {
            return $this->cell('ACTBLK', 'unknown', null, null, 0, 'After the actuals cutoff ('.$cutoff->toDateString().').');
        }

        if ($activities === [] && $scheduled === []) {
            return $this->cell('ACTBLK', 'unknown', null, null, 0, 'No confirmed logbook entry or saved schedule for this day.');
        }

        $flights = array_filter($activities, fn (array $activity): bool => $activity['kind'] === 'flight' && in_array($activity['inclusion'], ['included', 'needs_review'], true));
        $known = array_filter($flights, fn (array $activity): bool => $activity['inclusion'] === 'included' && $activity['block_state'] === 'known');
        $knownSeconds = array_sum(array_map(fn (array $activity): int => (int) $activity['block_seconds'], $known));
        $needsReview = count(array_filter($flights, fn (array $activity): bool => $activity['inclusion'] === 'needs_review'));
        $needsBlock = count(array_filter($flights, fn (array $activity): bool => $activity['inclusion'] === 'included' && $activity['block_state'] !== 'known'));
        $unlogged = count(array_filter($scheduled, fn (array $leg): bool => $leg['participation'] === 'operating'));
        $missing = $needsReview + $needsBlock + $unlogged;

        if ($missing === 0) {
            return $this->cell('ACTBLK', 'known', $knownSeconds, $knownSeconds, 0, null);
        }

        $reasons = array_filter([
            $needsReview > 0 ? trans_choice('{1} :count flight needs review|[2,*] :count flights need review', $needsReview, ['count' => $needsReview]) : null,
            $needsBlock > 0 ? trans_choice('{1} :count flight has no known block|[2,*] :count flights have no known block', $needsBlock, ['count' => $needsBlock]) : null,
            $unlogged > 0 ? trans_choice('{1} :count scheduled flight has no confirmed logbook entry|[2,*] :count scheduled flights have no confirmed logbook entry', $unlogged, ['count' => $unlogged]) : null,
        ]);

        return $this->cell('ACTBLK', 'needs_evidence', null, $knownSeconds, $missing, ucfirst(implode('; ', $reasons)).'.');
    }

    /**
     * A leaf credit column for one Day, from that Day's components for the column. Zero is known
     * only when the Day has evidence and no component; a Day without any evidence is unknown.
     *
     * @param  'BLKCR'|'DHD'|'RSRV'|'OTBLK'|'1N7'|'TRNG'|'CBT'|'VAC'  $code
     * @param  list<Component>  $components
     * @param  ?string  $zeroCondition  What a zero assumes when the Day has no component for the column.
     * @return Cell
     */
    private function credit(string $code, bool $completed, CarbonImmutable $cutoff, bool $hasEvidence, array $components, ?string $zeroCondition = null): array
    {
        if (! $completed) {
            return $this->cell($code, 'unknown', null, null, 0, 'After the actuals cutoff ('.$cutoff->toDateString().').');
        }

        if (! $hasEvidence) {
            return $this->cell($code, 'unknown', null, null, 0, 'No confirmed logbook entry, saved schedule or day-off statement for this day.');
        }

        $mine = array_values(array_filter($components, fn (array $component): bool => $component['code'] === $code));
        $known = array_filter($mine, fn (array $component): bool => $component['state'] === 'known');
        $knownSeconds = ExactSeconds::sum(array_map(fn (array $component): int|string => $component['credit'] ?? 0, $known));
        $incomplete = array_values(array_filter($mine, fn (array $component): bool => $component['state'] !== 'known'));
        $condition = collect($known)->pluck('condition')->filter()->unique()->implode(' ') ?: null;

        if ($mine === []) {
            return $this->cell($code, 'known', 0, 0, 0, null, condition: $zeroCondition);
        }

        if ($incomplete === []) {
            return $this->cell($code, 'known', $knownSeconds, $knownSeconds, 0, null, condition: $condition);
        }

        $state = collect($incomplete)->contains('state', 'unsupported') ? 'unsupported' : 'needs_evidence';

        return $this->cell($code, $state, null, $knownSeconds, count($incomplete), implode(' ', array_unique(array_column($incomplete, 'explanation'))), condition: $condition);
    }

    /**
     * Reserve credit (§5.G) from the Day's RSRV component, which exists only when the pilot stated
     * the reserve they performed. A planned reserve is not evidence that it was performed, so a Day
     * with reserve in the saved schedule and no statement stays incomplete. A Day with other
     * evidence and no reserve has no reserve credit.
     *
     * @param  list<Component>  $components
     * @return Cell
     */
    private function reserve(bool $completed, CarbonImmutable $cutoff, bool $hasEvidence, bool $hasReserve, ?string $reserveStatus, bool $dayOff, array $components): array
    {
        $performed = isset(PayCreditBuilder::RESERVE_TYPES[(string) $reserveStatus]);

        return match (true) {
            ! $completed => $this->cell('RSRV', 'unknown', null, null, 0, 'After the actuals cutoff ('.$cutoff->toDateString().').'),
            $dayOff && ($performed || ($hasReserve && $reserveStatus === null)) => $this->cell('RSRV', 'known', 0, 0, 0, 'Reserve on your stated Scheduled Duty Free Day Off is OTRSRV (§5.L.2), not regular credit.'),
            $performed => $this->credit('RSRV', $completed, $cutoff, $hasEvidence, $components),
            $reserveStatus === 'none' => $this->cell('RSRV', 'known', 0, 0, 0, null),
            $hasReserve => $this->cell('RSRV', 'needs_evidence', null, 0, 1, 'Reserve is in your saved schedule for this day. State whether you performed it and which type: §5.G credits R-1, R-2 and R-3, and R-4 earns no reserve credit (§25.D.6).'),
            ! $hasEvidence => $this->cell('RSRV', 'unknown', null, null, 0, 'No confirmed logbook entry, saved schedule or day-off statement for this day.'),
            default => $this->cell('RSRV', 'known', 0, 0, 0, null, condition: 'No reserve in your saved schedule for this day.'),
        };
    }

    /**
     * Reserve on a Day the pilot stated was a Scheduled Duty Free Day Off is paid under §5.L.2: the
     * greatest of four PCH, its own PCH or the actual hours of Duty, above Monthly Guarantee. Actual
     * Duty hours are not recorded, so it stays not calculated. Any other Day with evidence has none.
     *
     * @param  bool  $hasReserve  Reserve the pilot stated they performed, or planned reserve with no statement.
     * @return Cell
     */
    private function dayOffReserve(bool $completed, CarbonImmutable $cutoff, bool $hasEvidence, bool $hasReserve, bool $dayOff): array
    {
        return match (true) {
            ! $completed => $this->cell('OTRSRV', 'unknown', null, null, 0, 'After the actuals cutoff ('.$cutoff->toDateString().').'),
            $hasReserve && $dayOff => $this->cell('OTRSRV', 'unsupported', null, 0, 1, 'Reserve on your stated Scheduled Duty Free Day Off (§5.L.2) is paid the greatest of 4 PCH or the actual hours of Duty; actual Duty hours are not recorded.'),
            ! $hasEvidence => $this->cell('OTRSRV', 'unknown', null, null, 0, 'No confirmed logbook entry, saved schedule or day-off statement for this day.'),
            $hasReserve => $this->cell('OTRSRV', 'known', 0, 0, 0, null, condition: 'Assumes this reserve day was not a Scheduled Duty Free Day Off.'),
            default => $this->cell('OTRSRV', 'known', 0, 0, 0, null),
        };
    }

    /**
     * A composed parent from its children's cells. It is known only when every child is known,
     * and its value is their exact sum; otherwise it keeps the known part and the missing count.
     *
     * @param  list<Cell>  $children
     * @return Cell
     */
    private function composed(string $code, array $children): array
    {
        $states = array_column($children, 'state');
        $known = ExactSeconds::sum(array_map(fn (array $cell): int|string => $cell['value'] ?? $cell['known_subtotal'] ?? 0, $children));
        $missing = array_sum(array_column($children, 'missing'));
        $conditions = collect($children)->pluck('condition')->filter()->unique()->implode(' ') ?: null;

        if (array_unique($states) === ['known']) {
            return $this->cell($code, 'known', $known, $known, 0, null, condition: $conditions);
        }

        if (in_array('unknown', $states, true)) {
            return $this->cell($code, 'unknown', null, null, 0, collect($children)->firstWhere('state', 'unknown')['reason'] ?? null);
        }

        $reasons = collect($children)->filter(fn (array $cell): bool => $cell['state'] !== 'known')
            ->map(fn (array $cell): string => $cell['code'].': '.$cell['reason'])->implode(' ');

        return $this->cell($code, in_array('unsupported', $states, true) ? 'unsupported' : 'needs_evidence', null, $known, $missing, $reasons);
    }

    /**
     * @param  Column  $column
     * @param  list<Day>  $days
     * @return Total
     */
    private function total(array $column, array $days): array
    {
        $code = $column['code'];

        if (! $column['supported']) {
            return ['code' => $code, 'unit' => $column['unit'], 'state' => 'unsupported', 'value' => null, 'known_subtotal' => null, 'missing' => 0, 'unknown_days' => 0, 'reason' => $column['note']];
        }

        $cells = array_map(fn (array $day): array => $day['cells'][$code], $days);
        $knownSubtotal = ExactSeconds::sum(array_map(fn (array $cell): int|string => $cell['value'] ?? $cell['known_subtotal'] ?? 0, $cells));
        $missing = array_sum(array_map(fn (array $cell): int => $cell['state'] === 'needs_evidence' ? $cell['missing'] : 0, $cells));
        $notCalculated = array_sum(array_map(fn (array $cell): int => $cell['state'] === 'unsupported' ? max(1, $cell['missing']) : 0, $cells));
        $unknownDays = count(array_filter($cells, fn (array $cell): bool => $cell['state'] === 'unknown'));
        $state = match (true) {
            $missing > 0 || $notCalculated > 0 => 'needs_evidence',
            $unknownDays > 0 => 'unknown',
            default => 'known',
        };
        if ($missing === 0 && $notCalculated === 0 && $unknownDays === count($cells)) {
            return ['code' => $code, 'unit' => $column['unit'], 'state' => 'unknown', 'value' => null, 'known_subtotal' => 0, 'missing' => 0, 'unknown_days' => $unknownDays, 'reason' => 'No known value on any day in these dates.'];
        }

        $reasons = array_filter([
            $missing > 0 ? trans_choice('{1} :count input missing|[2,*] :count inputs missing', $missing, ['count' => $missing]) : null,
            $notCalculated > 0 ? trans_choice('{1} :count item not calculated yet|[2,*] :count items not calculated yet', $notCalculated, ['count' => $notCalculated]) : null,
            $unknownDays > 0 ? trans_choice('{1} :count day without a known value|[2,*] :count days without a known value', $unknownDays, ['count' => $unknownDays]) : null,
        ]);

        return [
            'code' => $code,
            'unit' => $column['unit'],
            'state' => $state,
            'value' => $state === 'known' ? $knownSubtotal : null,
            'known_subtotal' => $knownSubtotal,
            'missing' => $missing + $notCalculated,
            'unknown_days' => $unknownDays,
            'reason' => $reasons === [] ? null : 'Known subtotal; '.implode('; ', $reasons).'.',
        ];
    }

    /**
     * @param  Activity  $activity
     * @param  list<Component>  $components
     * @return Detail
     */
    private function activityDetail(array $activity, array $components): array
    {
        $classification = match ($activity['kind']) {
            'flight' => $activity['participation'] === 'deadhead' ? 'Flight logged against a deadhead leg' : 'Operating flight',
            'simulator' => 'Simulator',
            'positioning' => 'Positioning',
            default => 'Ground duty',
        };

        return [
            'key' => 'entry-'.$activity['entry_public_id'],
            'source' => $activity['leg_id'] === null ? 'logbook' : 'mixed',
            'kind' => $activity['kind'],
            'classification' => $classification,
            'inclusion' => $activity['inclusion'],
            'designator' => $activity['designator'],
            'sequence' => $activity['leg_sequence'],
            'equipment' => $activity['aircraft_type'],
            'tail_number' => $activity['tail_number'],
            'participation' => $activity['participation'],
            'route' => $activity['route'],
            'std' => $activity['scheduled_departure_at'],
            'sta' => $activity['scheduled_arrival_at'],
            'atd' => $activity['out_at'],
            'ata' => $activity['in_at'],
            'scheduled_seconds' => $activity['scheduled_seconds'],
            'actual_seconds' => $activity['block_seconds'],
            'credit' => $this->detailCredit($components, match (true) {
                ! $activity['completed'] => $this->cell('CREDIT', 'unknown', null, null, 0, 'After the actuals cutoff.'),
                $activity['inclusion'] === 'excluded' => $this->cell('CREDIT', 'not_applicable', null, null, 0, 'Excluded from this audit.'),
                $activity['kind'] === 'simulator' => $this->unsupported('CREDIT', 'seconds', 'Training credit (§5.N) is not calculated yet.'),
                $activity['kind'] === 'ground' => $this->unsupported('CREDIT', 'seconds', 'Ground duty credit is not calculated yet.'),
                default => $this->cell('CREDIT', 'not_applicable', null, null, 0, 'Not counted as deadhead.'),
            }),
            'entry_public_id' => $activity['entry_public_id'],
            'leg_public_id' => $activity['leg_public_id'],
            'revision_number' => $activity['revision_number'],
            'notes' => array_values(array_filter([
                $activity['inclusion_reason'],
                $activity['block_note'],
                $activity['attribution_note'],
                $activity['completed'] ? null : 'After the actuals cutoff.',
            ])),
        ];
    }

    /**
     * @param  ScheduledLeg  $leg
     * @param  list<Component>  $components
     * @return Detail
     */
    private function scheduledDetail(array $leg, array $components): array
    {
        return [
            'key' => 'leg-'.$leg['leg_public_id'],
            'source' => 'schedule',
            'kind' => 'flight',
            'classification' => match ($leg['participation']) {
                'deadhead' => 'Scheduled deadhead',
                'ground_transfer' => 'Scheduled ground transfer',
                default => 'Scheduled operating flight',
            },
            'inclusion' => 'scheduled',
            'designator' => $leg['designator'],
            'sequence' => $leg['leg_sequence'],
            'equipment' => null,
            'tail_number' => $leg['tail_number'],
            'participation' => $leg['participation'],
            'route' => $leg['route'],
            'std' => $leg['scheduled_departure_at'],
            'sta' => $leg['scheduled_arrival_at'],
            'atd' => null,
            'ata' => null,
            'scheduled_seconds' => $leg['scheduled_seconds'],
            'actual_seconds' => null,
            'credit' => $this->detailCredit($components, $this->cell('CREDIT', 'unknown', null, null, 0, 'After the actuals cutoff.')),
            'entry_public_id' => null,
            'leg_public_id' => $leg['leg_public_id'],
            'revision_number' => null,
            'notes' => [
                match ($leg['participation']) {
                    'operating' => 'Scheduled only. Confirm a logbook entry for this flight to record its actual block.',
                    'deadhead' => 'Scheduled deadhead. Credited from its scheduled block once you confirm a passenger carrier.',
                    default => 'Scheduled ground transfer. Deadhead by surface is not calculated yet.',
                },
            ],
        ];
    }

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @param  list<Component>  $components
     * @return list<string>
     */
    private function review(array $activities, array $scheduled, array $components, bool $completed): array
    {
        $review = [];

        foreach ($activities as $activity) {
            $name = $activity['designator'] ?? ucfirst($activity['kind']);

            if ($activity['inclusion'] === 'needs_review') {
                $review[] = $name.' needs review.';
            } elseif ($activity['inclusion'] === 'included' && $activity['block_state'] === 'needs_evidence') {
                $review[] = $name.' has no known block.';
            }
        }

        if ($completed) {
            foreach ($scheduled as $leg) {
                if ($leg['participation'] === 'operating') {
                    $review[] = $leg['designator'].' is scheduled but has no confirmed logbook entry.';
                }
            }
        }

        foreach ($components as $component) {
            if ($component['code'] === 'DHD' && $component['state'] !== 'known') {
                $review[] = $component['explanation'];
            }
        }

        return array_values(array_unique($review));
    }

    /**
     * @return Cell
     */
    private function unsupported(string $code, string $unit, string $reason): array
    {
        return $this->cell($code, 'unsupported', null, null, 0, $reason, $unit);
    }

    /**
     * The generated credit of one activity: its component's credit, or the fallback when no
     * credit rule applies to it.
     *
     * @param  list<Component>  $components
     * @param  Cell  $fallback
     * @return Cell
     */
    private function detailCredit(array $components, array $fallback): array
    {
        $component = $components[0] ?? null;

        if ($component === null) {
            return $fallback;
        }

        return $component['state'] === 'known'
            ? $this->cell($component['code'], 'known', $component['credit'], $component['credit'], 0, $component['explanation'], condition: $component['condition'])
            : $this->cell($component['code'], $component['state'], null, null, 1, $component['explanation']);
    }

    /**
     * @param  'known'|'unknown'|'needs_evidence'|'unsupported'|'not_applicable'  $state
     * @param  Seconds|null  $value
     * @param  Seconds|null  $knownSubtotal
     * @return Cell
     */
    private function cell(string $code, string $state, int|string|null $value, int|string|null $knownSubtotal, int $missing, ?string $reason, string $unit = 'seconds', ?string $condition = null): array
    {
        return ['code' => $code, 'unit' => $unit, 'state' => $state, 'value' => $value, 'known_subtotal' => $knownSubtotal, 'missing' => $missing, 'reason' => $reason, 'condition' => $condition];
    }
}
