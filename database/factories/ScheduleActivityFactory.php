<?php

namespace Database\Factories;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Models\ScheduleActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleActivity>
 */
class ScheduleActivityFactory extends Factory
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
            'kind' => ScheduleActivityKind::Duty,
            'station' => 'ANC',
            'starts_at' => '2026-12-03 14:00:00',
            'ends_at' => '2026-12-03 22:00:00',
            'service_date' => '2026-12-03',
            'all_day' => false,
            'disposition' => ScheduleDisposition::Scheduled,
            'authority' => ScheduleSourceKind::Roster,
            'calendar_uid' => fake()->unique()->sha256(),
            'details' => [],
        ];
    }

    public function allDayReserve(string $date = '2026-12-05'): static
    {
        return $this->state(fn (): array => [
            'kind' => ScheduleActivityKind::Reserve,
            'starts_at' => null,
            'ends_at' => null,
            'service_date' => $date,
            'all_day' => true,
        ]);
    }
}
