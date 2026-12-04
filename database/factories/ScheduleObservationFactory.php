<?php

namespace Database\Factories;

use App\Enums\ObservationDecision;
use App\Models\ScheduleImport;
use App\Models\ScheduleObservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleObservation>
 */
class ScheduleObservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'schedule_import_id' => ScheduleImport::factory(),
            'occurrence_key' => 'leg:'.fake()->unique()->numberBetween(1, 99999),
            'subject' => ScheduleObservation::SUBJECT_LEG,
            'payload' => [],
            'decision' => ObservationDecision::Created,
            'decided_at' => now(),
        ];
    }
}
