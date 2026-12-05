<?php

namespace Database\Factories;

use App\Enums\CompensationContext;
use App\Enums\PayAuditSelectionMode;
use App\Models\PayAuditRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayAuditRun>
 */
class PayAuditRunFactory extends Factory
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
            'context' => CompensationContext::Kalitta,
            'selection_mode' => PayAuditSelectionMode::ExactDates,
            'period_label' => null,
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-04-30',
            'actuals_cutoff' => '2026-04-30',
            'fingerprint' => fake()->unique()->sha256(),
            'schema_version' => 1,
            'payload' => [],
            'generated_at' => now(),
        ];
    }
}
