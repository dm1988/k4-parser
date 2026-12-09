<?php

namespace Database\Factories;

use App\Enums\LogbookDuplicateDecision;
use App\Models\LogbookDuplicateReview;
use App\Models\LogbookEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogbookDuplicateReview>
 */
class LogbookDuplicateReviewFactory extends Factory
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
            'logbook_entry_id' => LogbookEntry::factory(),
            'other_entry_id' => LogbookEntry::factory(),
            'decision' => LogbookDuplicateDecision::Separate,
        ];
    }
}
