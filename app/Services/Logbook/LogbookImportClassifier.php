<?php

namespace App\Services\Logbook;

use App\DTOs\FlightRecord;
use App\Enums\LogbookImportOutcome;
use App\Models\LogbookSourceRecord;
use App\Models\User;

/**
 * Decides the preview outcome of each normalized record. A known source key with unchanged
 * facts is already imported; with changed facts it needs an explicit amendment. A record
 * without a known key that is likely the same flight as an owned entry (by the matching
 * rules in `FlightRecordMatcher`) is a possible duplicate and names its candidates. Repeated
 * keys with contradictory facts in one file stay in review. Each record also names the one
 * schedule leg it belongs to, when exactly one qualifies.
 */
class LogbookImportClassifier
{
    public function __construct(private FlightRecordCandidates $candidates) {}

    /**
     * @param  array<int, array{key: ?string, fingerprint: ?string, attributes: ?array<string, mixed>, reviewReasons: list<string>, invalidReasons: list<string>}>  $records
     * @return array<int, array{outcome: LogbookImportOutcome, reasons: list<string>, matches: list<int>, leg: ?int}>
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

        $unkeyed = [];

        foreach ($records as $number => $record) {
            if ($record['attributes'] !== null && $record['invalidReasons'] === [] && ($record['key'] === null || ! isset($known[$record['key']]))) {
                $unkeyed[$number] = FlightRecord::fromAttributes($record['attributes']);
            }
        }

        $candidates = $this->candidates->forRecords($user, $unkeyed, resolveAirports: true);
        $seen = [];
        $outcomes = [];

        foreach ($records as $number => $record) {
            $key = $record['key'];
            $matches = $candidates[$number]['entries'] ?? [];

            $outcome = match (true) {
                $record['invalidReasons'] !== [] || $record['attributes'] === null => ['outcome' => LogbookImportOutcome::Invalid, 'reasons' => $record['invalidReasons']],
                $record['reviewReasons'] !== [] => ['outcome' => LogbookImportOutcome::NeedsReview, 'reasons' => $record['reviewReasons']],
                $key !== null && count($fingerprintsByKey[$key] ?? []) > 1 => ['outcome' => LogbookImportOutcome::NeedsReview, 'reasons' => ['This record key appears more than once in the file with different values.']],
                $key !== null && isset($seen[$key]) => ['outcome' => LogbookImportOutcome::Duplicate, 'reasons' => ['Repeated in this file.']],
                $key !== null && isset($known[$key]) && $known[$key] === $record['fingerprint'] => ['outcome' => LogbookImportOutcome::Duplicate, 'reasons' => []],
                $key !== null && isset($known[$key]) => ['outcome' => LogbookImportOutcome::Changed, 'reasons' => ['Changed since it was imported. Applying it amends the existing entry and keeps the earlier revision.']],
                $matches !== [] => ['outcome' => LogbookImportOutcome::PossibleMatch, 'reasons' => [count($matches) === 1
                    ? 'Your logbook already has an entry that looks like this flight. Link or update that entry, or add this as a separate entry.'
                    : 'Your logbook already has '.count($matches).' entries that look like this flight. Choose the one it matches, or add this as a separate entry.']],
                default => ['outcome' => LogbookImportOutcome::New, 'reasons' => []],
            };

            $outcomes[$number] = [...$outcome, 'matches' => $outcome['outcome'] === LogbookImportOutcome::PossibleMatch ? $matches : [], 'leg' => $candidates[$number]['leg'] ?? null];

            if ($key !== null) {
                $seen[$key] = true;
            }
        }

        return $outcomes;
    }
}
