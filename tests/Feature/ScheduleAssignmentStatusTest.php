<?php

namespace Tests\Feature;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Livewire\LogbookEntryEditor;
use App\Livewire\PilotSchedule;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\PilotSchedule\FlightsNeedingLogbookEntries;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScheduleAssignmentStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    }

    public function test_each_flight_shows_its_assignment_and_logbook_status_with_one_matching_action(): void
    {
        $user = User::factory()->create();
        $legs = $this->legs($user);

        $schedule = Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-12');

        $this->assertInOrder($schedule->html(), [
            'View logbook entry', 'Flown · Confirmed entry',
            'Continue entry', 'Scheduled · Draft entry',
            'Log flight', 'Scheduled · Not logged',
            'Log positioning', 'Scheduled · Not logged',
            'Record as flown…', 'Cancelled',
            'Record as flown…', 'Proposed bid assignment',
            'Scheduled · Upcoming',
        ], after: 'aria-label="Month"');
        $schedule->assertDontSee('Scheduled · Confirmed entry')
            ->assertSeeHtml('href="'.e(route('logbook.entries.create', ['leg' => $legs['cancelled']->public_id])).'"')
            ->assertSeeHtml('href="'.e(route('logbook.entries.create', ['leg' => $legs['proposed']->public_id])).'"')
            ->assertDontSeeHtml(route('logbook.entries.create', ['leg' => $legs['upcoming']->public_id]))
            ->assertDontSeeHtml(route('logbook.entries.create', ['leg' => $legs['groundTransfer']->public_id]));
    }

    public function test_flights_needing_entries_count_only_ended_scheduled_flights_without_a_confirmed_entry(): void
    {
        $user = User::factory()->create();
        $legs = $this->legs($user);
        PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-11-30', 'scheduled_departure_at' => '2026-11-30 15:00:00', 'scheduled_arrival_at' => '2026-11-30 21:00:00']);
        PilotFlightLeg::factory()->create(['service_date' => '2026-12-05', 'scheduled_departure_at' => '2026-12-05 15:00:00']);
        $inFlight = PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-12-10', 'scheduled_departure_at' => '2026-12-10 10:00:00', 'scheduled_arrival_at' => '2026-12-10 16:00:00']);

        $needing = app(FlightsNeedingLogbookEntries::class)->for($user, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), now()->toImmutable());

        $this->assertSame([$legs['draft']->public_id, $legs['notLogged']->public_id, $legs['deadhead']->public_id], $needing->pluck('public_id')->all());
        $this->assertNotContains($inFlight->public_id, $needing->pluck('public_id'));
        Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-12')
            ->assertSee('Flights needing logbook entries · 3');
    }

    public function test_a_cancelled_flight_is_logged_only_after_the_pilot_confirms_flying_it(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->cancelled()->create();
        $editor = Livewire::actingAs($user)->withQueryParams(['leg' => $leg->public_id])->test(LogbookEntryEditor::class)
            ->assertSee('Your schedule shows this flight as cancelled.')
            ->set('form.out', '15:20')->set('form.in', '21:50');

        $editor->call('confirm')->assertHasErrors('flownDespiteSchedule')
            ->assertSee('Confirm that you flew this flight. Your schedule shows it as cancelled.');
        $this->assertSame(0, $user->logbookEntries()->count());

        $editor->set('flownDespiteSchedule', true)->call('confirm')->assertHasNoErrors();

        $entry = $user->logbookEntries()->sole();
        $this->assertTrue($entry->leg->is($leg));
        $this->assertSame(['schedule_status_when_logged' => 'cancelled', 'flown_confirmed_by_pilot' => true], $entry->currentRevision->source_evidence);
        $this->assertSame(ScheduleDisposition::Cancelled, $leg->fresh()->disposition);
        Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-12')
            ->assertSee('Cancelled · Confirmed entry')
            ->assertSee('Your logbook records this flight, but your schedule shows it as cancelled.')
            ->assertSee('View logbook entry');
    }

    public function test_a_deadhead_opens_as_positioning_without_operating_fields(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->deadhead()->create();

        Livewire::actingAs($user)->withQueryParams(['leg' => $leg->public_id])->test(LogbookEntryEditor::class)
            ->assertSet('form.kind', 'positioning')
            ->assertSee('Positioning (deadhead) is reported as non-flying time')
            ->assertDontSeeHtml('data-role-and-counts')
            ->assertDontSeeHtml('id="entry-pic"')
            ->assertDontSee('Your schedule shows this flight as')
            ->set('form.kind', 'flight')
            ->assertSeeHtml('data-role-and-counts')
            ->assertSeeHtml('id="entry-pic"');
    }

    public function test_past_reserve_and_day_off_offer_their_pay_audit_statement_and_future_days_do_not(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-05')->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-06')->create(['kind' => ScheduleActivityKind::Off]);
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-20')->create();
        $auditDay = fn (string $date): string => e(route('audits.pay', ['mode' => 'exact_dates', 'from' => $date, 'to' => $date]));

        Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-12')
            ->assertSee('Record reserve performed')
            ->assertSee('Confirm day off')
            ->assertSeeHtml('href="'.$auditDay('2026-12-05').'"')
            ->assertSeeHtml('href="'.$auditDay('2026-12-06').'"')
            ->assertDontSeeHtml($auditDay('2026-12-20'));

        config(['features.pay_audit.for_all_users' => false]);
        Livewire::actingAs($user)->test(PilotSchedule::class)->set('month', '2026-12')
            ->assertDontSee('Record reserve performed');
    }

    /**
     * Asserts that each text appears after the previous one, starting from a marker.
     *
     * @param  list<string>  $texts
     */
    private function assertInOrder(string $html, array $texts, string $after): void
    {
        $position = strpos($html, $after);
        $this->assertNotFalse($position, 'Missing marker '.$after);

        foreach ($texts as $text) {
            $found = strpos($html, e($text), $position);
            $this->assertNotFalse($found, 'Missing "'.$text.'" in order.');
            $position = $found + strlen(e($text));
        }
    }

    /**
     * One leg for each assignment and logbook state, on consecutive days in December.
     *
     * @return array<string, PilotFlightLeg>
     */
    private function legs(User $user): array
    {
        $on = static fn (int $day, array $attributes = []): array => [
            'service_date' => sprintf('2026-12-%02d', $day),
            'scheduled_departure_at' => sprintf('2026-12-%02d 15:00:00', $day),
            'scheduled_arrival_at' => sprintf('2026-12-%02d 21:00:00', $day),
            ...$attributes,
        ];
        $legs = [
            'confirmed' => PilotFlightLeg::factory()->for($user)->create($on(1)),
            'draft' => PilotFlightLeg::factory()->for($user)->create($on(2)),
            'notLogged' => PilotFlightLeg::factory()->for($user)->create($on(3)),
            'deadhead' => PilotFlightLeg::factory()->for($user)->deadhead()->create($on(4)),
            'cancelled' => PilotFlightLeg::factory()->for($user)->cancelled()->create($on(5)),
            'proposed' => PilotFlightLeg::factory()->for($user)->proposed()->create($on(6)),
            'groundTransfer' => PilotFlightLeg::factory()->for($user)->create($on(7, ['participation' => FlightParticipation::GroundTransfer, 'flight_designator' => null])),
            'upcoming' => PilotFlightLeg::factory()->for($user)->create($on(20)),
        ];
        LogbookEntry::factory()->for($user)->confirmed()->create(['pilot_flight_leg_id' => $legs['confirmed']->id]);
        LogbookEntry::factory()->for($user)->create(['pilot_flight_leg_id' => $legs['draft']->id]);

        return $legs;
    }
}
