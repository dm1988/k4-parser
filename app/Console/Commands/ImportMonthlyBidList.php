<?php

namespace App\Console\Commands;

use App\Services\CrewBids\MonthlyBidList;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ImportMonthlyBidList extends Command
{
    protected $signature = 'crew-bids:import-monthly-list {path} {period} {fleet} {--dry-run}';

    protected $description = 'Validate and import the monthly CA and FO bidding ranks from a fleet worksheet';

    public function handle(MonthlyBidList $lists): int
    {
        $period = $this->argument('period');
        $fleet = $this->argument('fleet');
        try {
            $roster = $lists->read($this->argument('path'), $period, $fleet);
        } catch (ValidationException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        if (! $this->option('dry-run')) {
            $lists->store($period, $fleet, $roster);
        }
        $this->info(sprintf('%s %s B%s · %d CA · %d FO', $this->option('dry-run') ? 'Validated' : 'Imported', $period, $fleet, count($roster['CA']), count($roster['FO'])));

        return self::SUCCESS;
    }
}
