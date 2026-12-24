<?php

namespace App\Services\Infrastructure;

use App\Exceptions\FlightPlanResultSaveException;
use App\Models\FlightPlanResult;
use App\Models\User;
use Illuminate\Support\Str;

class FlightPlanResultStore
{
    /** @param array<string, mixed> $flightPlan */
    public function save(User $user, array $flightPlan): string
    {
        $resultKey = (string) Str::ulid();

        $result = FlightPlanResult::query()->updateOrCreate(
            ['user_id' => $user->getKey()],
            [
                'result_key' => $resultKey,
                'payload' => $flightPlan,
                'user_ramp_fuel' => null,
            ],
        );

        if ($result->getRawOriginal('result_key') !== $resultKey) {
            throw new FlightPlanResultSaveException;
        }

        return $resultKey;
    }

    /** @return array<string, mixed>|null */
    public function get(User $user, string $resultKey): ?array
    {
        if (! Str::isUlid($resultKey)) {
            return null;
        }

        $payload = FlightPlanResult::query()
            ->whereBelongsTo($user)
            ->where('result_key', $resultKey)
            ->value('payload');

        return is_array($payload) ? $payload : null;
    }

    /**
     * The ramp fuel the pilot entered for this result, in the release's ramp fuel unit.
     */
    public function userRampFuel(User $user, string $resultKey): ?int
    {
        if (! Str::isUlid($resultKey)) {
            return null;
        }

        $amount = FlightPlanResult::query()
            ->whereBelongsTo($user)
            ->where('result_key', $resultKey)
            ->value('user_ramp_fuel');

        return $amount === null ? null : (int) $amount;
    }

    /**
     * Saves the pilot's ramp fuel only while this result is still the user's current one.
     *
     * The owner and result key are matched in the same UPDATE, so a replacement release saved
     * concurrently (which reuses the row) never receives fuel checked against the previous one.
     * MySQL counts only changed rows, so an unchanged re-save is confirmed by a key lookup.
     */
    public function saveUserRampFuel(User $user, string $resultKey, ?int $amount): bool
    {
        if (! Str::isUlid($resultKey)) {
            return false;
        }

        $currentResult = FlightPlanResult::query()
            ->whereBelongsTo($user)
            ->where('result_key', $resultKey);

        if ($currentResult->clone()->update(['user_ramp_fuel' => $amount]) > 0) {
            return true;
        }

        return $currentResult->where('user_ramp_fuel', $amount)->exists();
    }

    public function latest(User $user): ?FlightPlanResult
    {
        return FlightPlanResult::query()
            ->whereBelongsTo($user)
            ->latest('updated_at')
            ->first();
    }

    public function delete(User $user, string $resultKey): void
    {
        if (! Str::isUlid($resultKey)) {
            return;
        }

        FlightPlanResult::query()
            ->whereBelongsTo($user)
            ->where('result_key', $resultKey)
            ->delete();
    }
}
