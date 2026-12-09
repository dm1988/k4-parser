<?php

namespace App\Services\Logbook;

use App\DTOs\FlightRecord;
use App\DTOs\FlightRecordComparison;
use App\Enums\LogbookDuplicateDecision;
use App\Models\LogbookDuplicateReview;
use App\Models\LogbookEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Finds pairs of the pilot's counted, confirmed entries that are likely the same flight and
 * have not been reviewed. Pairs the pilot called separate flights, and entries already
 * marked as duplicates, are left out. Only entries of the same type within a day of each
 * other are compared, so the full logbook is read once as light rows.
 *
 * @phpstan-type DuplicatePair array{first: LogbookEntry, second: LogbookEntry, comparison: FlightRecordComparison}
 */
class LogbookDuplicateFinder
{
    public function __construct(private FlightRecordMatcher $matcher) {}

    /**
     * Unresolved likely duplicates with at least one entry in the inclusive UTC period, or
     * across the whole logbook without one.
     *
     * @return list<DuplicatePair>
     */
    public function pairs(User $user, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $entryIds = $this->entriesWithNeighbours($user, $from, $to);

        if ($entryIds === []) {
            return [];
        }

        $entries = LogbookEntry::query()->whereKey($entryIds)->with(['currentRevision', 'leg'])->orderBy('flight_date')->orderBy('id')->get();
        $records = $entries->mapWithKeys(fn (LogbookEntry $entry): array => [$entry->id => FlightRecord::fromRevision($entry->currentRevision, $entry->pilot_flight_leg_id)]);
        $this->matcher->prepare($user, $records->all());
        $separate = $this->separatePairs($user);
        $pairs = [];

        foreach ($entries as $index => $first) {
            foreach ($entries->slice($index + 1) as $second) {
                if ($first->kind !== $second->kind || abs($first->flight_date->diffInDays($second->flight_date)) > 1 || isset($separate[min($first->id, $second->id).'-'.max($first->id, $second->id)])) {
                    continue;
                }

                if (! $this->touchesPeriod($first, $second, $from, $to)) {
                    continue;
                }

                $comparison = $this->matcher->compare($records[$first->id], $records[$second->id]);

                if ($comparison->likely) {
                    $pairs[] = ['first' => $first, 'second' => $second, 'comparison' => $comparison];
                }
            }
        }

        return $pairs;
    }

    /**
     * Counted confirmed entries that share their type with another entry within a day, read
     * without hydrating models.
     *
     * @return list<int>
     */
    private function entriesWithNeighbours(User $user, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $rows = LogbookEntry::query()->whereBelongsTo($user)->confirmed()->counted()
            ->when($from !== null, fn ($query) => $query->where('flight_date', '>=', $from?->subDay()->toDateString()))
            ->when($to !== null, fn ($query) => $query->where('flight_date', '<=', $to?->addDay()->toDateString()))
            ->toBase()->get(['id', 'kind', 'flight_date']);
        $byDay = [];

        foreach ($rows as $row) {
            $byDay[$row->kind][substr((string) $row->flight_date, 0, 10)][] = (int) $row->id;
        }

        $ids = [];

        foreach ($byDay as $days) {
            foreach ($days as $day => $dayIds) {
                $next = $days[CarbonImmutable::parse($day)->addDay()->toDateString()] ?? [];

                if (count($dayIds) > 1 || $next !== []) {
                    $ids = [...$ids, ...$dayIds, ...$next];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array<string, true>
     */
    private function separatePairs(User $user): array
    {
        $pairs = [];
        $rows = LogbookDuplicateReview::query()->whereBelongsTo($user)->where('decision', LogbookDuplicateDecision::Separate)
            ->toBase()->get(['logbook_entry_id', 'other_entry_id']);

        foreach ($rows as $row) {
            $pairs[min((int) $row->logbook_entry_id, (int) $row->other_entry_id).'-'.max((int) $row->logbook_entry_id, (int) $row->other_entry_id)] = true;
        }

        return $pairs;
    }

    private function touchesPeriod(LogbookEntry $first, LogbookEntry $second, ?CarbonImmutable $from, ?CarbonImmutable $to): bool
    {
        $inPeriod = static fn (LogbookEntry $entry): bool => ($from === null || $entry->flight_date->greaterThanOrEqualTo($from->startOfDay()))
            && ($to === null || $entry->flight_date->lessThanOrEqualTo($to->startOfDay()));

        return $inPeriod($first) || $inPeriod($second);
    }
}
