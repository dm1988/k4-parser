<?php

namespace App\View\Models;

use App\Enums\PayAuditSelectionMode;
use App\Services\Logbook\LogbookDuration;
use App\Services\PayAudit\PayAuditReportBuilder;

/**
 * Formats a pay audit payload for display. The live audit and a saved run render the same view
 * model, so reopening a run shows exactly what was saved. Unknown values stay labelled as
 * missing rather than shown as zero.
 *
 * @phpstan-import-type Report from \App\Services\PayAudit\PayAuditReportBuilder
 *
 * @phpstan-type Row array{key: string, date: string, title: string, detail: string, block: ?string, blockDecimal: ?string, blockNote: ?string, totalNote: ?string, inclusion: string, inclusionLabel: string, inclusionReason: string, attributedPeriod: ?string, attributionNote: ?string, revision: int, amending: bool, completed: bool, entryHref: string, entryPublicId: string, canReviewInclusion: bool, canConfirmBlock: bool, hasInclusionInput: bool}
 */
final readonly class PayAuditReportViewModel
{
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
        $versions = implode(' · ', array_map(strval(...), array_values(array_intersect_key($report, array_flip(['adapter_version', 'schedule_adapter_version', 'table_version'])))));
        /** @var Report $report */
        $selection = $report['selection'];
        $mode = PayAuditSelectionMode::from($selection['mode']);
        $range = $selection['starts_on'].' to '.$selection['ends_on'].' (UTC)';
        $groups = ['needs_review' => [], 'included' => [], 'other' => [], 'context' => []];
        $inputEntries = collect($report['inputs'])->where('type', 'inclusion')->pluck('entry_id')->all();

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
                'entryHref' => route('logbook.entries.show', $activity['entry_public_id']),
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
            table: $table === null ? null : PayAuditTableViewModel::make($table),
            isCurrentFormat: $report['schema_version'] === PayAuditReportBuilder::SCHEMA_VERSION,
            versions: 'Schema '.$report['schema_version'].' · '.$versions,
            isEmpty: $report['activities'] === [] && ! $hasScheduledLegs,
            position: match ($position) {
                'CA' => 'Captain',
                'FO' => 'First Officer',
                default => null,
            },
            fleet: $fleet,
        );
    }

    /**
     * Query parameters that reproduce the selection on the live audit page.
     *
     * @return array<string, string>
     */
    public function selectionQuery(): array
    {
        return array_filter($this->selection['mode'] === PayAuditSelectionMode::PayrollMonth->value
            ? ['mode' => $this->selection['mode'], 'month' => (string) $this->selection['label'], 'cutoff' => $this->selection['cutoff']]
            : ['mode' => $this->selection['mode'], 'from' => $this->selection['starts_on'], 'to' => $this->selection['ends_on'], 'cutoff' => $this->selection['cutoff']]);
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
