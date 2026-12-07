<?php

namespace Database\Factories;

use App\Models\RememberToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RememberToken>
 */
class RememberTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token_hash' => RememberToken::hashToken(Str::random(60)),
            'last_used_at' => null,
            'expires_at' => now()->addMinutes(RememberToken::LIFETIME_MINUTES),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }
}
