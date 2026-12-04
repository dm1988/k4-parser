<?php

namespace App\View\Models;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntryRevision;
use App\Services\Logbook\LogbookDuration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Review → Flight time: confirmed logbook totals for one UTC period in three separate
 * categories, the period shortcuts, and a row per counted entry with links to its sources.
 * Unknown values are omitted rather than shown as zero.
 *
 * @phpstan-import-type KindTotals from \App\Services\Logbook\LogbookTotals
 *
 * @phpstan-type Category array{key: string, label: string, entries: int, untimed: int, total: string, details: list<array{label: string, value: string}>, breakdown: list<array{label: string, entries: int, total: string}>}
 * @phpstan-type Preset array{label: string, query: array{date_from: string, date_to: string}, active: bool}
 * @phpstan-type Row array{id: string, date: string, title: string, detail: string, total: ?string, revision: int, amending: bool, entryHref: string, scheduleHref: ?string}
 */
final readonly class FlightTimeReportViewModel
{
    /** Each report category and the entry kinds it counts. */
    private const CATEGORIES = [
        'flight' => ['label' => 'Flight', 'kinds' => [LogbookEntryKind::Flight]],
        'simulator' => ['label' => 'Simulator', 'kinds' => [LogbookEntryKind::Simulator]],
        'non-flying' => ['label' => 'Non-flying', 'kinds' => [LogbookEntryKind::Positioning, LogbookEntryKind::Ground]],
    ];

    /**
     * @param  list<Category>  $categories
     * @param  list<Preset>  $presets
     */
    public function __construct(
        public string $periodLabel,
        public array $categories,
        public array $presets,
        public bool $hasEntries,
    ) {}

    /**
     * @param  array<string, KindTotals>  $totals
     */
    public static function make(array $totals, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today): self
    {
        return new self(
            periodLabel: self::periodLabel($from, $to),
            categories: array_map(
                static fn (string $key): array => self::category($key, $totals),
                array_keys(self::CATEGORIES),
            ),
            presets: self::presets($from, $to, $today),
            hasEntries: $totals !== [],
        );
    }

    /**
     * @param  Collection<int, LogbookEntryRevision>  $revisions
     * @return list<Row>
     */
    public static function rows(Collection $revisions): array
    {
        return $revisions->map(static function (LogbookEntryRevision $revision): array {
            $entry = $revision->entry;

            return [
                'id' => $entry->public_id,
                'date' => $revision->flight_date->format('M j, Y'),
                'title' => implode(' · ', array_filter([$revision->displayDesignator(), $revision->routeLabel()])) ?: $revision->kind->label(),
                'detail' => implode(' · ', array_filter([$revision->kind->label(), $revision->tail_number, $revision->source->label()])),
                'total' => $revision->total_seconds === null ? null : LogbookDuration::clock($revision->total_seconds),
                'revision' => $revision->number,
                'amending' => $entry->hasDraft(),
                'entryHref' => route('logbook.entries.show', $entry->public_id),
                'scheduleHref' => $entry->leg?->scheduleUrl(),
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, KindTotals>  $totals
     * @return Category
     */
    private static function category(string $key, array $totals): array
    {
        $kinds = array_values(array_filter(
            array_map(static fn (LogbookEntryKind $kind): ?array => $totals[$kind->value] ?? null, self::CATEGORIES[$key]['kinds']),
        ));
        $durations = self::combine(array_map(static fn (array $total): array => $total['durations'], $kinds));
        $counts = self::combine(array_map(static fn (array $total): array => $total['counts'], $kinds));
        $details = [];

        foreach (LogbookEntryRevision::DURATIONS as $column => $label) {
            if ($column !== 'total_seconds' && $durations[$column] !== null) {
                $details[] = ['label' => $label, 'value' => LogbookDuration::clock($durations[$column])];
            }
        }

        foreach (LogbookEntryRevision::COUNTS as $column => $label) {
            if ($counts[$column] !== null) {
                $details[] = ['label' => $label, 'value' => (string) $counts[$column]];
            }
        }

        $entries = array_sum(array_column($kinds, 'entries'));

        return [
            'key' => $key,
            'label' => self::CATEGORIES[$key]['label'],
            'entries' => $entries,
            'untimed' => $entries - array_sum(array_column($kinds, 'timed')),
            'total' => LogbookDuration::clock($durations['total_seconds'] ?? 0),
            'details' => $details,
            'breakdown' => count(self::CATEGORIES[$key]['kinds']) < 2 ? [] : array_map(
                static fn (array $total): array => ['label' => $total['kind']->label(), 'entries' => $total['entries'], 'total' => LogbookDuration::clock($total['durations']['total_seconds'] ?? 0)],
                $kinds,
            ),
        ];
    }

    /**
     * Adds each column across kinds; a column stays null when no kind recorded it.
     *
     * @param  list<array<string, ?int>>  $sums
     * @return array<string, ?int>
     */
    private static function combine(array $sums): array
    {
        $columns = [...array_keys(LogbookEntryRevision::DURATIONS), ...array_keys(LogbookEntryRevision::COUNTS)];
        $combined = array_fill_keys($columns, null);

        foreach ($sums as $sum) {
            foreach ($sum as $column => $value) {
                if ($value !== null) {
                    $combined[$column] = ($combined[$column] ?? 0) + $value;
                }
            }
        }

        return $combined;
    }

    /**
     * @return list<Preset>
     */
    private static function presets(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today): array
    {
        $today = $today->utc()->startOfDay();
        $lastMonth = $today->startOfMonth()->subMonthNoOverflow();
        $periods = [
            'This month' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'Last month' => [$lastMonth, $lastMonth->endOfMonth()->startOfDay()],
            'Last 90 days' => [$today->subDays(89), $today],
            'Year to date' => [$today->startOfYear(), $today],
            'Last 12 months' => [$today->startOfMonth()->subMonthsNoOverflow(11), $today->endOfMonth()->startOfDay()],
        ];
        $presets = [];

        foreach ($periods as $label => [$start, $end]) {
            $presets[] = [
                'label' => $label,
                'query' => ['date_from' => $start->toDateString(), 'date_to' => $end->toDateString()],
                'active' => $start->equalTo($from) && $end->equalTo($to),
            ];
        }

        return $presets;
    }

    private static function periodLabel(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->equalTo($to)) {
            return $from->format('M j, Y');
        }

        return $from->format($from->year === $to->year ? 'M j' : 'M j, Y').' – '.$to->format('M j, Y');
    }
}
