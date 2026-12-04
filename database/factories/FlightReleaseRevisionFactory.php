<?php

namespace Database\Factories;

use App\Enums\ReleaseLinkStatus;
use App\Enums\ReleaseStatus;
use App\Models\FlightReleaseRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlightReleaseRevision>
 */
class FlightReleaseRevisionFactory extends Factory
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
            'fingerprint' => fake()->unique()->sha256(),
            'carrier' => 'K4',
            'flight_number' => '255',
            'flight_designator' => 'K4 255',
            'origin' => 'PANC',
            'destination' => 'CYHM',
            'flight_date' => '2026-12-03',
            'estimated_departure_at' => '2026-12-03 15:10:00',
            'estimated_arrival_at' => '2026-12-03 21:40:00',
            'tail_number' => 'N773CK',
            'trip_number' => '1234',
            'recall_number' => '00001',
            'release_status' => ReleaseStatus::NotMarkedPreliminary,
            'link_status' => ReleaseLinkStatus::Unmatched,
            'payload' => ['flight_plan_data' => ['identity' => ['flightNumber' => 'CKS255']]],
        ];
    }

    public function linkedTo(PilotFlightLeg $leg, bool $selected = true): static
    {
        return $this->state(fn (): array => [
            'user_id' => $leg->user_id,
            'pilot_flight_leg_id' => $leg->id,
            'selected_for_leg_id' => $selected ? $leg->id : null,
            'link_status' => ReleaseLinkStatus::Linked,
        ]);
    }
}
