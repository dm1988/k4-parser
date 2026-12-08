<?php

namespace App\View\Models;

use App\Enums\PayAuditSelectionMode;
use App\Services\Logbook\LogbookDuration;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayRuleCatalog;
use Carbon\CarbonImmutable;

/**
 * Formats a pay audit payload for display. The live audit and a saved run render the same view
 * model, so reopening a run shows exactly what was saved. Unknown values stay labelled as
 * missing rather than shown as zero.
 *
 * @phpstan-import-type Report from \App\Services\PayAudit\PayAuditReportBuilder
 *
 * @phpstan-type DeadheadRow array{key: string, legPublicId: string, date: string, label: string, carrier: ?string, credit: ?string, creditDecimal: ?string, explanation: string, needsAction: bool}
 * @phpstan-type DayRow array{key: string, date: string, type: string, label: string, source: string}
 * @phpstan-type RuleRow array{id: string, title: string, status: string, enabled: bool, citation: string, formula: string, attribution: string, evidence: string, note: string}
 * @phpstan-type Row array{key: string, date: string, title: string, detail: string, block: ?string, blockDecimal: ?string, blockNote: ?string, totalNote: ?string, inclusion: string, inclusionLabel: string, inclusionReason: string, attributedPeriod: ?string, attributionNote: ?string, revision: int, amending: bool, completed: bool, entryHref: string, entryPublicId: string, canReviewInclusion: bool, canConfirmBlock: bool, hasInclusionInput: bool}
 */
final readonly class PayAuditReportViewModel
{
    private const RULE_STATUS = [
        'verified' => 'Calculated',
        'conditional' => 'Conditional',
        'needs_evidence' => 'Needs evidence',
        'needs_contract' => 'Needs contract review',
        'unsupported' => 'Not supported',
    ];

    /** The pilot's Day statements, by type and value. */
    public const DAY_LABELS = [
        'day_status:day_off' => 'Scheduled Duty Free Day Off',
        'day_status:work_day' => 'Not a day off',
        'one_in_seven:assigned' => 'Company-assigned one-in-seven',
        'one_in_seven:not_assigned' => 'Not a company-assigned one-in-seven',
        'reserve_status:r1' => 'Performed R-1 (Standby)',
        'reserve_status:r2' => 'Performed R-2 (Short Call Reserve)',
        'reserve_status:r3' => 'Performed R-3 (Long Call Reserve)',
        'reserve_status:r4' => 'Performed R-4 (Residence)',
        'reserve_status:none' => 'No reserve performed',
        'vacation_status:vacation' => 'Vacation Day',
        'vacation_status:personal_day' => 'Personal Day',
        'vacation_status:none' => 'Not a vacation or Personal Day',
        'training_status:training' => 'Training Day',
        'training_status:none' => 'Not a Training Day',
        'sick_status:sick' => 'Sick leave',
        'sick_status:none' => 'Not sick leave',
        'cbt_status:cq_complete' => 'Completed all CQ CBT examinations',
        'cbt_status:special_test' => 'Completed a tested CBT course',
        'cbt_status:none' => 'No CBT completed',
        'day_off_duty:reported' => 'Duty on a day off',
        'day_off_duty:not_reported' => 'Did not report for Duty on a day off',
    ];

    private const INCLUSION_LABELS = [
        'included' => 'Included',
        'needs_review' => 'Needs review',
        'excluded' => 'Excluded',
        'separate_rule' => 'Separate pay rule',
    ];

    /**
     * @param  array{mode: string, label: ?string, starts_on: string, ends_on: string, cutoff: string, partial: bool}  $selection
     * @param  list<array{label: string, revision: int, starts_on: string, ends_on: string, date_basis: string, coverage: string}>  $officialPeriods
     * @param  list<array{label: string, href: string, digest: string}>  $documents
     * @param  list<array{label: string, clock: string, decimal: string}>  $byPeriod
     * @param  array<string, int>  $counts
     * @param  list<array{key: string, label: string, state: string, note: string}>  $coverage
     * @param  array<string, list<Row>>  $groups
     * @param  list<Row>  $actionRows  Flights that need the pilot's confirmation before they count.
     * @param  list<Row>  $confirmedRows  Flights the pilot already confirmed or excluded, which they can change.
     * @param  list<DeadheadRow>  $deadheadRows  Air deadhead segments and the carrier category each needs or has.
     * @param  list<DayRow>  $dayRows  The pilot's Day statements for these dates.
     * @param  list<RuleRow>  $rules  The rules saved with the audit, enabled ones first.
     * @param  ?array{agreement: string, file: string, sha256: string, effective: string}  $ruleSource
     */
    private function __construct(
        public array $selection,
        public string $title,
        public string $periodLabel,
        public array $officialPeriods,
        public array $documents,
        public string $subtotalClock,
        public string $subtotalDecimal,
        public array $byPeriod,
        public array $counts,
        public array $coverage,
        public array $groups,
        public array $actionRows,
        public array $confirmedRows,
        public ?PayAuditTableViewModel $table,
        public bool $isCurrentFormat,
        public string $versions,
        public bool $isEmpty,
        public ?string $position,
        public ?string $fleet,
        public array $deadheadRows,
        public array $dayRows,
        public array $rules,
        public ?array $ruleSource,
        public ?string $rulesVersion,
    ) {}

    /**
     * @param  Report|array<string, mixed>  $report
     */
    public static function make(array $report): self
    {
        $table = isset($report['table']) && is_array($report['table']) ? $report['table'] : null;
        $profile = is_array($report['profile'] ?? null) ? $report['profile'] : [];
        $position = $profile['position'] ?? null;
        $fleet = is_array($profile['fleet'] ?? null) ? $profile['fleet']['code'].' · '.$profile['fleet']['name'] : null;
        $hasScheduledLegs = isset($report['scheduled']) && is_array($report['scheduled']) && $report['scheduled'] !== [];
        $rules = is_array($report['rules'] ?? null) ? $report['rules'] : null;
        $components = is_array($report['components'] ?? null) ? $report['components'] : [];
        $versions = implode(' · ', array_map(strval(...), array_values(array_intersect_key($report, array_flip(['adapter_version', 'schedule_adapter_version', 'table_version', 'credit_version'])))));
        /** @var Report $report */
        $selection = $report['selection'];
        $mode = PayAuditSelectionMode::from($selection['mode']);
        $range = $selection['starts_on'].' to '.$selection['ends_on'].' (UTC)';
        $groups = ['needs_review' => [], 'included' => [], 'other' => [], 'context' => []];
        $inputEntries = collect($report['inputs'])->where('type', 'inclusion')->pluck('entry_id')->all();
        $carriers = collect($report['inputs'])->where('type', 'deadhead_carrier')->keyBy('leg_id');
        $audit = self::selectionQueryFor($selection);

        foreach ($report['activities'] as $activity) {
            $group = match (true) {
                $activity['scope'] === 'context' => 'context',
                $activity['inclusion'] === 'needs_review' => 'needs_review',
                $activity['inclusion'] === 'included' => 'included',
                default => 'other',
            };
            $route = $activity['route'] ?? null;
            $groups[$group][] = [
                'key' => $activity['entry_public_id'].'-'.$activity['revision_id'],
                'date' => $activity['departure_date'],
                'title' => $activity['designator'] ?? ucfirst($activity['kind']),
                'detail' => implode(' · ', array_filter([$route, $activity['tail_number'], $activity['aircraft_type']])),
                'block' => $activity['block_seconds'] === null ? null : LogbookDuration::clock($activity['block_seconds']),
                'blockDecimal' => $activity['block_seconds'] === null ? null : LogbookDuration::decimal($activity['block_seconds']),
                'blockNote' => $activity['block_note'],
                'totalNote' => self::totalNote($activity['total_difference_seconds'], $activity['reported_total_seconds']),
                'inclusion' => $activity['inclusion'],
                'inclusionLabel' => self::INCLUSION_LABELS[$activity['inclusion']],
                'inclusionReason' => $activity['inclusion_reason'],
                'attributedPeriod' => $activity['attributed_period'],
                'attributionNote' => $activity['attribution_note'],
                'revision' => $activity['revision_number'],
                'amending' => $activity['amending'],
                'completed' => $activity['completed'],
                'entryHref' => route('logbook.entries.show', ['entry' => $activity['entry_public_id'], 'audit' => $audit]),
                'entryPublicId' => $activity['entry_public_id'],
                'canReviewInclusion' => $activity['kind'] === 'flight' && $activity['leg_public_id'] === null,
                'canConfirmBlock' => $activity['block_state'] === 'needs_evidence' && $activity['out_at'] === null && $activity['reported_total_seconds'] !== null,
                'hasInclusionInput' => in_array($activity['entry_id'], $inputEntries, true),
            ];
        }

        return new self(
            selection: $selection,
            title: $mode === PayAuditSelectionMode::PayrollMonth ? $selection['label'].' payroll month' : 'Exact dates'.($selection['partial'] ? ' · partial month' : ''),
            periodLabel: $range.' · Actuals through '.$selection['cutoff'],
            officialPeriods: array_map(fn (array $period): array => [
                'label' => $period['label'],
                'revision' => $period['revision'],
                'starts_on' => $period['starts_on'],
                'ends_on' => $period['ends_on'],
                'date_basis' => $period['date_basis'],
                'coverage' => $period['coverage'],
            ], $report['official_periods']),
            documents: array_map(fn (array $document): array => [
                'label' => $document['year'].' payroll calendar PDF',
                'href' => route('audits.pay.calendars.show', $document['id']),
                'digest' => substr($document['sha256'], 0, 12),
            ], $report['calendar_documents']),
            subtotalClock: LogbookDuration::clock($report['summary']['completed_block_seconds']),
            subtotalDecimal: LogbookDuration::decimal($report['summary']['completed_block_seconds']),
            byPeriod: collect($report['summary']['by_period'])->map(fn (int $seconds, string $label): array => [
                'label' => $label === 'unassigned' ? 'No published month' : $label,
                'clock' => LogbookDuration::clock($seconds),
                'decimal' => LogbookDuration::decimal($seconds),
            ])->values()->all(),
            counts: $report['summary']['counts'],
            coverage: $report['coverage'],
            groups: $groups,
            actionRows: array_values(array_filter(
                [...$groups['needs_review'], ...$groups['included'], ...$groups['other']],
                fn (array $row): bool => $row['inclusion'] === 'needs_review' || $row['canConfirmBlock'],
            )),
            confirmedRows: array_values(array_filter(
                [...$groups['included'], ...$groups['other']],
                fn (array $row): bool => $row['hasInclusionInput'] && ! $row['canConfirmBlock'],
            )),
            table: $table === null ? null : PayAuditTableViewModel::make($table, $audit),
            isCurrentFormat: $report['schema_version'] === PayAuditReportBuilder::SCHEMA_VERSION,
            versions: 'Schema '.$report['schema_version'].' · '.$versions,
            isEmpty: $report['activities'] === [] && ! $hasScheduledLegs,
            position: match ($position) {
                'CA' => 'Captain',
                'FO' => 'First Officer',
                default => null,
            },
            fleet: $fleet,
            deadheadRows: array_values(array_map(function (array $component) use ($carriers): array {
                $carrier = $carriers->get($component['leg_id']);
                $credit = $component['state'] === 'known' ? PayAuditTableViewModel::seconds($component['credit']) : null;

                return [
                    'key' => $component['key'],
                    'legPublicId' => (string) $component['leg_public_id'],
                    'date' => $component['date'],
                    'label' => $component['label'],
                    'carrier' => match ($carrier['value'] ?? null) {
                        'passenger' => 'Passenger carrier',
                        'non_passenger' => 'Non-passenger carrier',
                        default => null,
                    },
                    'credit' => $credit['clock'] ?? null,
                    'creditDecimal' => $credit['decimal'] ?? null,
                    'explanation' => $component['explanation'],
                    'needsAction' => $component['state'] !== 'known',
                ];
            }, array_filter($components, fn (array $component): bool => $component['rule_id'] === PayRuleCatalog::AIR_DEADHEAD && $component['leg_public_id'] !== null))),
            dayRows: collect($report['inputs'])
                ->filter(fn (array $input): bool => in_array($input['type'], ['day_status', 'one_in_seven', 'reserve_status', 'vacation_status', 'training_status', 'sick_status', 'cbt_status', 'day_off_duty'], true) && ($input['date'] ?? null) !== null && $input['date'] >= $selection['starts_on'] && $input['date'] <= $selection['ends_on'])
                ->sortBy(fn (array $input): string => $input['date'].$input['type'])
                ->map(fn (array $input): array => [
                    'key' => $input['type'].'-'.$input['date'],
                    'date' => (string) $input['date'],
                    'type' => $input['type'],
                    'label' => (self::DAY_LABELS[$input['type'].':'.$input['value']] ?? $input['value']).(isset($input['duty_started_at'], $input['duty_ended_at']) ? ' · '.self::dutyPeriod($input['duty_started_at'], $input['duty_ended_at']) : ''),
                    'source' => $input['source'],
                ])->values()->all(),
            rules: $rules === null ? [] : collect($rules['rules'])->sortByDesc('enabled')->map(fn (array $rule): array => [
                'id' => $rule['id'],
                'title' => $rule['title'],
                'status' => self::RULE_STATUS[$rule['status']],
                'enabled' => $rule['enabled'],
                'citation' => $rule['section'].' · printed p. '.$rule['printed_pages'].' / PDF p. '.$rule['pdf_pages'],
                'formula' => $rule['formula'],
                'attribution' => $rule['attribution'],
                'evidence' => $rule['evidence'],
                'note' => $rule['note'],
            ])->values()->all(),
            ruleSource: $rules['source'] ?? null,
            rulesVersion: $rules['version'] ?? null,
        );
    }

    /**
     * Query parameters that reproduce the selection on the live audit page.
     *
     * @return array<string, string>
     */
    public function selectionQuery(): array
    {
        return self::selectionQueryFor($this->selection);
    }

    /**
     * Query parameters that reproduce a report's selection. Logbook links carry them, so a
     * pilot who leaves the audit for a logbook task can return to the same period and cutoff.
     *
     * @param  array<string, mixed>  $selection
     * @return array<string, string>
     */
    public static function selectionQueryFor(array $selection): array
    {
        return array_filter(array_map(strval(...), $selection['mode'] === PayAuditSelectionMode::PayrollMonth->value
            ? ['mode' => $selection['mode'], 'month' => $selection['label'] ?? '', 'cutoff' => $selection['cutoff'] ?? '']
            : ['mode' => $selection['mode'], 'from' => $selection['starts_on'] ?? '', 'to' => $selection['ends_on'] ?? '', 'cutoff' => $selection['cutoff'] ?? '']));
    }

    /**
     * A reported duty period in UTC, with the date shown only where it differs from the report's.
     */
    private static function dutyPeriod(string $startsAt, string $endsAt): string
    {
        $start = CarbonImmutable::parse($startsAt)->utc();
        $end = CarbonImmutable::parse($endsAt)->utc();

        return 'reported '.$start->format('H:i').'Z, released '.($end->isSameDay($start) ? '' : $end->format('Y-m-d').' ').$end->format('H:i').'Z';
    }

    private static function totalNote(?int $difference, ?int $reported): ?string
    {
        if ($difference === null || $difference === 0 || $reported === null) {
            return null;
        }

        $size = abs($difference) < 60 ? abs($difference).' s' : LogbookDuration::clock(abs($difference));

        return 'Logbook total '.LogbookDuration::clock($reported).' differs from OUT–IN by '.$size.'. OUT–IN is used.';
    }
}
