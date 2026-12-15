<?php

namespace App\Actions\CrewBids;

use App\Enums\CrewBidActivity;
use App\Models\CrewBidUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecordCrewBidUsage
{
    /** Counts the activity once the surrounding work commits. A failed count is reported and never interrupts the user. */
    public function handle(User $user, CrewBidActivity $activity): void
    {
        $usage = ['user_id' => $user->id, 'used_on' => now('UTC')->toDateString(), 'activity' => $activity->value, 'uses' => 1];

        DB::afterCommit(static function () use ($usage): void {
            try {
                CrewBidUsage::query()->upsert([$usage], ['user_id', 'used_on', 'activity'], ['uses' => DB::raw('crew_bid_usages.uses + 1')]);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
