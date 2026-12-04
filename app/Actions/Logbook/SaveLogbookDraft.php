<?php

namespace App\Actions\Logbook;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps unconfirmed edits on the entry, outside its confirmed revisions, so totals and
 * exports continue to use the last confirmed revision.
 */
class SaveLogbookDraft
{
    /**
     * @param  array<string, string>  $form
     */
    public function handle(User $user, ?LogbookEntry $entry, array $form, ?int $expectedVersion, ?PilotFlightLeg $leg = null): LogbookEntry
    {
        try {
            return DB::transaction(function () use ($user, $entry, $form, $expectedVersion, $leg): LogbookEntry {
                if ($entry === null) {
                    abort_if($leg !== null && $leg->user_id !== $user->id, 404);

                    return $user->logbookEntries()->create([
                        'pilot_flight_leg_id' => $leg?->id,
                        'kind' => LogbookEntryKind::from($form['kind']),
                        'flight_date' => $form['flight_date'],
                        'draft' => $form,
                        'version' => 1,
                    ]);
                }

                $locked = $this->locked($user, $entry, $expectedVersion);
                $locked->forceFill([
                    'draft' => $form,
                    'version' => $locked->version + 1,
                    ...($locked->isConfirmed() ? [] : ['kind' => LogbookEntryKind::from($form['kind']), 'flight_date' => $form['flight_date']]),
                ])->save();

                return $locked;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['form' => 'This flight already has a logbook entry. Open it from your logbook to continue.']);
        }
    }

    /**
     * Discards the draft. An entry that was never confirmed is removed with it.
     */
    public function discard(User $user, LogbookEntry $entry, int $expectedVersion): ?LogbookEntry
    {
        return DB::transaction(function () use ($user, $entry, $expectedVersion): ?LogbookEntry {
            $locked = $this->locked($user, $entry, $expectedVersion);

            if (! $locked->isConfirmed()) {
                $locked->delete();

                return null;
            }

            $locked->forceFill(['draft' => null, 'version' => $locked->version + 1])->save();

            return $locked;
        }, 3);
    }

    public function linkLeg(User $user, LogbookEntry $entry, ?PilotFlightLeg $leg, int $expectedVersion): LogbookEntry
    {
        abort_if($leg !== null && $leg->user_id !== $user->id, 404);

        try {
            return DB::transaction(function () use ($user, $entry, $leg, $expectedVersion): LogbookEntry {
                $locked = $this->locked($user, $entry, $expectedVersion);
                $locked->forceFill(['pilot_flight_leg_id' => $leg?->id, 'version' => $locked->version + 1])->save();

                return $locked;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['form' => 'That flight already has a logbook entry.']);
        }
    }

    private function locked(User $user, LogbookEntry $entry, ?int $expectedVersion): LogbookEntry
    {
        abort_unless($entry->user_id === $user->id, 404);
        $locked = LogbookEntry::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

        if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
            throw ValidationException::withMessages(['form' => 'This entry changed in another tab. Copy any unsaved input, then reload to continue.']);
        }

        return $locked;
    }
}
