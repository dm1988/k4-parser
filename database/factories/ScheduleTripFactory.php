<?php

namespace Database\Factories;

use App\Models\ScheduleTrip;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleTrip>
 */
class ScheduleTripFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $pairing = (string) fake()->unique()->numberBetween(100, 999);

        return [
            'user_id' => User::factory(),
            'occurrence_ref' => 'roster:'.$pairing.':2026-12-03',
            'pairing_code' => $pairing,
            'source_period' => '2026-12',
            'starts_on' => '2026-12-03',
            'ends_on' => '2026-12-04',
        ];
    }
}
