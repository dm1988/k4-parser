<?php

namespace App\Actions\Logbook;

use App\Enums\LogbookDuplicateDecision;
use App\Models\LogbookDuplicateReview;
use App\Models\LogbookEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a pilot's decision about a possible duplicate pair. Nothing is deleted and no
 * flight fact is copied: separate flights stop being flagged, and a duplicate keeps every
 * revision but stops counting until it is restored. A schedule link moves to the kept entry
 * only when that entry has none, and moves back on restore. Each decision is appended to the
 * history with the revisions the pilot reviewed, and a pair that changed since it was shown
 * is refused.
 */
class ResolveLogbookDuplicate
{
    public function separate(User $user, LogbookEntry $first, LogbookEntry $second, int $firstRevisionId, int $secondRevisionId): void
    {
        DB::transaction(function () use ($user, $first, $second, $firstRevisionId, $secondRevisionId): void {
            [$first, $second] = $this->lockedPair($user, $first, $second, $firstRevisionId, $secondRevisionId);
            [$low, $high] = $first->id < $second->id ? [$first, $second] : [$second, $first];

            LogbookDuplicateReview::query()->create([
                'user_id' => $user->id,
                'logbook_entry_id' => $low->id,
                'other_entry_id' => $high->id,
                'decision' => LogbookDuplicateDecision::Separate,
                'logbook_entry_revision_id' => $low->current_revision_id,
                'other_revision_id' => $high->current_revision_id,
            ]);
        }, 3);
    }

    public function markDuplicate(User $user, LogbookEntry $duplicate, LogbookEntry $kept, int $duplicateRevisionId, int $keptRevisionId): void
    {
        DB::transaction(function () use ($user, $duplicate, $kept, $duplicateRevisionId, $keptRevisionId): void {
            [$duplicate, $kept] = $this->lockedPair($user, $duplicate, $kept, $duplicateRevisionId, $keptRevisionId);

            if ($duplicate->pilot_flight_leg_id !== null && $kept->pilot_flight_leg_id !== null && $duplicate->pilot_flight_leg_id !== $kept->pilot_flight_leg_id) {
                throw ValidationException::withMessages(['duplicates' => 'These entries are linked to different flights on your schedule, so they are separate flights. Unlink one first if that link is wrong.']);
            }

            if (LogbookEntry::query()->where('duplicate_of_entry_id', $duplicate->id)->exists()) {
                throw ValidationException::withMessages(['duplicates' => 'Another entry is marked as a duplicate of this one. Restore that entry first, or keep this one.']);
            }

            $movedLeg = $duplicate->pilot_flight_leg_id !== null && $kept->pilot_flight_leg_id === null ? $duplicate->pilot_flight_leg_id : null;

            $duplicate->forceFill([
                'duplicate_of_entry_id' => $kept->id,
                'pilot_flight_leg_id' => $movedLeg === null ? $duplicate->pilot_flight_leg_id : null,
                'version' => $duplicate->version + 1,
            ])->save();

            if ($movedLeg !== null) {
                $kept->forceFill(['pilot_flight_leg_id' => $movedLeg, 'version' => $kept->version + 1])->save();
            }

            LogbookDuplicateReview::query()->create([
                'user_id' => $user->id,
                'logbook_entry_id' => $duplicate->id,
                'other_entry_id' => $kept->id,
                'decision' => LogbookDuplicateDecision::Duplicate,
                'logbook_entry_revision_id' => $duplicate->current_revision_id,
                'other_revision_id' => $kept->current_revision_id,
                'moved_leg_id' => $movedLeg,
            ]);
        }, 3);
    }

    public function restore(User $user, LogbookEntry $entry, int $expectedVersion): void
    {
        DB::transaction(function () use ($user, $entry, $expectedVersion): void {
            abort_unless($entry->user_id === $user->id, 404);
            $entry = LogbookEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->version !== $expectedVersion) {
                throw ValidationException::withMessages(['duplicates' => 'This entry changed in another tab. Reload to continue.']);
            }

            if (! $entry->isMarkedDuplicate()) {
                return;
            }

            $kept = LogbookEntry::query()->whereKey($entry->duplicate_of_entry_id)->lockForUpdate()->first();
            $marked = LogbookDuplicateReview::query()->whereBelongsTo($user)->where('logbook_entry_id', $entry->id)
                ->where('decision', LogbookDuplicateDecision::Duplicate)->latest('id')->first();
            $legBack = $kept !== null && $marked?->moved_leg_id !== null && $kept->pilot_flight_leg_id === $marked->moved_leg_id && $entry->pilot_flight_leg_id === null
                ? $marked->moved_leg_id : null;

            if ($legBack !== null) {
                $kept->forceFill(['pilot_flight_leg_id' => null, 'version' => $kept->version + 1])->save();
            }

            $entry->forceFill([
                'duplicate_of_entry_id' => null,
                'pilot_flight_leg_id' => $legBack ?? $entry->pilot_flight_leg_id,
                'version' => $entry->version + 1,
            ])->save();

            LogbookDuplicateReview::query()->create([
                'user_id' => $user->id,
                'logbook_entry_id' => $entry->id,
                'other_entry_id' => $kept->id ?? $entry->id,
                'decision' => LogbookDuplicateDecision::Restored,
                'logbook_entry_revision_id' => $entry->current_revision_id,
                'other_revision_id' => $kept?->current_revision_id,
                'moved_leg_id' => $legBack,
            ]);
        }, 3);
    }

    /**
     * Both entries, locked, after checking ownership, that both are confirmed and still
     * counted, and that their confirmed revisions are the ones the pilot reviewed.
     *
     * @return array{0: LogbookEntry, 1: LogbookEntry}
     */
    private function lockedPair(User $user, LogbookEntry $first, LogbookEntry $second, int $firstRevisionId, int $secondRevisionId): array
    {
        abort_unless($first->user_id === $user->id && $second->user_id === $user->id, 404);
        abort_if($first->id === $second->id, 404);

        $locked = LogbookEntry::query()->whereKey([$first->id, $second->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $first = $locked->get($first->id);
        $second = $locked->get($second->id);

        if ($first === null || $second === null
            || $first->current_revision_id !== $firstRevisionId || $second->current_revision_id !== $secondRevisionId
            || $first->isMarkedDuplicate() || $second->isMarkedDuplicate()) {
            throw ValidationException::withMessages(['duplicates' => 'One of these entries changed since you reviewed it. Review the pair again.']);
        }

        if ($first->kind !== $second->kind) {
            throw ValidationException::withMessages(['duplicates' => 'Only entries of the same type can be the same flight.']);
        }

        return [$first, $second];
    }
}
