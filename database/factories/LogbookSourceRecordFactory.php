<?php

namespace Database\Factories;

use App\Models\LogbookEntry;
use App\Models\LogbookImport;
use App\Models\LogbookSourceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogbookSourceRecord>
 */
class LogbookSourceRecordFactory extends Factory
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
            'external_key' => fake()->unique()->uuid(),
            'logbook_entry_id' => LogbookEntry::factory(),
            'fingerprint' => fake()->sha256(),
        ];
    }
}
