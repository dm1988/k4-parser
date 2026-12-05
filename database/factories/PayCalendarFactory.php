<?php

namespace Database\Factories;

use App\Enums\CompensationContext;
use App\Models\PayCalendar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayCalendar>
 */
class PayCalendarFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'context' => CompensationContext::Kalitta,
            'year' => 2026,
            'notes' => null,
        ];
    }
}
