<?php

namespace App\DTOs;

final readonly class AirportImportResult
{
    /**
     * @param  int  $duplicates  Rows left out because an earlier row has the same ICAO code
     * @param  list<array{code: string, kept_id: int, skipped_id: int, fields: string}>  $conflicts  Duplicates that differ from the row that was kept
     * @param  list<string>  $sharedIatas  IATA codes used by more than one airport
     */
    public function __construct(
        public int $rows,
        public int $airports,
        public int $duplicates,
        public array $conflicts,
        public array $sharedIatas,
    ) {}
}
