<?php

namespace Database\Factories;

use App\Models\CompensationPeriod;
use App\Models\PayCalendar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompensationPeriod>
 */
class CompensationPeriodFactory extends Factory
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
            'label' => '2026-04',
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-04-30',
            'date_basis' => 'UTC',
        ];
    }

    /**
     * A period whose current bounds are published as revision 1.
     */
    public function published(): static
    {
        return $this->afterCreating(function (CompensationPeriod $period): void {
            $period->revisions()->create([
                'revision' => 1,
                'context' => $period->calendar->context,
                'label' => $period->label,
                'starts_on' => $period->starts_on,
                'ends_on' => $period->ends_on,
                'date_basis' => $period->date_basis,
                'published_at' => now(),
            ]);
        });
    }
}
