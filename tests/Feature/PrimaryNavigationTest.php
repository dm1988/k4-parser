<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrimaryNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sections_follow_plan_fly_review_and_open_their_default_destinations(): void
    {
        config(['features.pilot_schedule.for_all_users' => true, 'features.flight_release.for_all_users' => true]);
        $user = User::factory()->crewBidsAccess()->create();

        $this->actingAs($user)->get(route('schedule.index'))->assertOk()
            ->assertSeeInOrder(['data-nav-section="plan"', 'data-nav-section="fly"', 'data-nav-section="review"'], false)
            ->assertSee('href="'.route('schedule.index').'" data-nav-section="plan"', false)
            ->assertSee('data-section-destinations="plan"', false)
            ->assertSeeInOrder(['Bidding', 'Schedule'])
            ->assertSee('data-flight-search-link', false);
    }

    public function test_saved_delay_reports_highlight_review_and_an_active_brief_highlights_fly(): void
    {
        config(['features.flight_release.for_all_users' => true]);
        $this->actingAs(User::factory()->create());

        $this->get(route('flight-delays.index'))->assertOk()->assertSee('data-section-destinations="review"', false);
        $this->get(route('flight-release.index'))->assertOk()->assertSee('data-section-destinations="fly"', false);
    }

    public function test_schedule_falls_back_to_the_extractor_and_hides_unavailable_sections(): void
    {
        config(['features.pilot_schedule.enabled' => false, 'features.flight_release.for_all_users' => false, 'features.schedule_extractor.for_all_users' => true]);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('dashboard').'" data-nav-section="plan"', false)
            ->assertDontSee('data-nav-section="fly"', false)
            ->assertDontSee('data-nav-section="review"', false)
            ->assertDontSee('data-flight-search-link', false)
            ->assertDontSee(route('crew-bids.index'));
    }
}
