<?php

namespace App\Services\Logbook;

use App\Enums\LogbookImportOutcome;
use App\Models\LogbookEntryRevision;
use App\Models\LogbookSourceRecord;
use App\Models\User;

/**
 * Decides the preview outcome of each normalized record. A known source key with unchanged
 * facts is already imported; with changed facts it needs an explicit amendment. A record
 * without a known key that resembles an owned entry is a possible duplicate. Repeated keys
 * with contradictory facts in one file stay in review.
 */
class LogbookImportClassifier
{
    /**
     * @param  array<int, array{key: ?string, fingerprint: ?string, attributes: ?array<string, mixed>, reviewReasons: list<string>, invalidReasons: list<string>}>  $records
     * @return array<int, array{outcome: LogbookImportOutcome, reasons: list<string>}>
     */
    public function classify(User $user, string $format, string $sourceLogbook, array $records): array
    {
        $keys = array_values(array_unique(array_filter(array_column($records, 'key'))));
        $known = collect($keys)->chunk(500)->flatMap(fn ($chunk) => LogbookSourceRecord::query()
            ->where('user_id', $user->id)->where('source_format', $format)->where('source_logbook', $sourceLogbook)
            ->whereIn('external_key', $chunk->all())->pluck('fingerprint', 'external_key'))->all();
        $fingerprintsByKey = [];

        foreach ($records as $record) {
            if ($record['key'] !== null && $record['fingerprint'] !== null) {
                $fingerprintsByKey[$record['key']][$record['fingerprint']] = true;
            }
        }

        $existing = $this->existingSignatures($user);
        $seen = [];
        $outcomes = [];

        foreach ($records as $number => $record) {
            $key = $record['key'];

            $outcomes[$number] = match (true) {
                $record['invalidReasons'] !== [] || $record['attributes'] === null => ['outcome' => LogbookImportOutcome::Invalid, 'reasons' => $record['invalidReasons']],
                $record['reviewReasons'] !== [] => ['outcome' => LogbookImportOutcome::NeedsReview, 'reasons' => $record['reviewReasons']],
                $key !== null && count($fingerprintsByKey[$key] ?? []) > 1 => ['outcome' => LogbookImportOutcome::NeedsReview, 'reasons' => ['This record key appears more than once in the file with different values.']],
                $key !== null && isset($seen[$key]) => ['outcome' => LogbookImportOutcome::Duplicate, 'reasons' => ['Repeated in this file.']],
                $key !== null && isset($known[$key]) && $known[$key] === $record['fingerprint'] => ['outcome' => LogbookImportOutcome::Duplicate, 'reasons' => []],
                $key !== null && isset($known[$key]) => ['outcome' => LogbookImportOutcome::Changed, 'reasons' => ['Changed since it was imported. Applying it amends the existing entry and keeps the earlier revision.']],
                isset($existing[self::signature($record['attributes'])]) => ['outcome' => LogbookImportOutcome::PossibleMatch, 'reasons' => ['Your logbook already has a similar '.$record['attributes']['kind'].' on '.$record['attributes']['flight_date'].'. Select it only if this is a separate entry.']],
                default => ['outcome' => LogbookImportOutcome::New, 'reasons' => []],
            };

            if ($key !== null) {
                $seen[$key] = true;
            }
        }

        return $outcomes;
    }

    /**
     * A coarse identity for matching independent records: date, type, and either the flight
     * and route or, without them, the logged total.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function signature(array $attributes): string
    {
        $date = substr((string) $attributes['flight_date'], 0, 10);

        return implode('|', $attributes['flight_number'] !== null || $attributes['origin'] !== null
            ? [$date, $attributes['kind'], $attributes['flight_number'], $attributes['origin'], $attributes['destination']]
            : [$date, $attributes['kind'], 'total', $attributes['total_seconds']]);
    }

    /**
     * @return array<string, true>
     */
    private function existingSignatures(User $user): array
    {
        $signatures = [];

        LogbookEntryRevision::query()
            ->join('logbook_entries', 'logbook_entries.current_revision_id', '=', 'logbook_entry_revisions.id')
            ->where('logbook_entries.user_id', $user->id)
            ->select(['logbook_entry_revisions.flight_date', 'logbook_entry_revisions.kind', 'logbook_entry_revisions.flight_number', 'logbook_entry_revisions.origin', 'logbook_entry_revisions.destination', 'logbook_entry_revisions.total_seconds'])
            ->toBase()
            ->orderBy('logbook_entry_revisions.id')
            ->each(function (object $row) use (&$signatures): void {
                $signatures[self::signature([
                    'flight_date' => (string) $row->flight_date,
                    'kind' => $row->kind,
                    'flight_number' => $row->flight_number,
                    'origin' => $row->origin,
                    'destination' => $row->destination,
                    'total_seconds' => $row->total_seconds === null ? null : (int) $row->total_seconds,
                ])] = true;
            }, 1000);

        return $signatures;
    }
}
