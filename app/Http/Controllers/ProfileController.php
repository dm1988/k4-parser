<?php

namespace App\Http\Controllers;

use App\Enums\CrewBidGoal;
use App\Enums\FlightTracker;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\CrewBidCredentialVault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'flightTrackers' => FlightTracker::cases(),
            'selectedFlightTracker' => FlightTracker::fromValue($request->user()?->flight_tracker_preference)->value,
            'bidGoalOptions' => CrewBidGoal::options(),
            'crewBidConnectionAvailable' => (bool) config('crew_bids.vault.enabled') || CrewBidCredentialVault::query()->where('user_id', $request->user()?->id)->exists(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $attributes = $request->validated();
        if (isset($attributes['crew_bid_default_goals'])) {
            $attributes['crew_bid_default_goals'] = array_values(array_filter($attributes['crew_bid_default_goals'], fn (?string $goal): bool => $goal !== null));
        }
        if (isset($attributes['crew_pay_settings'])) {
            $attributes['crew_pay_settings']['check_airman'] = (bool) $attributes['crew_pay_settings']['check_airman'];
        }
        $request->user()->fill($attributes);

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
