<?php

namespace App\Actions\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Timebox;
use Laravel\Sanctum\NewAccessToken;

class IssueDeviceToken
{
    public const string ABILITY = 'schedule:extract';

    /** Failed sign-ins take at least this long, so timing does not reveal which emails have accounts. */
    private const int MINIMUM_FAILURE_MICROSECONDS = 400_000;

    public function __construct(private readonly Timebox $timebox) {}

    public function handle(string $email, #[\SensitiveParameter] string $password, string $deviceName): NewAccessToken
    {
        $user = $this->timebox->call(function (Timebox $timebox) use ($email, $password): ?User {
            $provider = Auth::createUserProvider('users');
            $user = $provider?->retrieveByCredentials(['email' => $email]);

            if (! $user instanceof User || ! $provider->validateCredentials($user, ['password' => $password])) {
                return null;
            }

            $timebox->returnEarly();

            return $user;
        }, self::MINIMUM_FAILURE_MICROSECONDS);

        if ($user === null) {
            throw new ApiException(401, 'invalid_credentials', 'The email or password is incorrect.');
        }

        if (! $user->canUseScheduleApi()) {
            throw new ApiException(403, 'account_ineligible', 'This account cannot use schedule extraction. Verify your email address or contact support.');
        }

        return $user->createToken($deviceName, [self::ABILITY], now()->addDays((int) config('schedule.api.token_days')));
    }
}
