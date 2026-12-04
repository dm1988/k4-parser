<?php

namespace App\Services\Logbook\LogTen;

use App\DTOs\LogbookSourceFile;

/**
 * Reads a LogTen Pro "Export Flights (Tab)" report. The reader is quote-aware, so quoted
 * tabs, quotes, and multiline remarks stay inside their record. Header whitespace is
 * trimmed, fields are mapped by name, and a record with the wrong field count is reported
 * instead of shifted.
 */
class LogTenTabReader
{
    public const REQUIRED_HEADERS = ['flight_flightDate'];

    public function read(string $path): LogbookSourceFile
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return new LogbookSourceFile([], [], blockingError: 'The file could not be read.');
        }

        try {
            $header = fgetcsv($handle, null, "\t", '"', '');

            if (! is_array($header) || $header === [null]) {
                return new LogbookSourceFile([], [], blockingError: 'The file is empty.');
            }

            $headers = array_map(static fn (?string $name): string => trim(preg_replace('/\A\xEF\xBB\xBF/', '', (string) $name) ?? ''), $header);
            $duplicates = array_keys(array_filter(array_count_values(array_filter($headers, static fn (string $name): bool => $name !== '')), static fn (int $count): bool => $count > 1));

            if ($duplicates !== []) {
                return new LogbookSourceFile($headers, [], blockingError: 'The header repeats '.implode(', ', array_slice($duplicates, 0, 5)).'. Export the report again without duplicate columns.');
            }

            $missing = array_values(array_diff(self::REQUIRED_HEADERS, $headers));

            if ($missing !== []) {
                return new LogbookSourceFile($headers, [], blockingError: 'This does not look like a LogTen Pro Export Flights (Tab) report: the '.implode(', ', $missing).' column is missing.');
            }

            $records = [];
            $mismatched = 0;
            $number = 0;

            while (($fields = fgetcsv($handle, null, "\t", '"', '')) !== false) {
                if ($fields === [null] || $fields === ['']) {
                    continue;
                }

                $number++;

                if (count($fields) !== count($headers)) {
                    $records[$number] = null;
                    $mismatched++;

                    continue;
                }

                $records[$number] = array_combine($headers, array_map(static fn (?string $value): string => (string) $value, $fields));
            }

            $notes = array_values(array_map(static fn (string $name): string => 'Optional column '.$name.' is not in this export.', array_diff(LogTenRecordNormalizer::OPTIONAL_HEADERS, $headers)));

            return new LogbookSourceFile(
                $headers,
                $records,
                $notes,
                $mismatched > 0 ? $mismatched.' '.($mismatched === 1 ? 'record has' : 'records have').' a different number of fields than the header, so record boundaries are uncertain. Export the report again before importing.' : null,
            );
        } finally {
            fclose($handle);
        }
    }
}
