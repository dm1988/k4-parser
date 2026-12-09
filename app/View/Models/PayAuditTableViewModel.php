<?php

namespace App\View\Models;

use App\Services\Logbook\LogbookDuration;
use App\Services\PayAudit\ExactSeconds;
use App\Services\PayAudit\PayAuditColumnRegistry;
use Carbon\CarbonImmutable;

/**
 * Formats the stored daily table for display. It only formats: every value, state and total comes
 * from the saved table, so collapsing groups, switching H:MM and decimal or printing cannot change
 * a result. Unknown and unsupported cells render blank on screen with a screen-reader label and a
 * reason; they are never shown as zero.
 *
 * @phpstan-import-type Table from \App\Services\PayAudit\PayAuditTableBuilder
 * @phpstan-import-type Cell from \App\Services\PayAudit\PayAuditTableBuilder
 * @phpstan-import-type Total from \App\Services\PayAudit\PayAuditTableBuilder
 * @phpstan-import-type Day from \App\Services\PayAudit\PayAuditTableBuilder
 * @phpstan-import-type Seconds from ExactSeconds
 *
 * @phpstan-type DisplayCell array{state: string, clock: ?string, decimal: ?string, text: ?string, partial: bool, label: string, reason: ?string, condition: ?string}
 * @phpstan-type DisplayColumn array{code: string, label: string, description: string, evidence: string, unit: string, parent: ?string, isParent: bool, children: list<string>, supported: bool, note: string}
 */
final readonly class PayAuditTableViewModel
{
    private const EVIDENCE = ['ours' => 'App', 'live' => 'Live', 'guide' => 'Guide'];

    private const SOURCES = ['logbook' => 'Logbook', 'schedule' => 'Schedule'];

    /** Columns left out of the daily table when every day is zero or blank. A hidden parent hides its children. */
    private const HIDE_WHEN_EMPTY = ['DOFF', '1N7', 'TRNG', 'CBT', 'VAC'];

    /**
     * @param  list<DisplayColumn>  $columns  Every column, as the legend lists them.
     * @param  list<DisplayColumn>  $tableColumns  The columns the daily table shows.
     * @param  list<string>  $hiddenColumns  Codes left out of the daily table because every day is zero or blank.
     * @param  list<array<string, mixed>>  $days
     * @param  array<string, DisplayCell>  $totals
     * @param  list<array{label: string, cell: DisplayCell}>  $header  Credit Hours Due and one Line Guarantee per contract Month.
     * @param  DisplayCell  $gross
     * @param  list<array{label: string, range: string, line: ?string, awardReason: ?string}>  $months  Contract Months the dates touch.
     * @param  list<array{key: string, label: string, deferred: bool, perMonth: bool, note: string, items: list<array{code: string, label: string, description: string, evidence: string, cells: array<string, DisplayCell>}>}>  $summaryGroups
     * @param  list<array{code: string, label: string, evidence: string, note: string}>  $unsupportedMappings
     */
    private function __construct(
        public array $columns,
        public array $tableColumns,
        public array $hiddenColumns,
        public array $days,
        public array $totals,
        public array $header,
        public array $gross,
        public array $months,
        public array $summaryGroups,
        public array $unsupportedMappings,
        public bool $repeatFooter,
    ) {}

    /**
     * @param  Table  $table
     * @param  array<string, string>  $audit  The selection that logbook links carry back to the audit.
     */
    public static function make(array $table, array $audit = []): self
    {
        $columns = array_map(fn (array $column): array => [
            'code' => $column['code'],
            'label' => $column['label'],
            'description' => $column['description'],
            'evidence' => self::EVIDENCE[$column['evidence']],
            'unit' => self::unitLabel($column['unit']),
            'parent' => $column['parent'],
            'isParent' => $column['role'] === 'composed_parent',
            'children' => array_values(array_map(fn (array $child): string => $child['code'], array_filter($table['columns'], fn (array $child): bool => $child['parent'] === $column['code']))),
            'supported' => $column['supported'],
            'note' => (string) PayAuditText::plain($column['note']),
        ], $table['columns']);

        $header = array_diff_key($table['header'], ['gross' => true]);
        $hidden = array_values(array_filter(self::HIDE_WHEN_EMPTY, fn (string $code): bool => self::isEmpty($table, $code)));
        $hiddenCodes = [...$hidden, ...array_column(array_filter($columns, fn (array $column): bool => in_array($column['parent'], $hidden, true)), 'code')];

        return new self(
            columns: $columns,
            tableColumns: array_values(array_filter($columns, fn (array $column): bool => ! in_array($column['code'], $hiddenCodes, true))),
            hiddenColumns: $hidden,
            days: array_map(fn (array $day): array => self::day($day, $audit), $table['days']),
            totals: array_map(fn (array $total): array => self::total($total), $table['totals']),
            header: array_map(fn (string $key, array $cell): array => [
                'label' => match (true) {
                    str_starts_with($key, 'line_guarantee:') => 'Line Guarantee · '.substr($key, strlen('line_guarantee:')),
                    $key === 'line_guarantee' => 'Line Guarantee',
                    default => 'Credit Hours Due',
                },
                'cell' => self::cell($cell),
            ], array_keys($header), $header),
            gross: self::cell($table['header']['gross']),
            months: array_map(fn (array $month): array => [
                'label' => $month['label'],
                'range' => $month['starts_on'].' to '.$month['ends_on'],
                'line' => $month['line'],
                'awardReason' => $month['award_reason'],
            ], $table['bid_months'] ?? []),
            summaryGroups: array_map(fn (array $group): array => [
                'key' => $group['key'],
                'label' => $group['label'],
                'deferred' => $group['deferred'],
                'perMonth' => $group['per_month'] ?? false,
                'note' => (string) PayAuditText::plain($group['note']),
                'items' => array_map(fn (array $item): array => [
                    'code' => $item['code'],
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'evidence' => self::EVIDENCE[$item['evidence']] ?? $item['evidence'],
                    'cells' => array_map(fn (array $cell): array => self::cell($cell), $item['cells'] ?? (isset($item['cell']) ? ['period' => $item['cell']] : [])),
                ], $group['items']),
            ], $table['summary_groups']),
            unsupportedMappings: array_map(fn (array $mapping): array => [...$mapping, 'evidence' => self::EVIDENCE[$mapping['evidence']]], PayAuditColumnRegistry::unsupportedMappings()),
            repeatFooter: count($table['days']) > 14,
        );
    }

    /**
     * Whether every day of a column is zero or blank. A day that needs evidence or is not calculated
     * keeps the column, so an open item is never hidden.
     *
     * @param  Table  $table
     */
    private static function isEmpty(array $table, string $code): bool
    {
        foreach ($table['days'] as $day) {
            $cell = $day['cells'][$code] ?? null;

            if ($cell === null) {
                continue;
            }

            if (in_array($cell['state'], ['needs_evidence', 'unsupported'], true)) {
                return false;
            }

            if ($cell['value'] !== null && ! ExactSeconds::rational($cell['value'])->isZero()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Day  $day
     * @param  array<string, string>  $audit
     * @return array<string, mixed>
     */
    private static function day(array $day, array $audit): array
    {
        $date = CarbonImmutable::parse($day['date'], 'UTC');
        $sources = $day['sources'];

        return [
            'date' => $day['date'],
            'dayNumber' => $date->format('j'),
            'weekday' => $date->format('D'),
            'fullDate' => $date->format('D j M Y'),
            'completed' => $day['completed'],
            'source' => match (true) {
                $sources === [] => null,
                count($sources) > 1 => 'Mixed',
                default => self::SOURCES[$sources[0]] ?? ucfirst($sources[0]),
            },
            'sourceTitle' => implode(' and ', array_map(fn (string $source): string => self::SOURCES[$source] ?? $source, $sources)),
            'details' => $day['details'],
            'equipment' => implode(', ', $day['equipment']),
            'cells' => array_map(fn (array $cell): array => self::cell($cell), $day['cells']),
            'activities' => array_map(fn (array $activity): array => [
                'key' => $activity['key'],
                'source' => $activity['source'] === 'mixed' ? 'Logbook + Schedule' : self::SOURCES[$activity['source']],
                'classification' => $activity['classification'],
                'inclusion' => $activity['inclusion'],
                'designator' => $activity['designator'] ?? '—',
                'sequence' => $activity['sequence'],
                'equipment' => implode(' · ', array_filter([$activity['equipment'], $activity['tail_number']])),
                'participation' => match ($activity['participation']) {
                    'operating' => 'Operating',
                    'deadhead' => 'Deadhead',
                    'ground_transfer' => 'Ground transfer',
                    default => null,
                },
                'route' => $activity['route'],
                'std' => self::instant($activity['std'], $day['date']),
                'sta' => self::instant($activity['sta'], $day['date']),
                'atd' => self::instant($activity['atd'], $day['date']),
                'ata' => self::instant($activity['ata'], $day['date']),
                'scheduled' => self::duration($activity['scheduled_seconds']),
                'actual' => self::duration($activity['actual_seconds']),
                'credit' => self::cell($activity['credit']),
                'entryHref' => $activity['entry_public_id'] === null ? null : route('logbook.entries.show', array_filter(['entry' => $activity['entry_public_id'], 'audit' => $audit])),
                'revision' => $activity['revision_number'],
                'notes' => $activity['notes'],
            ], $day['activities']),
            'review' => $day['review'],
        ];
    }

    /**
     * @param  Cell  $cell
     * @return DisplayCell
     */
    private static function cell(array $cell): array
    {
        $partial = in_array($cell['state'], ['needs_evidence', 'unsupported'], true) && $cell['known_subtotal'] !== null && ExactSeconds::isPositive($cell['known_subtotal']);
        $value = $cell['state'] === 'known' ? $cell['value'] : ($partial ? $cell['known_subtotal'] : null);

        return [
            'state' => $cell['state'],
            ...self::format($value, $cell['unit']),
            'partial' => $partial,
            'label' => match ($cell['state']) {
                'known' => '',
                'needs_evidence' => $partial ? 'Known part only; inputs missing' : 'Inputs missing',
                'unsupported' => $partial ? 'Known part only; not calculated in full' : 'Not calculated',
                'not_applicable' => 'Not applicable',
                default => 'Unknown',
            },
            'reason' => PayAuditText::plain($cell['reason']),
            'condition' => $cell['condition'] ?? null,
        ];
    }

    /**
     * @param  Total  $total
     * @return DisplayCell
     */
    private static function total(array $total): array
    {
        $nothingKnown = $total['state'] === 'unknown' && $total['missing'] === 0 && ($total['known_subtotal'] === null || ! ExactSeconds::isPositive($total['known_subtotal']));
        $value = $total['state'] === 'known' ? $total['value'] : ($nothingKnown ? null : $total['known_subtotal']);

        return [
            'state' => $total['state'],
            ...self::format($value, $total['unit']),
            'partial' => $value !== null && $total['state'] !== 'known' && $total['state'] !== 'unsupported',
            'label' => match (true) {
                $total['state'] === 'known' => 'Complete',
                $total['state'] === 'unsupported' => 'Not calculated',
                $nothingKnown => 'Unknown',
                default => 'Known subtotal',
            },
            'reason' => PayAuditText::plain($total['reason']),
            'condition' => null,
        ];
    }

    /**
     * An exact duration as H:MM, with :SS only when it is not a whole minute, and decimal hours.
     * Fractions of a second round half up for display only.
     *
     * @param  Seconds  $value
     * @return array{clock: string, decimal: string}
     */
    public static function seconds(int|string $value): array
    {
        $seconds = ExactSeconds::displaySeconds($value);
        $clock = intdiv($seconds, 3600).':'.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT);

        return [
            'clock' => $seconds % 60 === 0 ? $clock : $clock.':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT),
            'decimal' => LogbookDuration::decimal($seconds),
        ];
    }

    /**
     * @param  Seconds|null  $value
     * @return array{clock: ?string, decimal: ?string, text: ?string}
     */
    private static function format(int|string|null $value, string $unit): array
    {
        if ($value === null) {
            return ['clock' => null, 'decimal' => null, 'text' => null];
        }

        if ($unit === 'seconds') {
            return [...self::seconds($value), 'text' => null];
        }

        $whole = ExactSeconds::displaySeconds($value);

        return match ($unit) {
            'cents' => ['clock' => null, 'decimal' => null, 'text' => '$'.number_format($whole / 100, 2)],
            'days' => ['clock' => null, 'decimal' => null, 'text' => number_format($whole / 100, 2).' d'],
            default => ['clock' => null, 'decimal' => null, 'text' => number_format($whole).' mi'],
        };
    }

    /**
     * @return array{clock: string, decimal: string}|null
     */
    private static function duration(?int $seconds): ?array
    {
        return $seconds === null ? null : ['clock' => LogbookDuration::clock($seconds), 'decimal' => LogbookDuration::decimal($seconds)];
    }

    /**
     * A UTC instant as HH:MMZ, prefixed with the date when it falls on another day than the row.
     *
     * @return array{iso: string, text: string}|null
     */
    private static function instant(?string $iso, string $rowDate): ?array
    {
        if ($iso === null) {
            return null;
        }

        $instant = CarbonImmutable::parse($iso)->utc();
        $text = $instant->format('H:i').'Z';

        return ['iso' => $iso, 'text' => $instant->toDateString() === $rowDate ? $text : $instant->format('M j').' '.$text];
    }

    private static function unitLabel(string $unit): string
    {
        return match ($unit) {
            'seconds' => 'Hours',
            'days' => 'Days',
            'cents' => 'USD',
            default => 'Miles',
        };
    }
}
