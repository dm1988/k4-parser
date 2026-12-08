<?php

namespace Tests\Feature;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Models\Airline;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntry;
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

    public function test_a_leg_with_its_release_and_logbook_entry_is_one_result_showing_each_matching_source(): void
    {
        config(['features.flight_release.for_all_users' => true]);
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['tail_number' => 'N700CK']);
        $release = FlightReleaseRevision::factory()->linkedTo($leg)->create(['tail_number' => 'N773CK']);
        $entry = LogbookEntry::factory()->for($user)->confirmed(['tail_number' => 'N773CK'])->create(['pilot_flight_leg_id' => $leg->id]);

        $response = $this->actingAs($user)->get(route('flights.search', ['tail' => 'N773CK']))->assertOk()
            ->assertSee('1 saved flight matches')
            ->assertSee('data-search-result="'.$leg->public_id.'"', false)
            ->assertSee('data-search-match="dispatch"', false)
            ->assertSee('data-search-match="logbook"', false)
            ->assertDontSee('data-search-match="schedule"', false)
            ->assertSee(route('flight-release.saved.index', ['release' => $release->public_id]), false)
            ->assertSee(route('logbook.entries.show', $entry->public_id), false);

        $this->assertSame(1, substr_count($response->getContent(), 'data-search-result='));
    }

    public function test_unlinked_records_are_separate_results_and_the_source_filter_narrows_them(): void
    {
        config(['features.flight_release.for_all_users' => true]);
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();
        $release = FlightReleaseRevision::factory()->for($user)->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed()->create();

        $this->actingAs($user)->get(route('flights.search', ['flight' => '255']))->assertOk()
            ->assertSee('3 saved flights match')
            ->assertSee('data-search-result="'.$leg->public_id.'"', false)
            ->assertSee('data-search-result="'.$release->public_id.'"', false)
            ->assertSee('data-search-result="'.$entry->public_id.'"', false);

        $this->get(route('flights.search', ['flight' => '255', 'source' => 'logbook']))->assertOk()
            ->assertSee('1 saved flight matches')
            ->assertSee('data-search-result="'.$entry->public_id.'"', false)
            ->assertDontSee('data-search-result="'.$release->public_id.'"', false);
    }

    public function test_combined_filters_must_match_the_same_source_record(): void
    {
        config(['features.flight_release.for_all_users' => true]);
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['tail_number' => null]);
        FlightReleaseRevision::factory()->linkedTo($leg)->create(['tail_number' => 'N773CK', 'destination' => 'KORD']);
        LogbookEntry::factory()->for($user)->confirmed(['tail_number' => 'N774CK', 'destination' => 'YHM'])->create(['pilot_flight_leg_id' => $leg->id]);

        $this->actingAs($user)->get(route('flights.search', ['tail' => 'N773CK', 'to' => 'YHM']))->assertOk()
            ->assertSee('No saved flights match');
        $this->get(route('flights.search', ['tail' => 'N774CK', 'to' => 'YHM']))->assertOk()
            ->assertSee('data-search-result="'.$leg->public_id.'"', false);
    }

    public function test_drafts_other_pilots_and_disabled_sources_are_not_searchable(): void
    {
        $user = User::factory()->create();
        $draft = LogbookEntry::factory()->for($user)->create(['draft' => ['flight' => 'K4 255']]);
        $confirmed = LogbookEntry::factory()->for($user)->confirmed()->create();
        $theirs = LogbookEntry::factory()->confirmed()->create();
        $theirRelease = FlightReleaseRevision::factory()->create();

        $this->actingAs($user)->get(route('flights.search', ['flight' => '255']))->assertOk()
            ->assertSee('data-search-result="'.$confirmed->public_id.'"', false)
            ->assertDontSee($draft->public_id)
            ->assertDontSee($theirs->public_id)
            ->assertDontSee($theirRelease->public_id);

        config(['features.pilot_logbook.enabled' => false]);
        $this->get(route('flights.search', ['flight' => '255']))->assertOk()
            ->assertDontSee($confirmed->public_id)
            ->assertDontSee(route('logbook.index'), false);
    }

    public function test_quick_search_matches_an_airport_at_either_end_and_labels_which_end_matched(): void
    {
        $user = User::factory()->create();
        $outbound = PilotFlightLeg::factory()->for($user)->create(['origin' => 'ANC', 'destination' => 'YHM', 'service_date' => '2026-12-03', 'scheduled_departure_at' => '2026-12-03 10:00:00']);
        $inbound = PilotFlightLeg::factory()->for($user)->create(['origin' => 'YHM', 'destination' => 'ANC', 'flight_number' => '256', 'service_date' => '2026-12-04', 'scheduled_departure_at' => '2026-12-04 10:00:00']);
        $elsewhere = PilotFlightLeg::factory()->for($user)->create(['origin' => 'LAX', 'destination' => 'ORD', 'flight_number' => '257']);

        $this->actingAs($user)->get(route('flights.search', ['q' => 'anc']))->assertOk()
            ->assertSee('2 saved flights match')
            ->assertSeeInOrder([$inbound->public_id, 'Matched on destination', $outbound->public_id, 'Matched on departure'])
            ->assertDontSee($elsewhere->public_id);
    }

    #[TestWith(['K4 255-2', 'flight number'])]
    #[TestWith(['n-773ck', 'tail'])]
    public function test_quick_search_matches_a_flight_number_or_a_tail_number(string $term, string $matchedOn): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['flight_suffix' => '2', 'tail_number' => 'N773CK']);
        $other = PilotFlightLeg::factory()->for($user)->create(['flight_number' => '300', 'tail_number' => 'N774CK']);

        $this->actingAs($user)->get(route('flights.search', ['q' => $term]))->assertOk()
            ->assertSee('data-search-result="'.$leg->public_id.'"', false)
            ->assertSee('Matched on '.$matchedOn)
            ->assertDontSee($other->public_id);
    }

    public function test_quick_search_accepts_a_date_range_on_its_own(): void
    {
        $user = User::factory()->create();
        $first = PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-12-01', 'scheduled_departure_at' => '2026-12-01 10:00:00']);
        $last = PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-12-02', 'scheduled_departure_at' => '2026-12-02 23:00:00']);
        $after = PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-12-03', 'scheduled_departure_at' => '2026-12-03 01:00:00']);

        $this->actingAs($user)->get(route('flights.search', ['q' => '2026-12-01 to 2026-12-02']))->assertOk()
            ->assertSeeInOrder([$last->public_id, $first->public_id])
            ->assertDontSee($after->public_id);
    }

    public function test_an_unrecognized_quick_search_returns_with_a_message(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('flights.search', ['q' => 'hello world']))
            ->assertRedirect(route('flights.search'))
            ->assertSessionHasErrors(['q' => 'Search for a flight number, airport, tail number, or date such as 2026-12-03.']);

        $this->get(route('flights.search'))->assertOk()->assertSee('name="q" value="hello world"', false);
        // Sessions use JSON serialization, so the error bag is seeded in its stored array shape.
        $this->withSession(['errors' => ['default' => ['format' => ':message', 'messages' => ['q' => ['Search for a flight number, airport, tail number, or date such as 2026-12-03.']]]]])
            ->get(route('flights.search'))->assertOk()
            ->assertSee('Search for a flight number, airport, tail number, or date such as 2026-12-03.')
            ->assertSee('data-advanced-search="open"', false);
    }

    public function test_advanced_filters_refine_a_quick_search_and_each_chip_removes_only_its_filter(): void
    {
        $user = User::factory()->create();
        $assigned = PilotFlightLeg::factory()->for($user)->create(['origin' => 'ANC', 'tail_number' => 'N773CK']);
        $other = PilotFlightLeg::factory()->for($user)->create(['origin' => 'ANC', 'tail_number' => 'N774CK', 'flight_number' => '256']);

        $this->actingAs($user)->get(route('flights.search', ['q' => 'ANC']))->assertOk()
            ->assertSee('data-advanced-search="closed"', false)
            ->assertSee('data-search-result="'.$other->public_id.'"', false);

        $this->get(route('flights.search', ['q' => 'ANC', 'tail' => 'N773CK']))->assertOk()
            ->assertSee('data-advanced-search="open"', false)
            ->assertSee('<input type="hidden" name="q" value="ANC">', false)
            ->assertSee('data-search-result="'.$assigned->public_id.'"', false)
            ->assertDontSee($other->public_id)
            ->assertSee('href="'.e(route('flights.search', ['q' => 'ANC'])).'" data-remove-filter="Tail"', false)
            ->assertSee('href="'.e(route('flights.search', ['tail' => 'N773CK'])).'" data-remove-filter="Search"', false);
    }
}
