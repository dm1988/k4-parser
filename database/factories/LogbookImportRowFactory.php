<?php

namespace Database\Factories;

use App\Enums\LogbookImportOutcome;
use App\Models\LogbookImport;
use App\Models\LogbookImportRow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogbookImportRow>
 */
class LogbookImportRowFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'logbook_import_id' => LogbookImport::factory(),
            'record_number' => fake()->unique()->numberBetween(1, 100000),
            'fingerprint' => fake()->sha256(),
            'outcome' => LogbookImportOutcome::New,
            'reasons' => [],
            'normalized' => [],
        ];
    }
}
