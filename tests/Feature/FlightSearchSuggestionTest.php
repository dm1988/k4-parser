<?php

namespace Tests\Feature;

use App\Models\PilotFlightLeg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlightSearchSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
    }

    public function test_suggestions_list_the_newest_five_owned_matches_and_link_to_all_of_them(): void
    {
        $user = User::factory()->create();
        $legs = collect(range(1, 6))->map(fn (int $day) => PilotFlightLeg::factory()->for($user)->create([
            'origin' => 'ANC',
            'flight_number' => (string) (250 + $day),
            'flight_designator' => 'K4 '.(250 + $day),
            'service_date' => "2026-12-0{$day}",
            'scheduled_departure_at' => "2026-12-0{$day} 10:00:00",
        ]));
        $theirs = PilotFlightLeg::factory()->create(['origin' => 'ANC']);

        $response = $this->actingAs($user)->getJson(route('flights.search.suggestions', ['q' => 'anc']))->assertOk()
            ->assertJsonPath('total', 6)
            ->assertJsonPath('href', route('flights.search', ['q' => 'anc']))
            ->assertJsonCount(5, 'results')
            ->assertJsonPath('results.0.id', $legs[5]->public_id)
            ->assertJsonPath('results.0.designator', 'K4 256')
            ->assertJsonPath('results.0.matchedOn', 'departure')
            ->assertJsonPath('results.0.href', $legs[5]->scheduleUrl());

        $this->assertNotContains($theirs->public_id, $response->json('results.*.id'));
        $this->assertNotContains($legs[0]->public_id, $response->json('results.*.id'));
    }

    public function test_a_blank_term_has_no_suggestions_and_an_unrecognized_term_is_rejected(): void
    {
        PilotFlightLeg::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->getJson(route('flights.search.suggestions', ['q' => ' ']))->assertOk()
            ->assertExactJson(['total' => 0, 'results' => [], 'href' => route('flights.search')]);
        $this->getJson(route('flights.search.suggestions', ['q' => 'hello world']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q' => 'Search for a flight number, airport, tail number, or date such as 2026-12-03.']);
    }
}
