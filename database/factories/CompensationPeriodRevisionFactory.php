<?php

namespace Database\Factories;

use App\Enums\CompensationContext;
use App\Models\CompensationPeriod;
use App\Models\CompensationPeriodRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompensationPeriodRevision>
 */
class CompensationPeriodRevisionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'compensation_period_id' => CompensationPeriod::factory(),
            'revision' => 1,
            'context' => CompensationContext::Kalitta,
            'label' => '2026-04',
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-04-30',
            'date_basis' => 'UTC',
            'published_at' => now(),
        ];
    }
}
