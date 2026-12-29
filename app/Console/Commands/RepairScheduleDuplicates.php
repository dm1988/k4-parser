<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PilotSchedule\ScheduleDuplicates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('schedule:repair-duplicates {--user= : Only this user ID} {--apply : Save the repairs instead of only listing them}')]
#[Description('Combines roster assignments saved twice by earlier imports and restores 24-hour 1-in-7 rests')]
class RepairScheduleDuplicates extends Command
{
    public function handle(ScheduleDuplicates $duplicates): int
    {
        $apply = (bool) $this->option('apply');
        $count = 0;

        User::query()->whereHas('scheduleImports')
            ->when($this->option('user') !== null, fn ($query) => $query->whereKey($this->option('user')))
            ->eachById(function (User $user) use ($duplicates, $apply, &$count): void {
                foreach ($duplicates->repair($user, $apply) as $repair) {
                    $count++;
                    $this->line("User {$user->id} · {$repair['action']} · {$repair['assignment']} · {$repair['reason']}");
                }
            });

        $this->info($apply ? "Saved {$count} repairs." : "Found {$count} repairs. Run again with --apply to save them.");

        return self::SUCCESS;
    }
}
