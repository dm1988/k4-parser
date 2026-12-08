<?php

namespace Database\Factories;

use App\Enums\ScheduleCorrectionAction;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleCorrection>
 */
class ScheduleCorrectionFactory extends Factory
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
            'pilot_flight_leg_id' => PilotFlightLeg::factory(),
            'action' => ScheduleCorrectionAction::Corrected,
            'changes' => ['tail_number' => ['from' => null, 'to' => 'N773CK']],
            'record_revision' => 2,
        ];
    }
}
