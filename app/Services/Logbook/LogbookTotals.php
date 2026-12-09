<?php

namespace App\Services\Logbook;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntryRevision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Totals from each entry's current confirmed revision, per entry type. Flight and simulator
 * time stay separate, drafts and amendment drafts never count, and seconds are summed
 * before any rounding for display. A sum stays null when no counted revision recorded the
 * value, so an unknown total remains distinct from a recorded zero.
 *
 * @phpstan-type KindTotals array{kind: LogbookEntryKind, entries: int, timed: int, durations: array<string, ?int>, counts: array<string, ?int>}
 */
class LogbookTotals
{
    /**
     * Totals for every confirmed entry, or for those whose confirmed flight date falls
     * within the inclusive UTC period.
     *
     * @return array<string, KindTotals>
     */
    public function forUser(User $user, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $query = self::confirmedRevisions($user, $from, $to)
            ->groupBy('logbook_entry_revisions.kind')
            ->selectRaw('logbook_entry_revisions.kind as entry_kind, count(*) as entries, count(logbook_entry_revisions.total_seconds) as timed');

        foreach ([...array_keys(LogbookEntryRevision::DURATIONS), ...array_keys(LogbookEntryRevision::COUNTS)] as $column) {
            $query->selectRaw("sum(logbook_entry_revisions.{$column}) as {$column}");
        }

        $rows = $query->toBase()->get();
        $totals = [];

        foreach (LogbookEntryKind::cases() as $kind) {
            $row = $rows->firstWhere('entry_kind', $kind->value);

            if ($row === null) {
                continue;
            }

            $totals[$kind->value] = [
                'kind' => $kind,
                'entries' => (int) $row->entries,
                'timed' => (int) $row->timed,
                'durations' => self::sums($row, array_keys(LogbookEntryRevision::DURATIONS)),
                'counts' => self::sums($row, array_keys(LogbookEntryRevision::COUNTS)),
            ];
        }

        return $totals;
    }

    /**
     * The owner's current confirmed revisions, limited to an inclusive UTC flight-date
     * period when one is given. Amendment drafts never replace the confirmed revision here,
     * and entries marked as a duplicate of another entry are left out.
     *
     * @return Builder<LogbookEntryRevision>
     */
    public static function confirmedRevisions(User $user, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        return LogbookEntryRevision::query()
            ->join('logbook_entries', 'logbook_entries.current_revision_id', '=', 'logbook_entry_revisions.id')
            ->where('logbook_entries.user_id', $user->id)
            ->whereNull('logbook_entries.duplicate_of_entry_id')
            ->when($from !== null, fn (Builder $query) => $query->where('logbook_entry_revisions.flight_date', '>=', $from?->toDateString().' 00:00:00'))
            ->when($to !== null, fn (Builder $query) => $query->where('logbook_entry_revisions.flight_date', '<=', $to?->toDateString().' 00:00:00'));
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, ?int>
     */
    private static function sums(object $row, array $columns): array
    {
        $sums = [];

        foreach ($columns as $column) {
            $sums[$column] = $row->{$column} === null ? null : (int) $row->{$column};
        }

        return $sums;
    }
}
