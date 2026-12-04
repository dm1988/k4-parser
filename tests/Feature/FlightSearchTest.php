<?php

namespace Tests\Feature;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Models\Airline;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Infrastructure\AirportCodeCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FlightSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
    }

    #[TestWith(['K4 255-2'])]
    #[TestWith(['k4255-2'])]
    #[TestWith(['CKS 255'])]
    #[TestWith(['255'])]
    public function test_flight_number_matches_carrier_aliases_suffixes_and_bare_numbers(string $flight): void
    {
        Airline::query()->create(['name' => 'Kalitta Air', 'iata_code' => 'K4', 'icao_code' => 'CKS', 'active' => true]);
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['flight_suffix' => '2', 'flight_designator' => 'K4 255-2']);
        $other = PilotFlightLeg::factory()->for($user)->create(['flight_suffix' => '3', 'flight_designator' => 'K4 255-3']);

        $response = $this->actingAs($user)->get(route('flights.search', ['flight' => $flight]))->assertOk()
            ->assertSee('data-search-result="'.$leg->public_id.'"', false);

        str_ends_with($flight, '-2')
            ? $response->assertDontSee($other->public_id)
            : $response->assertSee('data-search-result="'.$other->public_id.'"', false);
    }

    public function test_airport_filters_are_directional_and_accept_known_icao_aliases(): void
    {
        app(AirportCodeCache::class)->put(AirportResolution::found('PANC', new AirportData(icao: 'PANC', iata: 'ANC', name: 'Ted Stevens Anchorage', city: 'Anchorage', state: 'AK', country: 'US')));
        $user = User::factory()->create();
        $outbound = PilotFlightLeg::factory()->for($user)->create(['origin' => 'ANC', 'destination' => 'YHM']);
        $inbound = PilotFlightLeg::factory()->for($user)->create(['origin' => 'YHM', 'destination' => 'ANC', 'flight_number' => '256']);

        $this->actingAs($user)->get(route('flights.search', ['from' => 'panc', 'to' => 'YHM']))->assertOk()
            ->assertSee('data-search-result="'.$outbound->public_id.'"', false)
            ->assertDontSee($inbound->public_id);
        $this->get(route('flights.search', ['from' => 'CYHM']))->assertOk()->assertSee('No saved flights match');
    }

    public function test_tail_and_inclusive_date_range_filter_the_same_flight(): void
    {
        $user = User::factory()->create();
        $first = PilotFlightLeg::factory()->for($user)->create(['tail_number' => 'N773CK', 'service_date' => '2026-12-01', 'scheduled_departure_at' => '2026-12-01 10:00:00']);
        $last = PilotFlightLeg::factory()->for($user)->create(['tail_number' => 'N773CK', 'service_date' => '2026-12-31', 'scheduled_departure_at' => '2026-12-31 23:00:00']);
        $outside = PilotFlightLeg::factory()->for($user)->create(['tail_number' => 'N773CK', 'service_date' => '2027-01-01', 'scheduled_departure_at' => '2027-01-01 01:00:00']);
        $otherTail = PilotFlightLeg::factory()->for($user)->create(['tail_number' => 'N774CK', 'service_date' => '2026-12-15', 'scheduled_departure_at' => '2026-12-15 01:00:00']);

        $this->actingAs($user)->get(route('flights.search', ['tail' => 'n-773 ck', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31']))->assertOk()
            ->assertSeeInOrder([$last->public_id, $first->public_id])
            ->assertDontSee($outside->public_id)
            ->assertDontSee($otherTail->public_id);
    }

    public function test_cancelled_flights_are_not_search_results(): void
    {
        $user = User::factory()->create();
        $cancelled = PilotFlightLeg::factory()->for($user)->cancelled()->create();

        $this->actingAs($user)->get(route('flights.search', ['flight' => '255']))->assertOk()->assertDontSee($cancelled->public_id);
    }

    public function test_invalid_criteria_return_to_the_search_page_with_messages(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('flights.search', ['flight' => 'not a flight', 'from' => 'A1', 'date_from' => '2026-12-05', 'date_to' => '2026-12-01']))
            ->assertRedirect(route('flights.search'))
            ->assertSessionHasErrors([
                'flight' => 'Enter a flight number such as K4 255, K4255-2, or 255.',
                'from' => 'Enter a three-letter IATA or four-letter ICAO airport code.',
                'date_to' => 'The end date must be on or after the start date.',
            ]);
    }

    public function test_empty_search_shows_guidance_without_results(): void
    {
        PilotFlightLeg::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('flights.search'))->assertOk()
            ->assertSee('Enter a flight number, airport, tail number, or date')
            ->assertDontSee('data-search-result=', false);
    }
}
