<?php

namespace App\Actions\Logbook;

use App\Enums\LogbookEntrySource;
use App\Models\Aircraft;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records an immutable confirmed revision of a logbook entry. This is the only path that
 * changes confirmed actuals and pilot logging facts. Amending a confirmed entry needs a
 * reason and keeps the earlier revisions; a stale form is rejected by the entry version.
 */
class ConfirmLogbookEntry
{
    /**
     * @param  array<string, mixed>  $attributes  Revision attributes from LogbookEntryFields or an import.
     * @param  array<string, mixed>|null  $evidence  Retained source values that do not map to a field.
     */
    public function handle(User $user, ?LogbookEntry $entry, array $attributes, ?int $expectedVersion, LogbookEntrySource $source, ?string $reason = null, ?PilotFlightLeg $leg = null, ?array $evidence = null): LogbookEntryRevision
    {
        try {
            return DB::transaction(fn (): LogbookEntryRevision => $this->write($user, $entry, $attributes, $expectedVersion, $source, $reason, $leg, $evidence), 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['form' => 'This flight already has a logbook entry. Open it from your logbook to amend it.']);
        }
    }

    /**
     * Runs inside the caller's transaction, for batch imports.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>|null  $evidence
     */
    public function write(User $user, ?LogbookEntry $entry, array $attributes, ?int $expectedVersion, LogbookEntrySource $source, ?string $reason = null, ?PilotFlightLeg $leg = null, ?array $evidence = null): LogbookEntryRevision
    {
        if ($leg !== null) {
            abort_unless($leg->user_id === $user->id, 404);
        }

        if ($entry === null) {
            $entry = $user->logbookEntries()->create([
                'pilot_flight_leg_id' => $leg?->id,
                'kind' => $attributes['kind'],
                'flight_date' => $attributes['flight_date'],
                'version' => 1,
            ]);
        } else {
            abort_unless($entry->user_id === $user->id, 404);
            $entry = LogbookEntry::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $entry->version !== $expectedVersion) {
                throw ValidationException::withMessages(['form' => 'This entry changed in another tab. Copy any unsaved input, then reload to continue.']);
            }
        }

        $previous = $entry->currentRevision;
        $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;

        if ($previous !== null && $reason === null) {
            throw ValidationException::withMessages(['amendmentReason' => 'Give a reason for amending a confirmed entry.']);
        }

        $tail = $attributes['tail_number'] ?? null;
        $revision = $entry->revisions()->create([
            ...$attributes,
            'number' => ($previous->number ?? 0) + 1,
            'previous_revision_id' => $previous?->id,
            'source' => $source,
            'confirmed_at' => now(),
            'amendment_reason' => $previous === null ? null : $reason,
            'aircraft_id' => is_string($tail) ? Aircraft::query()->byTailNumber($tail)->value('id') : null,
            'source_evidence' => $evidence,
        ]);

        $entry->forceFill([
            'current_revision_id' => $revision->id,
            'kind' => $revision->kind,
            'flight_date' => $revision->flight_date,
            'draft' => null,
            'version' => $entry->version + 1,
        ])->save();

        return $revision->setRelation('entry', $entry);
    }
}
