<?php

namespace Tests\Feature;

use App\Enums\FlightParticipation;
use App\Enums\ImportCompleteness;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Livewire\PilotSchedule;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\User;
use App\Services\PilotSchedule\PilotScheduleTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PilotScheduleRosterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
        $this->travelTo('2026-12-04 12:00:00');
    }

    public function test_calendar_marks_today_even_without_assignments_and_offers_a_return_from_other_months(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(PilotSchedule::class)
            ->assertSeeHtml('datetime="2026-12-04" aria-current="date"')
            ->assertDontSeeHtml('aria-label="Today (UTC)"')
            ->set('month', '2027-01')
            ->assertDontSeeHtml('aria-current="date"')
            ->assertSeeHtml('href="'.route('schedule.index').'" aria-label="Today (UTC)"');
    }

    public function test_cancelled_assignments_have_a_filter_and_their_day_carries_only_the_cancelled_type(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-12-05 07:00:00');
        $this->flight($user, '2026-12-06 07:00:00', ['disposition' => ScheduleDisposition::Cancelled]);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertViewHas('counts', ['all' => 2, 'scheduled' => 1, 'proposed' => 0, 'inactive' => 1])
            ->assertViewHas('calendar', ['2026-12-05' => ['scheduled'], '2026-12-06' => ['inactive']])
            ->assertViewHas('filters', fn (array $filters): bool => $filters['inactive'] === 'Cancelled')
            ->assertSeeHtml('x-bind:href="matching(types).length ? \'#day-2026-12-06\' : null"')
            ->assertSeeHtml('aria-label="Dec 6, 1 assignment"');
    }

    public function test_a_verified_award_shows_that_no_roster_has_confirmed_it(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-12-05 07:00:00', ['disposition' => ScheduleDisposition::Proposed, 'authority' => ScheduleSourceKind::VerifiedAward]);
        $this->flight($user, '2026-12-06 07:00:00');

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSee('Proposed bid assignment')
            ->assertSee('Source: Verified award, not yet confirmed by a roster')
            ->assertSee('Source: Roster, confirmed');
    }

    public function test_a_rest_without_a_later_end_does_not_claim_to_end_when_it_starts(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->create(['kind' => ScheduleActivityKind::OneInSeven, 'starts_at' => '2026-12-05 22:00:00', 'ends_at' => '2026-12-05 22:00:00', 'service_date' => '2026-12-05']);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertSee('22:00Z · no end time')->assertDontSee('22:00Z–22:00Z');
    }

    public function test_a_collapsed_row_keeps_the_overnight_date_and_marks_deadheads_and_corrections(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-12-05 22:40:00', [
            'scheduled_arrival_at' => '2026-12-06 00:25:00', 'participation' => FlightParticipation::Deadhead,
            'corrected_fields' => ['tail_number' => 'N700CK'],
        ]);
        $this->flight($user, '2026-12-07 10:15:00', ['scheduled_arrival_at' => '2026-12-07 23:30:00']);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertViewHas('timeline', function (PilotScheduleTimeline $timeline): bool {
                $rows = array_merge(...array_column($timeline->days, 'entries'));

                return array_column($rows, 'time') === ['22:40Z–Dec 6 00:25Z', '10:15Z–23:30Z']
                    && array_column($rows, 'markers') === [['Deadhead', 'Corrected'], []];
            });
    }

    public function test_next_scheduled_skips_past_proposed_cancelled_rest_and_other_pilots(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-12-04 11:00:00', ['flight_designator' => 'K4 1']);
        $this->flight($user, '2026-12-04 13:00:00', ['flight_designator' => 'K4 2', 'disposition' => ScheduleDisposition::Proposed]);
        $this->flight($user, '2026-12-04 14:00:00', ['flight_designator' => 'K4 3', 'disposition' => ScheduleDisposition::Cancelled]);
        ScheduleActivity::factory()->for($user)->create(['kind' => ScheduleActivityKind::OneInSeven, 'starts_at' => '2026-12-04 15:00:00', 'ends_at' => '2026-12-05 15:00:00', 'service_date' => '2026-12-04']);
        $this->flight(User::factory()->create(), '2026-12-04 16:00:00', ['flight_designator' => 'K4 4']);
        $this->flight($user, '2027-01-02 16:50:00', ['flight_designator' => 'K4 5', 'origin' => 'ICN', 'destination' => 'HKG']);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertViewHas('nextAssignment', fn (?object $next): bool => $next?->title === 'K4 5 · ICN–HKG' && $next->when === 'Sat, Jan 2 · 16:50Z');
    }

    public function test_next_scheduled_shows_the_first_flight_of_a_duty_with_its_report_time(): void
    {
        $user = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($user)->create(['kind' => ScheduleActivityKind::FlightDuty, 'starts_at' => '2026-12-05 05:00:00', 'ends_at' => '2026-12-05 15:00:00', 'service_date' => '2026-12-05']);
        $this->flight($user, '2026-12-05 07:00:00', ['flight_designator' => 'K4 5', 'origin' => 'ICN', 'destination' => 'HKG', 'schedule_activity_id' => $duty->id]);
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-06')->create();

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12'])
            ->assertViewHas('nextAssignment', fn (?object $next): bool => $next?->title === 'K4 5 · ICN–HKG' && $next->note === 'Report Dec 5 05:00Z');
    }

    public function test_next_scheduled_shows_both_utc_dates_for_an_overnight_deadhead_and_links_to_its_roster(): void
    {
        $user = User::factory()->create();
        $leg = $this->flight($user, '2026-12-31 23:00:00', [
            'flight_designator' => 'CKS 693', 'origin' => 'HKG', 'destination' => 'ANC',
            'participation' => FlightParticipation::Deadhead,
        ]);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-11'])
            ->assertSeeHtml('href="'.$leg->scheduleUrl().'"')
            ->assertSeeTextInOrder(['Next scheduled', 'View in roster', 'CKS 693', 'Deadhead', 'HKG', 'Thu, Dec 31', '2300z', '04h00m', 'ANC', 'Fri, Jan 1', '0300z']);
    }

    public function test_next_scheduled_does_not_show_an_invalid_arrival_as_a_planned_time(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-12-05 07:00:00', ['scheduled_arrival_at' => '2026-12-05 07:00:00']);

        Livewire::actingAs($user)->test(PilotSchedule::class)
            ->assertSeeTextInOrder(['Next scheduled', 'Sat, Dec 5', '0700z', 'YHM', 'Arrival', 'Not recorded']);
    }

    public function test_next_scheduled_keeps_an_all_day_reserve_date_without_inventing_a_flight_or_time(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-05')->create();

        Livewire::actingAs($user)->test(PilotSchedule::class)
            ->assertSeeInOrder(['Next scheduled', 'Reserve ANC', 'Sat, Dec 5 · All day (UTC)'])
            ->assertDontSee('Not recorded');
    }

    public function test_next_scheduled_includes_the_end_of_a_timed_activity(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->create([
            'service_date' => '2026-12-05', 'starts_at' => '2026-12-05 20:00:00', 'ends_at' => '2026-12-06 04:00:00',
            'details' => ['title' => 'Simulator briefing'], 'kind' => ScheduleActivityKind::Training,
        ]);

        Livewire::actingAs($user)->test(PilotSchedule::class)
            ->assertSeeInOrder(['Next scheduled', 'Simulator briefing', 'Sat, Dec 5 · 20:00Z – Dec 6 04:00Z', 'Training ANC']);
    }

    public function test_an_empty_month_keeps_the_next_assignment_and_marks_a_partial_import(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-12-05 07:00:00', ['flight_designator' => 'K4 5']);
        ScheduleImport::factory()->for($user)->create(['completeness' => ImportCompleteness::Complete]);
        ScheduleImport::factory()->for($user)->create(['completeness' => ImportCompleteness::Partial]);

        Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2027-02'])
            ->assertSee('No saved assignments in February 2027.')
            ->assertSee('K4 5')
            ->assertSee('Partial import')->assertSee('Some assignments may be missing.')
            ->assertSee('Dec 4, 2026 12:00Z')
            ->assertSeeHtml('href="#schedule-imports-heading"');
    }

    public function test_incomplete_evidence_leads_with_inputs_that_exist_in_the_form(): void
    {
        config(['schedule.legality.part_117_election.other_cargo' => false, 'schedule.legality.part_117_election.government_contract_cargo' => true]);
        $user = User::factory()->create();
        $leg = $this->flight($user, '2026-12-05 07:00:00');

        $component = Livewire::actingAs($user)->test(PilotSchedule::class, ['month' => '2026-12']);
        $component->call('checkSchedule', 'leg:'.$leg->public_id)
            ->assertSeeHtmlInOrder(['Insufficient data.', 'Duty report and release', 'Operating authority', 'Applicable agreement', 'FAR §121.500'])
            ->assertViewHas('missingEvidence', fn (array $items): bool => in_array('cargo', array_column($items, 'field'), true));

        foreach (array_filter(array_column($component->viewData('missingEvidence'), 'field')) as $field) {
            $component->assertSeeHtml('id="fact-'.$field.'"');
        }

        $component->set('facts.authority', 'domestic')->set('facts.cargo', 'other_cargo')->set('facts.report', '2026-12-05T06:00')->set('facts.release', '2026-12-06T07:00')
            ->call('checkSchedule', 'leg:'.$leg->public_id)->assertHasNoErrors()
            ->assertViewHas('missingEvidence', fn (array $items): bool => array_intersect(['report', 'authority', 'cargo'], array_column($items, 'field')) === [])
            ->assertSee('Insufficient data');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function flight(User $user, string $departure, array $attributes = []): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->for($user)->create([
            'scheduled_departure_at' => $departure,
            'scheduled_arrival_at' => now()->parse($departure)->addHours(4),
            'service_date' => substr($departure, 0, 10),
            ...$attributes,
        ]);
    }
}
