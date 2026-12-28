<?php

namespace Database\Factories;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PilotFlightLeg>
 */
class PilotFlightLegFactory extends Factory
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
            'carrier' => 'K4',
            'flight_number' => '255',
            'flight_suffix' => null,
            'flight_designator' => 'K4 255',
            'origin' => 'ANC',
            'destination' => 'YHM',
            'service_date' => '2026-12-03',
            'scheduled_departure_at' => '2026-12-03 15:00:00',
            'scheduled_arrival_at' => '2026-12-03 21:30:00',
            'participation' => FlightParticipation::Operating,
            'disposition' => ScheduleDisposition::Scheduled,
            'authority' => ScheduleSourceKind::Roster,
            'calendar_uid' => fake()->unique()->sha256(),
        ];
    }

    public function proposed(ScheduleSourceKind $authority = ScheduleSourceKind::BidLine): static
    {
        return $this->state(fn (): array => [
            'disposition' => ScheduleDisposition::Proposed,
            'authority' => $authority,
        ]);
    }

    public function deadhead(): static
    {
        return $this->state(fn (): array => ['participation' => FlightParticipation::Deadhead]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['disposition' => ScheduleDisposition::Cancelled]);
    }
}
