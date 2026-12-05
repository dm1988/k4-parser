<?php

namespace App\Services\PayAudit;

use Carbon\CarbonImmutable;

/**
 * Projects audit activities and scheduled legs into the Rainmaker-style daily table: one row for
 * every date in the selection, typed cells per registry column, column totals and period summary
 * groups. The table is stored in the saved run, so reopening, expanding or changing units never
 * recomputes it.
 *
 * Cell states: known (value set, zero allowed), unknown, needs_evidence, unsupported and
 * not_applicable (value null, with a reason). A needs_evidence cell can carry the known part as
 * known_subtotal with the number of missing inputs, so a partial sum is never shown as complete.
 *
 * @phpstan-import-type Activity from ConfirmedFlightAdapter
 * @phpstan-import-type ScheduledLeg from ScheduleEvidenceAdapter
 * @phpstan-import-type Column from PayAuditColumnRegistry
 *
 * @phpstan-type Cell array{code: string, unit: string, state: 'known'|'unknown'|'needs_evidence'|'unsupported'|'not_applicable', value: ?int, known_subtotal: ?int, missing: int, reason: ?string}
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
 * @phpstan-type Total array{code: string, unit: string, state: 'known'|'unknown'|'needs_evidence'|'unsupported', value: ?int, known_subtotal: ?int, missing: int, unknown_days: int, reason: ?string}
 * @phpstan-type Table array{
 *     version: string,
 *     columns: list<Column>,
 *     days: list<Day>,
 *     totals: array<string, Total>,
 *     header: array<string, Cell>,
 *     summary_groups: list<array{key: string, label: string, deferred: bool, note: string, items: list<array{code: string, label: string, description: string, evidence: string, cell: Cell}>}>
 * }
 */
class PayAuditTableBuilder
{
    public const VERSION = 'daily-table-1+'.PayAuditColumnRegistry::VERSION;

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @return Table
     */
    public function build(PayAuditSelection $selection, array $activities, array $scheduled): array
    {
        $columns = PayAuditColumnRegistry::columns();
        $activitiesByDay = collect($activities)->where('scope', 'in_range')->groupBy('departure_date');
        $scheduledByDay = collect($scheduled)->groupBy('departure_date');
        $days = [];

        for ($date = $selection->startsOn; $date->lessThanOrEqualTo($selection->endsOn); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[] = $this->day(
                $key,
                $key <= $selection->cutoff->toDateString(),
                $selection->cutoff,
                array_values($activitiesByDay->get($key, collect())->all()),
                array_values($scheduledByDay->get($key, collect())->all()),
                $columns,
            );
        }

        return [
            'version' => self::VERSION,
            'columns' => $columns,
            'days' => $days,
            'totals' => collect($columns)->mapWithKeys(fn (array $column): array => [$column['code'] => $this->total($column, $days)])->all(),
            'header' => [
                'credit_hours_due' => $this->unsupported('CDHRS', 'seconds', 'Not calculated yet. Needs the credit and guarantee rules (checkpoint 3).'),
                'line_guarantee' => $this->unsupported('MBPG', 'seconds', 'Not calculated yet. Needs your award, line type and the guarantee rules (checkpoint 3).'),
                'gross' => $this->unsupported('GROSS', 'cents', 'Not calculated yet. Needs credits, guarantees, premiums and dated pay rates (checkpoints 3 and 4).'),
            ],
            'summary_groups' => array_map(fn (array $group): array => [
                'key' => $group['key'],
                'label' => $group['label'],
                'deferred' => $group['deferred'],
                'note' => $group['note'],
                'items' => array_map(fn (array $item): array => [
                    'code' => $item['code'],
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'evidence' => $item['evidence'],
                    'cell' => $this->unsupported($item['code'], $item['unit'], $group['note']),
                ], $group['items']),
            ], PayAuditColumnRegistry::summaryGroups()),
        ];
    }

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @param  list<Column>  $columns
     * @return Day
     */
    private function day(string $date, bool $completed, CarbonImmutable $cutoff, array $activities, array $scheduled, array $columns): array
    {
        $details = [
            ...array_map(fn (array $activity): array => $this->activityDetail($activity), $activities),
            ...array_map(fn (array $leg): array => $this->scheduledDetail($leg), $scheduled),
        ];
        usort($details, fn (array $a, array $b): int => [$a['std'] ?? $a['atd'] ?? '', $a['key']] <=> [$b['std'] ?? $b['atd'] ?? '', $b['key']]);
        $sources = collect($details)->flatMap(fn (array $detail): array => $detail['source'] === 'mixed' ? ['logbook', 'schedule'] : [$detail['source']])->unique()->sort()->values()->all();
        $cells = [];

        foreach ($columns as $column) {
            $cells[$column['code']] = match ($column['code']) {
                'SKDBLK' => $this->scheduledBlock($activities, $scheduled),
                'ACTBLK' => $this->actualBlock($completed, $cutoff, $activities, $scheduled),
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
            'review' => $this->review($activities, $scheduled, $completed),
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
        $knownSubtotal = array_sum(array_map(fn (array $cell): int => (int) ($cell['value'] ?? $cell['known_subtotal'] ?? 0), $cells));
        $missing = array_sum(array_column($cells, 'missing'));
        $unknownDays = count(array_filter($cells, fn (array $cell): bool => $cell['state'] === 'unknown'));
        $state = match (true) {
            $missing > 0 => 'needs_evidence',
            $unknownDays > 0 => 'unknown',
            default => 'known',
        };
        if ($missing === 0 && $unknownDays === count($cells)) {
            return ['code' => $code, 'unit' => $column['unit'], 'state' => 'unknown', 'value' => null, 'known_subtotal' => 0, 'missing' => 0, 'unknown_days' => $unknownDays, 'reason' => 'No known value on any day in these dates.'];
        }

        $reasons = array_filter([
            $missing > 0 ? trans_choice('{1} :count input missing|[2,*] :count inputs missing', $missing, ['count' => $missing]) : null,
            $unknownDays > 0 ? trans_choice('{1} :count day without a known value|[2,*] :count days without a known value', $unknownDays, ['count' => $unknownDays]) : null,
        ]);

        return [
            'code' => $code,
            'unit' => $column['unit'],
            'state' => $state,
            'value' => $state === 'known' ? $knownSubtotal : null,
            'known_subtotal' => $knownSubtotal,
            'missing' => $missing,
            'unknown_days' => $unknownDays,
            'reason' => $reasons === [] ? null : 'Known subtotal; '.implode('; ', $reasons).'.',
        ];
    }

    /**
     * @param  Activity  $activity
     * @return Detail
     */
    private function activityDetail(array $activity): array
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
            'credit' => $this->unsupported('CREDIT', 'seconds', 'Generated credit is not calculated yet (checkpoint 3).'),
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
     * @return Detail
     */
    private function scheduledDetail(array $leg): array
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
            'credit' => $this->unsupported('CREDIT', 'seconds', 'Generated credit is not calculated yet (checkpoint 3).'),
            'entry_public_id' => null,
            'leg_public_id' => $leg['leg_public_id'],
            'revision_number' => null,
            'notes' => [
                $leg['participation'] === 'operating'
                    ? 'Scheduled only. Confirm a logbook entry for this flight to record its actual block.'
                    : 'Scheduled only. Deadhead and ground transfers are not calculated yet.',
            ],
        ];
    }

    /**
     * @param  list<Activity>  $activities
     * @param  list<ScheduledLeg>  $scheduled
     * @return list<string>
     */
    private function review(array $activities, array $scheduled, bool $completed): array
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

        return $review;
    }

    /**
     * @return Cell
     */
    private function unsupported(string $code, string $unit, string $reason): array
    {
        return $this->cell($code, 'unsupported', null, null, 0, $reason, $unit);
    }

    /**
     * @param  'known'|'unknown'|'needs_evidence'|'unsupported'|'not_applicable'  $state
     * @return Cell
     */
    private function cell(string $code, string $state, ?int $value, ?int $knownSubtotal, int $missing, ?string $reason, string $unit = 'seconds'): array
    {
        return ['code' => $code, 'unit' => $unit, 'state' => $state, 'value' => $value, 'known_subtotal' => $knownSubtotal, 'missing' => $missing, 'reason' => $reason];
    }
}
