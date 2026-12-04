<?php

namespace App\Services\Logbook;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntryRevision;
use App\Models\User;

/**
 * Totals from each entry's current confirmed revision, per entry type. Flight and simulator
 * time stay separate, drafts and amendment drafts never count, and seconds are summed
 * before any rounding for display.
 */
class LogbookTotals
{
    /**
     * @return array<string, array{kind: LogbookEntryKind, entries: int, total: int, pic: int, sic: int, night: int}>
     */
    public function forUser(User $user): array
    {
        $rows = LogbookEntryRevision::query()
            ->join('logbook_entries', 'logbook_entries.current_revision_id', '=', 'logbook_entry_revisions.id')
            ->where('logbook_entries.user_id', $user->id)
            ->groupBy('logbook_entry_revisions.kind')
            ->selectRaw('logbook_entry_revisions.kind as entry_kind, count(*) as entries, sum(total_seconds) as total, sum(pic_seconds) as pic, sum(sic_seconds) as sic, sum(night_seconds) as night')
            ->toBase()
            ->get();
        $totals = [];

        foreach (LogbookEntryKind::cases() as $kind) {
            $row = $rows->firstWhere('entry_kind', $kind->value);

            if ($row === null) {
                continue;
            }

            $totals[$kind->value] = [
                'kind' => $kind,
                'entries' => (int) $row->entries,
                'total' => (int) $row->total,
                'pic' => (int) $row->pic,
                'sic' => (int) $row->sic,
                'night' => (int) $row->night,
            ];
        }

        return $totals;
    }
}
