<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\PilotFlightAcceptanceSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use LogicException;

#[Signature('pilot:seed-acceptance {email : Existing, empty .test pilot account with lifecycle access}')]
#[Description('Prepare synthetic release, logbook and import-review data in local or testing only')]
class SeedPilotFlightAcceptance extends Command
{
    public function handle(PilotFlightAcceptanceSeeder $seeder): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Acceptance data is available only in local or testing. Nothing was changed.');

            return self::FAILURE;
        }

        $email = trim((string) $this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || ! str_ends_with(strtolower($email), '.test')) {
            $this->error('Use an existing dedicated .test account. Nothing was changed.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('Create the dedicated .test account first. This command does not create accounts or credentials.');

            return self::FAILURE;
        }

        try {
            $seeder->run($user);
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Synthetic acceptance data created. Open Logbook and Import LogTen Pro as this account.');
        $this->line('Confirmed totals: Flight 51:00; Simulator 2:00; Positioning 0:30; Ground 0:15.');
        $this->line('Preview: 106 records; 101 initially selected; Flight 100:00 and Simulator 2:00.');

        return self::SUCCESS;
    }
}
