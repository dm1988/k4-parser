<?php

namespace Database\Factories;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogbookEntry>
 */
class LogbookEntryFactory extends Factory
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
            'kind' => LogbookEntryKind::Flight,
            'flight_date' => '2026-12-03',
            'version' => 1,
        ];
    }

    /**
     * A confirmed entry whose current revision carries the given facts.
     *
     * @param  array<string, mixed>  $facts
     */
    public function confirmed(array $facts = []): static
    {
        return $this->afterCreating(function (LogbookEntry $entry) use ($facts): void {
            $revision = LogbookEntryRevision::factory()->for($entry, 'entry')->create([
                'kind' => $entry->kind,
                'flight_date' => $entry->flight_date,
                ...$facts,
            ]);
            $entry->forceFill(['current_revision_id' => $revision->id, 'kind' => $revision->kind, 'flight_date' => $revision->flight_date])->save();
        });
    }
}
