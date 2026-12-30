<?php

namespace Tests\Feature;

use App\Enums\ImportCompleteness;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleSourceKind;
use App\Livewire\PilotSchedule;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonthAtAGlanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
        $this->travelTo('2026-12-03 22:00:00');
    }

    public function test_shows_only_the_signed_in_pilots_totals(): void
    {
        $user = User::factory()->create();
        PilotFlightLeg::factory()->for($user)->create();
        PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-12-05', 'scheduled_departure_at' => '2026-12-05 10:00:00', 'scheduled_arrival_at' => '2026-12-05 12:15:00']);
        PilotFlightLeg::factory()->count(3)->create();
        ScheduleImport::factory()->create(['completeness' => ImportCompleteness::Complete, 'coverage_ends_on' => '2026-12-31']);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSeeInOrder(['Month at a glance', 'December 2026', 'Scheduled flight time', '8:45', '2 operating flights', '6:30', 'completed', '2:15', 'remaining', 'Unassigned days', 'No data'])
            ->assertSeeHtml('value="390" max="525"')
            ->assertSee('No complete roster covers 31 of 31 days, so these totals may be incomplete.');
    }

    public function test_a_layover_carried_in_assigns_its_days_without_joining_the_roster(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->create([
            'kind' => ScheduleActivityKind::Layover, 'station' => 'HKG', 'service_date' => '2026-11-29',
            'starts_at' => '2026-11-29 20:00:00', 'ends_at' => '2026-12-02 06:00:00',
        ]);
        ScheduleImport::factory()->for($user)->create(['completeness' => ImportCompleteness::Complete, 'coverage_starts_on' => '2026-11-29', 'coverage_ends_on' => '2026-12-31']);

        $page = Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12']);

        $page->assertSeeInOrder(['Unassigned days', '29', 'Layovers', '0'])
            ->assertSee('December 2026 · 0 assignments')
            ->assertDontSee('may be incomplete');
        $this->assertSame('29', $page->viewData('summary')->metrics[2]['value']);
    }

    public function test_partial_rosters_and_complete_bids_do_not_confirm_a_day_off(): void
    {
        $user = User::factory()->create();
        PilotFlightLeg::factory()->for($user)->create();
        ScheduleImport::factory()->for($user)->create(['coverage_ends_on' => '2026-12-31']);
        ScheduleImport::factory()->for($user)->create(['source_kind' => ScheduleSourceKind::VerifiedAward, 'completeness' => ImportCompleteness::Complete, 'coverage_ends_on' => '2026-12-31']);

        $summary = Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])->viewData('summary');

        $this->assertSame(['label' => 'Unassigned days', 'value' => 'No data', 'notes' => ['No data for 31 days']], $summary->metrics[2]);
    }

    public function test_a_month_without_scheduled_entries_shows_an_empty_state(): void
    {
        $user = User::factory()->create();
        PilotFlightLeg::factory()->for($user)->create();

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2027-02'])
            ->assertSee('No scheduled assignments in February 2027.')
            ->assertDontSee('Scheduled flight time');
    }
}
