<?php

namespace App\Actions\Logbook;

use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use App\Enums\LogbookImportOutcome;
use App\Enums\LogbookImportStatus;
use App\Models\LogbookEntryRevision;
use App\Models\LogbookImport;
use App\Models\LogbookImportRow;
use App\Models\LogbookSourceRecord;
use App\Models\User;
use App\Services\Logbook\LogbookTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies the rows a pilot selected from a preview through the same confirmation action as
 * manual entries. Each batch commits on its own, every row records its outcome, and a retry
 * continues with the rows that have not been applied. Source state is rechecked inside the
 * batch, so a preview made stale by another import cannot overwrite newer data.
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
     * @return array<string, int>
     */
    public function handle(User $user, LogbookImport $import, array $rowIds): array
    {
        abort_unless($import->user_id === $user->id, 404);

        if ($import->status === LogbookImportStatus::Discarded || ($import->file_notes['blocking'] ?? null) !== null) {
            throw ValidationException::withMessages(['apply' => 'This import cannot be applied. Upload the export again.']);
        }

        $before = $this->totals->forUser($user);
        $counts = ['created' => 0, 'amended' => 0, 'duplicate' => 0, 'skipped' => 0];
        $selectable = array_map(static fn (LogbookImportOutcome $outcome): string => $outcome->value, array_filter(LogbookImportOutcome::cases(), static fn (LogbookImportOutcome $outcome): bool => $outcome->isSelectable()));

        $import->rows()->whereIn('id', $rowIds)->whereIn('outcome', $selectable)->whereNull('applied_at')
            ->orderBy('record_number')
            ->chunkById(self::BATCH_SIZE, function ($rows) use ($user, $import, &$counts): void {
                DB::transaction(function () use ($rows, $user, $import, &$counts): void {
                    if (DB::connection()->getDriverName() !== 'sqlite') {
                        User::query()->whereKey($user->id)->lockForUpdate()->first();
                    }

                    foreach ($rows as $row) {
                        $counts[$this->applyRow($user, $import, $row)]++;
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

    private function applyRow(User $user, LogbookImport $import, LogbookImportRow $row): string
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

        $revision = $this->confirmLogbookEntry->write($user, null, $attributes, null, LogbookEntrySource::LogTenImport, evidence: $evidence);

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
