<?php

namespace Tests\Concerns;

use App\Actions\Auth\IssueDeviceToken;
use App\Models\User;

trait UsesScheduleApi
{
    private function enableScheduleApi(): void
    {
        config([
            'features.schedule_api.enabled' => true,
            'features.schedule_extractor.enabled' => true,
            'features.schedule_extractor.for_all_users' => true,
        ]);
    }

    /** Sends the following requests with a real device token, as a fresh request would authenticate. */
    private function withDeviceToken(User $user): static
    {
        return $this->withPlainToken($user->createToken('iPhone', [IssueDeviceToken::ABILITY], now()->addDay())->plainTextToken);
    }

    private function withPlainToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
