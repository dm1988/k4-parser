<?php

namespace App\Services\Auth;

use App\Models\RememberToken;
use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Gives each browser its own "remember me" token. Laravel keeps one token per user, so signing out
 * on any device used to end "remember me" on every other device. Each token here is one row in
 * `remember_tokens`, stored as a SHA-256 hash; the session guard and its cookie are unchanged.
 */
class DeviceRememberUserProvider extends EloquentUserProvider
{
    /** How stale `last_used_at` may get before a restore records it, so each request does not write. */
    private const LAST_USED_RESOLUTION_MINUTES = 60;

    /**
     * Restores a user from a remember cookie only when its token matches an unexpired row of theirs.
     *
     * @param  mixed  $identifier
     * @param  mixed  $token
     */
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        $user = $this->retrieveById($identifier);

        if (! $user instanceof User || ! is_string($token) || $token === '') {
            return null;
        }

        $record = $user->rememberTokens()
            ->where('token_hash', RememberToken::hashToken($token))
            ->where('expires_at', '>', now())
            ->first();

        if ($record === null) {
            return null;
        }

        if ($record->last_used_at === null || $record->last_used_at->lt(now()->subMinutes(self::LAST_USED_RESOLUTION_MINUTES))) {
            $record->forceFill(['last_used_at' => now()])->save();
        }

        $user->useDeviceRememberToken($token, $record);

        return $user;
    }

    /**
     * Replaces this browser's token: its previous row, if this request knows it, is deleted and a
     * new one is stored. Other browsers' tokens are untouched.
     *
     * @param  mixed  $token
     */
    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        if (! $user instanceof User || ! is_string($token)) {
            parent::updateRememberToken($user, $token);

            return;
        }

        $user->deviceRememberRecord()?->delete();

        $record = $user->rememberTokens()->create([
            'token_hash' => RememberToken::hashToken($token),
            'expires_at' => now()->addMinutes(RememberToken::LIFETIME_MINUTES),
        ]);

        $user->useDeviceRememberToken($token, $record);
    }
}
