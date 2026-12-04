<?php

namespace Database\Factories;

use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogbookEntryRevision>
 */
class LogbookEntryRevisionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'logbook_entry_id' => LogbookEntry::factory(),
            'number' => 1,
            'source' => LogbookEntrySource::Manual,
            'confirmed_at' => now(),
            'kind' => LogbookEntryKind::Flight,
            'flight_date' => '2026-12-03',
            'carrier' => 'K4',
            'flight_number' => '255',
            'flight_designator' => 'K4 255',
            'origin' => 'ANC',
            'destination' => 'YHM',
            'tail_number' => 'N773CK',
            'time_basis' => 'UTC',
            'out_at' => '2026-12-03 15:12:00',
            'in_at' => '2026-12-03 21:48:00',
            'total_seconds' => 23760,
        ];
    }
}
