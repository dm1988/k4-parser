<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            'has_bought_coffee' => false,
            'role' => 'user',
            'crew_bids_access' => false,
        ];
    }

    /**
     * The user has unsubscribed from product update emails.
     */
    public function optedOutOfMarketingEmails(): static
    {
        return $this->state(fn (array $attributes) => [
            'marketing_emails_opted_out_at' => now(),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the user is an admin.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
        ]);
    }

    public function crewBidsAccess(): static
    {
        return $this->state(fn (array $attributes) => [
            'crew_bids_access' => true,
        ]);
    }

    public function boughtCoffee(): static
    {
        return $this->state(fn (array $attributes) => [
            'has_bought_coffee' => true,
        ]);
    }

    public function withCrewPaySettings(string $longevityDate, bool $checkAirman = false): static
    {
        return $this->state(fn (array $attributes): array => [
            'crew_pay_settings' => ['longevity_date' => $longevityDate, 'check_airman' => $checkAirman],
        ]);
    }
}
