<?php

namespace Database\Factories;

use App\Enums\LogbookImportStatus;
use App\Models\LogbookImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogbookImport>
 */
class LogbookImportFactory extends Factory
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
            'source_format' => LogbookImport::FORMAT_LOGTEN_TAB,
            'source_logbook' => 'LogTen Pro',
            'file_digest' => fake()->unique()->sha256(),
            'time_basis' => 'UTC',
            'parser_version' => 1,
            'status' => LogbookImportStatus::Preview,
            'record_count' => 0,
        ];
    }
}
