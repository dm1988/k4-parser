<?php

namespace App\Console\Commands;

use App\Actions\Airports\ImportAirports;
use App\Exceptions\AirportImportException;
use Illuminate\Console\Command;

class ImportAirportsCommand extends Command
{
    private const int LISTED_CONFLICTS = 20;

    protected $signature = 'airports:import {path : CSV file with an id column and the airport columns} {--dry-run : Check the file without changing the airports}';

    protected $description = 'Replace the airports with the rows of a CSV file';

    public function handle(ImportAirports $importAirports): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = $importAirports->handle($this->argument('path'), $dryRun);
        } catch (AirportImportException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($result->conflicts !== []) {
            $this->warn(count($result->conflicts).' duplicates differ from the airport that was kept (lowest id):');
            $this->table(['ICAO', 'Kept id', 'Skipped id', 'Different fields'], array_slice($result->conflicts, 0, self::LISTED_CONFLICTS));
        }

        if ($result->sharedIatas !== []) {
            $this->warn(count($result->sharedIatas).' IATA codes belong to more than one airport: '.implode(', ', array_slice($result->sharedIatas, 0, self::LISTED_CONFLICTS)));
        }

        $this->info(sprintf(
            '%s %d airports from %d rows · %d duplicates skipped',
            $dryRun ? 'Validated' : 'Imported',
            $result->airports,
            $result->rows,
            $result->duplicates,
        ));

        return self::SUCCESS;
    }
}
