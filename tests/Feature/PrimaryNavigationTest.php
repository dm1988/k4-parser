<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Tests\TestCase;

class PrimaryNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pilots_can_open_each_destination_directly_from_the_primary_navigation(): void
    {
        config(['features.pilot_schedule.for_all_users' => true, 'features.flight_release.for_all_users' => true, 'features.pilot_logbook.enabled' => true]);
        $user = User::factory()->crewBidsAccess()->create();

        $this->actingAs($user)->get(route('schedule.index'))->assertOk()
            ->assertSeeInOrder([
                'href="'.route('schedule.index').'" data-nav-destination="schedule" aria-current="page"',
                'href="'.route('flight-release.index').'" data-nav-destination="flight-brief"',
                'href="'.route('logbook.index').'" data-nav-destination="logbook"',
                'href="'.route('crew-bids.index').'" data-nav-destination="bids"',
                'href="'.route('reports.flight-time').'" data-nav-destination="reports"',
            ], false)
            ->assertSee('action="'.route('flights.search').'" role="search"', false)
            ->assertSee('flightSearchField({ url: '.Js::from(route('flights.search.suggestions')), false);
    }

    public function test_delay_history_and_saved_releases_highlight_their_respective_destinations(): void
    {
        config(['features.flight_release.for_all_users' => true, 'features.pilot_schedule.for_all_users' => true]);
        $this->actingAs(User::factory()->create());

        $this->get(route('flight-delays.index'))->assertOk()->assertSee('data-nav-destination="reports" aria-current="page"', false);
        $this->get(route('reports.flight-time'))->assertOk()->assertSee('data-nav-destination="reports" aria-current="page"', false);
        $this->get(route('flight-release.saved.index'))->assertOk()->assertSee('data-nav-destination="flight-brief" aria-current="page"', false);
        $this->get(route('flights.search', ['q' => 'ANC']))->assertOk()->assertSee('name="q" value="ANC"', false);
    }

    public function test_schedule_falls_back_to_the_extractor_and_hides_unavailable_destinations(): void
    {
        config(['features.pilot_schedule.enabled' => false, 'features.flight_release.for_all_users' => false, 'features.schedule_extractor.for_all_users' => true]);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('dashboard').'" data-nav-destination="schedule" aria-current="page"', false)
            ->assertDontSee('data-nav-destination="flight-brief"', false)
            ->assertDontSee('data-nav-destination="reports"', false)
            ->assertDontSee('data-nav-destination="logbook"', false)
            ->assertDontSee('data-flight-search', false)
            ->assertDontSee(route('crew-bids.index'));
    }

    public function test_reports_open_delay_history_without_the_flight_time_tab_when_the_logbook_is_off(): void
    {
        config(['features.flight_release.for_all_users' => true, 'features.pilot_schedule.for_all_users' => true, 'features.pilot_logbook.enabled' => false]);

        $this->actingAs(User::factory()->create())->get(route('flight-delays.index'))->assertOk()
            ->assertSee('href="'.route('flight-delays.index').'" data-nav-destination="reports" aria-current="page"', false)
            ->assertDontSee('data-report-tabs', false);
    }

    public function test_reports_show_flight_time_then_pay_audit_then_delay_history_when_all_are_available(): void
    {
        config([
            'features.flight_release.for_all_users' => true,
            'features.pilot_schedule.for_all_users' => true,
            'features.pay_audit.for_all_users' => true,
        ]);

        $this->actingAs(User::factory()->create())->get(route('flight-delays.index'))->assertOk()
            ->assertSeeInOrder([
                'href="'.route('reports.flight-time').'" wire:navigate data-report-tab="flight-time" aria-current="false"',
                'href="'.route('audits.pay').'" wire:navigate data-report-tab="pay-audit" aria-current="false"',
                'href="'.route('flight-delays.index').'" wire:navigate data-report-tab="delays" aria-current="page"',
            ], false);
    }
}
