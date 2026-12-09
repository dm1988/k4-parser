<?php

namespace App\Actions\Logbook;

use App\Enums\LogbookImportStatus;
use App\Models\LogbookImport;
use App\Models\User;
use App\Services\Logbook\LogbookImportClassifier;
use App\Services\Logbook\LogTen\LogTenRecordNormalizer;
use App\Services\Logbook\LogTen\LogTenTabReader;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Parses an uploaded LogTen Pro export and records a read-only preview with one row per
 * logical record, each with the owned entries it may duplicate and the schedule leg it may
 * belong to. Parsing and matching happen outside the write transaction. The same file with the same
 * settings reopens its existing preview, so a retry resumes where it stopped.
 */
class PreviewLogbookImport
{
    public function __construct(
        private LogTenTabReader $reader,
        private LogTenRecordNormalizer $normalizer,
        private LogbookImportClassifier $classifier,
    ) {}

    public function handle(User $user, string $path, string $timeBasis, string $sourceLogbook): LogbookImport
    {
        $digest = (string) hash_file('sha256', $path);
        $identity = ['source_format' => LogbookImport::FORMAT_LOGTEN_TAB, 'source_logbook' => $sourceLogbook, 'file_digest' => $digest, 'time_basis' => $timeBasis];
        $existing = $user->logbookImports()->where($identity)->first();

        if ($existing !== null && $existing->status !== LogbookImportStatus::Discarded) {
            return $existing;
        }

        $file = $this->reader->read($path);

        if ($file->blockingError !== null && $file->records === []) {
            throw ValidationException::withMessages(['upload' => $file->blockingError]);
        }

        $records = [];

        foreach ($file->records as $number => $record) {
            $normalized = $record === null
                ? ['key' => null, 'attributes' => null, 'evidence' => [], 'reviewReasons' => [], 'invalidReasons' => ['The record has a different number of fields than the header.'], 'notes' => []]
                : $this->normalizer->normalize($record, $timeBasis);
            $records[$number] = [...$normalized, 'fingerprint' => $normalized['attributes'] === null ? null : self::fingerprint($normalized['attributes'])];
        }

        $outcomes = $this->classifier->classify($user, LogbookImport::FORMAT_LOGTEN_TAB, $sourceLogbook, $records);

        try {
            return DB::transaction(function () use ($user, $existing, $identity, $file, $records, $outcomes): LogbookImport {
                $existing?->delete();
                $import = $user->logbookImports()->create([
                    ...$identity,
                    'parser_version' => LogTenRecordNormalizer::PARSER_VERSION,
                    'status' => LogbookImportStatus::Preview,
                    'record_count' => count($records),
                    'file_notes' => ['notes' => $file->notes, 'blocking' => $file->blockingError],
                    'summary' => ['preview' => array_count_values(array_map(static fn (array $outcome): string => $outcome['outcome']->value, $outcomes))],
                ]);
                $now = now();

                foreach (array_chunk($records, 200, preserve_keys: true) as $chunk) {
                    $rows = [];

                    foreach ($chunk as $number => $record) {
                        $rows[] = [
                            'logbook_import_id' => $import->id,
                            'record_number' => $number,
                            'external_key' => $record['key'],
                            'fingerprint' => $record['fingerprint'],
                            'outcome' => $outcomes[$number]['outcome']->value,
                            'reasons' => json_encode($outcomes[$number]['reasons'], JSON_THROW_ON_ERROR),
                            'normalized' => Crypt::encryptString(json_encode([
                                'attributes' => $record['attributes'],
                                'evidence' => $record['evidence'],
                                'notes' => $record['notes'],
                                'matches' => $outcomes[$number]['matches'],
                                'leg' => $outcomes[$number]['leg'],
                            ], JSON_THROW_ON_ERROR)),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    $import->rows()->insert($rows);
                }

                return $import;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $user->logbookImports()->where($identity)->first() ?? throw $exception;
        }
    }

    /**
     * Identifies the normalized facts, including the time basis that produced them. Keyed by
     * the application key so the stored digest does not reveal private values.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function fingerprint(array $attributes): string
    {
        ksort($attributes);

        return hash_hmac('sha256', json_encode($attributes, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
