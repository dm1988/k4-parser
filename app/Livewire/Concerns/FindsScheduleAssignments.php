<?php

namespace App\Livewire\Concerns;

use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Access to the signed-in pilot's own schedule, shared by the Schedule page's components.
 */
trait FindsScheduleAssignments
{
    /**
     * The owner's assignment for a `leg:{public_id}` or `activity:{public_id}` reference.
     * Another pilot's reference is not found.
     */
    private function assignment(User $user, string $reference): PilotFlightLeg|ScheduleActivity
    {
        abort_unless(preg_match('/\A(leg|activity):([0-9a-z]{26})\z/', $reference, $match) === 1, 404);

        $query = $match[1] === 'leg' ? $user->pilotFlightLegs() : $user->scheduleActivities();

        return $query->where('public_id', $match[2])->firstOrFail();
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('use-pilot-schedule');

        return $user;
    }
}
