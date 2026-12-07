<?php

namespace App\Models;

use Database\Factories\RememberTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One browser's "remember me" token. Only its SHA-256 hash is stored; the plain token lives in that
 * browser's remember cookie. Signing out revokes this row alone, and a password change revokes
 * every row for the user.
 */
#[Fillable(['user_id', 'token_hash', 'last_used_at', 'expires_at'])]
#[Hidden(['token_hash'])]
class RememberToken extends Model
{
    /** @use HasFactory<RememberTokenFactory> */
    use HasFactory;

    use MassPrunable;

    /** Laravel's remember-cookie lifetime, 400 days, so a token never outlives its cookie. */
    public const LIFETIME_MINUTES = 576000;

    /** @return array{last_used_at: 'immutable_datetime', expires_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public static function hashToken(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }
}
