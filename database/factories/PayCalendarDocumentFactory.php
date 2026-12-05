<?php

namespace Database\Factories;

use App\Models\PayCalendar;
use App\Models\PayCalendarDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayCalendarDocument>
 */
class PayCalendarDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pay_calendar_id' => PayCalendar::factory(),
            'disk' => 'local',
            'path' => 'pay-calendars/'.fake()->unique()->sha256().'.pdf',
            'original_name' => '2026 Payroll Calendar.pdf',
            'sha256' => fake()->unique()->sha256(),
            'size_bytes' => 2048,
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(['published_at' => now()]);
    }
}
