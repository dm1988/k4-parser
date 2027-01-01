<?php

namespace App\Actions\Airports;

use App\DTOs\AirportImportResult;
use App\Exceptions\AirportImportException;
use App\Models\Airport;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the airports table with the rows of a CSV file.
 *
 * The whole file is checked first and the replacement is one transaction, so a bad file or a
 * failed write keeps the airports that were there. Running it again gives the same table.
 */
final class ImportAirports
{
    private const array FIELDS = ['code_icao', 'code_iata', 'name', 'type', 'city', 'state', 'country', 'latitude', 'longitude', 'elevation', 'timezone'];

    private const array MAX_LENGTHS = ['code_icao' => 10, 'code_iata' => 3, 'name' => 255, 'type' => 255, 'city' => 255, 'state' => 255, 'country' => 255, 'timezone' => 255];

    private const array RANGES = ['latitude' => 90, 'longitude' => 180, 'elevation' => 100_000];

    private const int CHUNK_SIZE = 500;

    /** @throws AirportImportException */
    public function handle(string $path, bool $dryRun = false): AirportImportResult
    {
        $rows = iterator_to_array($this->rows($path));

        if ($rows === []) {
            throw new AirportImportException('The file has no airports.');
        }

        ksort($rows);
        $airports = [];
        $keptIds = [];
        $conflicts = [];
        $iatas = [];

        foreach ($rows as $id => $row) {
            $icao = $row['code_icao'];

            if ($icao !== null && isset($keptIds[$icao])) {
                $fields = array_keys(array_diff_assoc($row, $airports[$keptIds[$icao]]) + array_diff_assoc($airports[$keptIds[$icao]], $row));

                if ($fields !== []) {
                    $conflicts[] = ['code' => $icao, 'kept_id' => $keptIds[$icao], 'skipped_id' => $id, 'fields' => implode(', ', $fields)];
                }

                continue;
            }

            if ($icao !== null) {
                $keptIds[$icao] = $id;
            }

            if ($row['code_iata'] !== null) {
                $iatas[] = $row['code_iata'];
            }

            $airports[$id] = $row;
        }

        if (! $dryRun) {
            $this->replace($airports);
        }

        return new AirportImportResult(
            rows: count($rows),
            airports: count($airports),
            duplicates: count($rows) - count($airports),
            conflicts: $conflicts,
            sharedIatas: array_map(strval(...), array_keys(array_filter(array_count_values($iatas), static fn (int $count): bool => $count > 1))),
        );
    }

    /** @param  array<int, array<string, ?string>>  $airports */
    private function replace(array $airports): void
    {
        DB::transaction(function () use ($airports): void {
            Airport::query()->delete();
            $timestamps = ['created_at' => now(), 'updated_at' => now()];

            foreach (array_chunk($airports, self::CHUNK_SIZE, true) as $chunk) {
                $records = [];

                foreach ($chunk as $id => $row) {
                    $records[] = ['id' => $id, ...$row, ...$timestamps];
                }

                Airport::query()->insert($records);
            }
        });
    }

    /** @return Generator<int, array<string, ?string>> */
    private function rows(string $path): Generator
    {
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new AirportImportException("Cannot read {$path}.");
        }

        try {
            $header = fgetcsv($handle, escape: '') ?: [];
            $missing = array_diff(['id', ...self::FIELDS], $header);

            if ($missing !== []) {
                throw new AirportImportException('The file is missing these columns: '.implode(', ', $missing).'.');
            }

            $seen = [];

            for ($number = 2; ($values = fgetcsv($handle, escape: '')) !== false; $number++) {
                if ($values === [null]) {
                    continue;
                }

                if (count($values) !== count($header)) {
                    throw new AirportImportException("Row {$number} has ".count($values).' columns instead of '.count($header).'.');
                }

                $record = array_combine($header, $values);
                $id = filter_var($record['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                if ($id === false || isset($seen[$id])) {
                    throw new AirportImportException("Row {$number} needs its own positive id.");
                }

                $seen[$id] = true;

                yield $id => $this->normalize($record, $number);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array<string, ?string>  $record
     * @return array<string, ?string>
     */
    private function normalize(array $record, int $number): array
    {
        $row = [];

        foreach (self::FIELDS as $field) {
            $value = trim((string) $record[$field]);
            $row[$field] = $value === '' ? null : $value;
        }

        foreach (['code_icao', 'code_iata'] as $field) {
            $row[$field] = $row[$field] === null ? null : strtoupper($row[$field]);
        }

        if ($row['name'] === null) {
            throw new AirportImportException("Row {$number} has no name.");
        }

        foreach (self::MAX_LENGTHS as $field => $length) {
            if (mb_strlen((string) $row[$field]) > $length) {
                throw new AirportImportException("Row {$number} has a {$field} longer than {$length} characters.");
            }
        }

        foreach (self::RANGES as $field => $limit) {
            if ($row[$field] !== null && (! is_numeric($row[$field]) || abs((float) $row[$field]) > $limit)) {
                throw new AirportImportException("Row {$number} has an invalid {$field}.");
            }
        }

        return $row;
    }
}
