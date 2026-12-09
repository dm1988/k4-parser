<?php

namespace App\Actions\Logbook;

use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use App\Enums\LogbookImportOutcome;
use App\Enums\LogbookImportStatus;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use App\Models\LogbookImport;
use App\Models\LogbookImportRow;
use App\Models\LogbookSourceRecord;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Logbook\LogbookTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies the rows a pilot selected from a preview through the same confirmation action as
 * manual entries. Each batch commits on its own, every row records its outcome, and a retry
 * continues with the rows that have not been applied. Source state is rechecked inside the
 * batch, so a preview made stale by another import cannot overwrite newer data. A new entry
 * is linked to its suggested schedule leg only when the pilot kept that link and the leg is
 * still active and unlogged. A possible duplicate can instead be matched to the existing
 * entry, either keeping its facts or amending it with the imported values as a new revision.
 */
class ApplyLogbookImport
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private ConfirmLogbookEntry $confirmLogbookEntry,
        private LogbookTotals $totals,
    ) {}

    /**
     * @param  list<int>  $rowIds
     * @param  list<int>  $linkRowIds  Selected rows whose suggested schedule leg the pilot kept.
     * @return array<string, int>
     */
    public function handle(User $user, LogbookImport $import, array $rowIds, array $linkRowIds = []): array
    {
        $this->ensureApplicable($user, $import);

        $before = $this->totals->forUser($user);
        $counts = ['created' => 0, 'amended' => 0, 'duplicate' => 0, 'skipped' => 0];
        $selectable = array_map(static fn (LogbookImportOutcome $outcome): string => $outcome->value, array_filter(LogbookImportOutcome::cases(), static fn (LogbookImportOutcome $outcome): bool => $outcome->isSelectable()));

        $import->rows()->whereIn('id', $rowIds)->whereIn('outcome', $selectable)->whereNull('applied_at')
            ->orderBy('record_number')
            ->chunkById(self::BATCH_SIZE, function ($rows) use ($user, $import, $linkRowIds, &$counts): void {
                DB::transaction(function () use ($rows, $user, $import, $linkRowIds, &$counts): void {
                    $this->lockOwner($user);

                    foreach ($rows as $row) {
                        $counts[$this->applyRow($user, $import, $row, in_array($row->id, $linkRowIds, true))]++;
                    }
                });
            });

        $after = $this->totals->forUser($user);
        $import->forceFill([
            'status' => LogbookImportStatus::Applied,
            'applied_at' => now(),
            'summary' => [
                ...($import->summary ?? []),
                'applied' => $counts,
                'totals' => ['before' => $this->totalsSummary($before), 'after' => $this->totalsSummary($after)],
            ],
        ])->save();

        return $counts;
    }

    /**
     * Resolves a possible duplicate by matching it to one of its candidate entries. Linking
     * keeps the entry's facts; amending records the imported values as a new revision, with
     * blank incoming fields keeping the confirmed value. Either way the source key now points
     * at the entry, so a later import of the same record is recognized.
     *
     * @return 'linked'|'amended'
     */
    public function matchToEntry(User $user, LogbookImport $import, int $rowId, LogbookEntry $entry, int $expectedRevisionId, bool $amend): string
    {
        $this->ensureApplicable($user, $import);
        abort_unless($entry->user_id === $user->id, 404);

        return DB::transaction(function () use ($user, $import, $rowId, $entry, $expectedRevisionId, $amend): string {
            $this->lockOwner($user);
            $row = $import->rows()->whereKey($rowId)->lockForUpdate()->firstOrFail();
            $entry = LogbookEntry::query()->whereKey($entry->id)->with('currentRevision')->lockForUpdate()->firstOrFail();
            $normalized = $row->normalized ?? [];

            if ($row->outcome !== LogbookImportOutcome::PossibleMatch || $row->applied_at !== null || ! in_array($entry->id, $normalized['matches'] ?? [], true)) {
                throw ValidationException::withMessages(['apply' => 'This record was already resolved or no longer matches that entry. Reload the import.']);
            }

            if ($entry->current_revision_id !== $expectedRevisionId || $entry->isMarkedDuplicate()) {
                throw ValidationException::withMessages(['apply' => 'That entry changed since this preview. Reload the import and compare again.']);
            }

            if ($row->external_key !== null && LogbookSourceRecord::query()->where('user_id', $user->id)->where('source_format', $import->source_format)
                ->where('source_logbook', $import->source_logbook)->where('external_key', $row->external_key)->exists()) {
                throw ValidationException::withMessages(['apply' => 'This record was imported since this preview. Reload the import.']);
            }

            if ($amend && $entry->hasDraft()) {
                throw ValidationException::withMessages(['apply' => 'That entry has an amendment in progress. Finish or discard it before updating the entry from this import.']);
            }

            $revision = $entry->currentRevision;
            $outcome = 'linked';

            if ($amend) {
                $evidence = ($normalized['evidence'] ?? []) === [] ? null : ['logten' => $normalized['evidence'], 'import' => $import->public_id, 'record' => $row->record_number];
                $revision = $this->confirmLogbookEntry->write(
                    $user, $entry, $this->merge($revision, $this->attributes($normalized['attributes'] ?? [])), null, LogbookEntrySource::LogTenImport,
                    'Updated from LogTen Pro import of '.$import->created_at?->format('M j, Y').', record '.$row->record_number.', which you matched to this entry.',
                    evidence: $evidence,
                );
                $outcome = 'amended';
            }

            if ($row->external_key !== null) {
                LogbookSourceRecord::query()->create([
                    'user_id' => $user->id,
                    'source_format' => $import->source_format,
                    'source_logbook' => $import->source_logbook,
                    'external_key' => $row->external_key,
                    'logbook_entry_id' => $entry->id,
                    'fingerprint' => (string) $row->fingerprint,
                    'logbook_entry_revision_id' => $revision?->id,
                ]);
            }

            $this->record($row, $outcome, $entry->id, $revision?->id);

            return $outcome;
        }, 3);
    }

    private function ensureApplicable(User $user, LogbookImport $import): void
    {
        abort_unless($import->user_id === $user->id, 404);

        if ($import->status === LogbookImportStatus::Discarded || ($import->file_notes['blocking'] ?? null) !== null) {
            throw ValidationException::withMessages(['apply' => 'This import cannot be applied. Upload the export again.']);
        }
    }

    private function lockOwner(User $user): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
        }
    }

    private function applyRow(User $user, LogbookImport $import, LogbookImportRow $row, bool $linkLeg = false): string
    {
        $normalized = $row->normalized ?? [];
        $attributes = $this->attributes($normalized['attributes'] ?? []);
        $evidence = ($normalized['evidence'] ?? []) === [] ? null : ['logten' => $normalized['evidence'], 'import' => $import->public_id, 'record' => $row->record_number];
        $source = $row->external_key === null ? null : LogbookSourceRecord::query()
            ->where('user_id', $user->id)->where('source_format', $import->source_format)
            ->where('source_logbook', $import->source_logbook)->where('external_key', $row->external_key)
            ->first();

        if ($source !== null && $source->fingerprint === $row->fingerprint) {
            return $this->record($row, 'duplicate', $source->logbook_entry_id, $source->logbook_entry_revision_id);
        }

        if ($source !== null && $row->outcome !== LogbookImportOutcome::Changed) {
            return $this->record($row, 'skipped');
        }

        if ($source !== null) {
            $entry = $source->entry()->with('currentRevision')->firstOrFail();
            $merged = $this->merge($entry->currentRevision, $attributes);
            $revision = $this->confirmLogbookEntry->write($user, $entry, $merged, null, LogbookEntrySource::LogTenImport, 'Updated from LogTen Pro import of '.$import->created_at?->format('M j, Y').', record '.$row->record_number.'.', evidence: $evidence);
            $source->forceFill(['fingerprint' => $row->fingerprint, 'logbook_entry_revision_id' => $revision->id])->save();

            return $this->record($row, 'amended', $entry->id, $revision->id);
        }

        if ($row->outcome === LogbookImportOutcome::Changed) {
            return $this->record($row, 'skipped');
        }

        $revision = $this->confirmLogbookEntry->write($user, null, $attributes, null, LogbookEntrySource::LogTenImport, leg: $linkLeg ? $this->unloggedLeg($user, $normalized['leg'] ?? null) : null, evidence: $evidence);

        if ($row->external_key !== null) {
            LogbookSourceRecord::query()->create([
                'user_id' => $user->id,
                'source_format' => $import->source_format,
                'source_logbook' => $import->source_logbook,
                'external_key' => $row->external_key,
                'logbook_entry_id' => $revision->logbook_entry_id,
                'fingerprint' => (string) $row->fingerprint,
                'logbook_entry_revision_id' => $revision->id,
            ]);
        }

        return $this->record($row, 'created', $revision->logbook_entry_id, $revision->id);
    }

    /**
     * The suggested leg, if it is still the pilot's, active, and has no logbook entry.
     */
    private function unloggedLeg(User $user, mixed $legId): ?PilotFlightLeg
    {
        if (! is_int($legId)) {
            return null;
        }

        return $user->pilotFlightLegs()->active()->whereKey($legId)->whereDoesntHave('logbookEntry')->lockForUpdate()->first();
    }

    private function record(LogbookImportRow $row, string $outcome, ?int $entryId = null, ?int $revisionId = null): string
    {
        $row->forceFill(['applied_outcome' => $outcome, 'applied_at' => now(), 'logbook_entry_id' => $entryId, 'applied_revision_id' => $revisionId])->save();

        return $outcome;
    }

    /**
     * Incoming blank fields keep the confirmed value; supplied fields replace it.
     *
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function merge(?LogbookEntryRevision $current, array $incoming): array
    {
        if ($current === null) {
            return $incoming;
        }

        $merged = [];

        foreach ($incoming as $field => $value) {
            $merged[$field] = $value ?? $current->getAttribute($field);
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function attributes(array $stored): array
    {
        $attributes = $stored;
        $attributes['kind'] = LogbookEntryKind::from((string) $stored['kind']);
        $attributes['flight_date'] = CarbonImmutable::createFromFormat('!Y-m-d', (string) $stored['flight_date'], 'UTC');

        foreach (['out_at', 'off_at', 'on_at', 'in_at'] as $field) {
            $attributes[$field] = ($stored[$field] ?? null) === null ? null : CarbonImmutable::parse((string) $stored[$field], 'UTC');
        }

        return $attributes;
    }

    /**
     * @param  array<string, array{kind: LogbookEntryKind, entries: int, timed: int, durations: array<string, ?int>, counts: array<string, ?int>}>  $totals
     * @return array<string, array{entries: int, total: int}>
     */
    private function totalsSummary(array $totals): array
    {
        return array_map(static fn (array $total): array => ['entries' => $total['entries'], 'total' => $total['durations']['total_seconds'] ?? 0], $totals);
    }
}
