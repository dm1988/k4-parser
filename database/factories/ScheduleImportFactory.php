<?php

namespace Database\Factories;

use App\Enums\ImportCompleteness;
use App\Enums\ScheduleSourceKind;
use App\Models\ScheduleImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleImport>
 */
class ScheduleImportFactory extends Factory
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
            'source_kind' => ScheduleSourceKind::Roster,
            'source_key' => fake()->unique()->sha256(),
            'label' => 'Roster upload',
            'parser_version' => 'roster-v1',
            'completeness' => ImportCompleteness::Partial,
            'coverage_starts_on' => '2026-12-01',
            'coverage_ends_on' => '2026-12-03',
            'failed_source_count' => 0,
            'summary' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'pending' => 0, 'cancelled' => 0],
            'received_at' => now(),
        ];
    }
}
