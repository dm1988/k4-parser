<?php

namespace Database\Factories;

use App\Enums\CrewBidActivity;
use App\Models\CrewBidUsage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrewBidUsage>
 */
class CrewBidUsageFactory extends Factory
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
            'used_on' => now('UTC')->toDateString(),
            'activity' => CrewBidActivity::Opened,
            'uses' => 1,
        ];
    }
}
