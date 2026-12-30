<?php

namespace Tests\Feature;

use App\Enums\ScheduleActivityKind as Kind;
use App\Livewire\PilotSchedule;
use App\Livewire\ScheduleCompanySettings;
use App\Livewire\ScheduleImportReview;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\Infrastructure\EngineResultCache;
use App\Services\PilotSchedule\DutyHistory;
use App\Services\PilotSchedule\ScheduleCompliance;
use App\Services\Schedule\Extractor\TripDutyFlightContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ScheduleComplianceTest extends TestCase
{
    use RefreshDatabase;

    private const FACTS = ['authority' => 'standard', 'cargo' => 'other_cargo', 'agreement' => true, 'complete' => true, 'utc' => true, 'crew' => 2];

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.pilot_schedule.for_all_users' => true, 'schedule.legality.part_117_election.other_cargo' => false]);
    }

    public function test_dated_policy_is_admin_managed_and_limited_to_the_airline_and_effective_period(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'airline_iata_code' => 'K4']);
        $pilot = User::factory()->create(['airline_iata_code' => 'K4']);
        $settings = ['from' => '2026-12-03', 'until' => '2026-12-03', 'authority' => 'standard', 'cargo' => 'other_cargo', 'other_cargo' => 'no', 'agreement' => 'kalitta2021'];
        Livewire::actingAs($pilot)->test(ScheduleCompanySettings::class)->call('savePolicy')->assertForbidden();
        Livewire::actingAs($admin)->test(ScheduleCompanySettings::class)
            ->set('company', $settings)->set('company.until', '2026-12-02')->call('savePolicy')->assertHasErrors('company.until')
            ->set('company', $settings)->call('savePolicy')->assertHasNoErrors()->assertDispatched('schedule-policy-saved')->assertSee('Edit settings');

        config(['schedule.legality.part_117_election.other_cargo' => true]);
        $duty = ScheduleActivity::factory()->for($pilot)->create(['details' => ['pilot_count' => '3']]);
        $key = 'activity:'.$duty->public_id;
        Livewire::actingAs($pilot)->test(PilotSchedule::class)->set('month', '2026-12')
            ->call('checkSchedule', $key)
            ->assertSee('FAR §121.507(b)')->assertDontSee('CBA §28')->assertSee('3 operating pilots');
        $duty->update(['service_date' => '2026-12-04']);
        Livewire::test(PilotSchedule::class)->set('month', '2026-12')->call('checkSchedule', $key)->assertSee('CBA §28');
        $pilot->update(['airline_iata_code' => 'AB']);
        Livewire::actingAs($pilot)->test(ScheduleCompanySettings::class)->assertSee('No dated company settings')->assertDontSee('Save company settings');
    }

    public function test_equivalent_elections_do_not_require_a_cargo_guess_and_ambiguous_elections_stay_unknown(): void
    {
        $pilot = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        $facts = array_diff_key(self::FACTS, ['cargo' => true]);
        config(['schedule.legality.part_117_election.government_contract_cargo' => false]);
        $rows = app(ScheduleCompliance::class)->evaluate($pilot, $duty, $facts);
        $this->assertContains('FAR §121.505(b) · 2 pilots', array_column($rows, 'rule'));
        config(['schedule.legality.part_117_election.government_contract_cargo' => true]);
        $rows = app(ScheduleCompliance::class)->evaluate($pilot, $duty, $facts);
        $this->assertSame('Insufficient data', $rows[0]['status']);
    }

    public function test_single_leg_bounds_and_overrides_persist_only_for_this_revision(): void
    {
        $pilot = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($pilot)->create();
        $key = 'leg:'.$leg->public_id;
        Livewire::actingAs($pilot)->test(PilotSchedule::class)->set('month', '2026-12')
            ->call('checkSchedule', $key)->set('facts.report', '2026-12-03T16:00')->set('facts.release', '2026-12-03T22:00')
            ->call('checkSchedule', $key)->assertHasErrors('facts.report')
            ->set('facts.report', '2026-12-03T14:00')->set('facts.crew', 3)->set('facts.complete', true)
            ->call('checkSchedule', $key)->assertHasNoErrors();
        Livewire::test(PilotSchedule::class)->set('month', '2026-12')->call('checkSchedule', $key)
            ->assertSet('facts.crew', 3)->assertSet('facts.complete', null)->assertSee('08:00 duty');
        $leg->increment('revision');
        Livewire::test(PilotSchedule::class)->set('month', '2026-12')->call('checkSchedule', $key)
            ->assertSet('facts', [])->assertSee('Need a unique timed duty');
    }

    public function test_review_recovers_folded_duty_and_counts_only_operating_pilots(): void
    {
        $pilot = User::factory()->create();
        $this->actingAs($pilot);
        $key = (string) Str::ulid();
        $events = app(TripDutyFlightContext::class)->attachDutyFlightContext([
            ['type' => 'duty', 'start' => '2026-12-03T14:00:00Z', 'end' => '2026-12-03T22:00:00Z',
                'metadata' => ['raw_lines' => ['Crew list'], 'crew' => [
                    ['role' => 'CA'], ['role' => 'FO'], ['role' => 'FO', 'deadheading' => true], ['role' => 'LM'],
                ]]],
            ['type' => 'flight', 'start' => '2026-12-03T15:00:00Z', 'end' => '2026-12-03T21:00:00Z',
                'metadata' => ['flight_number' => 'K4 255', 'origin' => 'ANC', 'destination' => 'YHM']],
        ]);
        app(EngineResultCache::class)->putEvidence($key, ['source' => 'image', 'failed_file_count' => 0, 'events' => $events]);
        Livewire::test(ScheduleImportReview::class, ['parseKey' => $key])->call('apply')->assertHasNoErrors();
        $leg = $pilot->pilotFlightLegs()->sole();
        $this->assertSame($pilot->scheduleActivities()->sole()->id, $leg->schedule_activity_id);
        Livewire::test(PilotSchedule::class)->set('month', '2026-12')
            ->assertSee('Monthly roster')->assertSeeHtml('href="#day-2026-12-03"')
            ->assertViewHas('counts', fn (array $counts): bool => $counts['scheduled'] === 2)
            ->call('checkSchedule', 'leg:'.$leg->public_id)->assertSee('2 operating pilots')->assertSee('08:00 duty');
    }

    public function test_agenda_checks_a_linked_leg_and_rejects_another_pilots_record(): void
    {
        $pilot = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        $leg = PilotFlightLeg::factory()->for($pilot)->create(['schedule_activity_id' => $duty->id]);
        $other = PilotFlightLeg::factory()->create();
        $key = 'leg:'.$leg->public_id;

        Livewire::actingAs($pilot)->test(PilotSchedule::class)
            ->set('month', '2026-12')->assertSee('Check duty and rest')
            ->call('checkSchedule', $key)->assertSee('Insufficient data')->assertSee('08:00 duty')
            ->set('facts', self::FACTS)->call('checkSchedule', $key)->assertHasNoErrors()
            ->assertSee('FAR §121.505(b)')->assertSee('CBA §18.C.1')->assertSee('06:00 margin')
            ->call('checkSchedule', 'leg:'.$other->public_id)->assertNotFound();
    }

    #[TestWith([839, 'Meets checked rule'])]
    #[TestWith([840, 'Meets checked rule'])]
    #[TestWith([841, 'Potential conflict'])]
    public function test_contract_can_be_stricter_than_rolling_far_duty(int $minutes, string $status): void
    {
        $pilot = User::factory()->create();
        $start = CarbonImmutable::parse('2026-12-03 14:00 UTC');
        $duty = ScheduleActivity::factory()->for($pilot)->create(['ends_at' => $start->addMinutes($minutes)]);
        PilotFlightLeg::factory()->for($pilot)->create(['schedule_activity_id' => $duty->id]);

        $rows = collect(app(ScheduleCompliance::class)->evaluate($pilot, $duty, self::FACTS))->pluck('status', 'rule');
        $this->assertSame($status, $rows['CBA §18.C.1 · Scheduled duty']);
        $this->assertSame('Meets checked rule', $rows['FAR §121.505(b) · 2 pilots']);
    }

    public function test_late_room_and_rest_restart_across_months_move_earliest_report(): void
    {
        $pilot = User::factory()->create();
        ScheduleActivity::factory()->for($pilot)->create(['service_date' => '2026-11-30', 'starts_at' => '2026-11-30 09:00', 'ends_at' => '2026-11-30 20:00']);
        $duty = ScheduleActivity::factory()->for($pilot)->create(['service_date' => '2026-12-01', 'starts_at' => '2026-12-01 09:00', 'ends_at' => '2026-12-01 15:00']);
        $facts = self::FACTS + ['priorCrew' => 3, 'pairing' => 'international', 'room' => '2026-11-30T22:00', 'checkin' => '2026-11-30T20:00', 'contact' => 'clear'];
        $service = app(ScheduleCompliance::class);
        $rows = $service->evaluate($pilot, $duty, $facts);
        $this->assertStringContainsString('Earliest report Dec 1 2026 09:00Z', last($rows)['detail']);
        $this->assertSame('Meets checked rule', last($rows)['status']);

        $facts['contact'] = 'restart';
        $facts['restart'] = '2026-11-30T22:01';
        $rows = $service->evaluate($pilot, $duty, $facts);
        $this->assertSame('Potential conflict', last($rows)['status']);
        $this->assertStringContainsString('00:01 short', last($rows)['detail']);
    }

    public function test_marker_conflict_remains_visible_with_incomplete_coverage(): void
    {
        $pilot = User::factory()->create();
        $marker = ScheduleActivity::factory()->for($pilot)->create(['kind' => Kind::OneInSeven, 'starts_at' => null, 'ends_at' => null, 'all_day' => true]);
        ScheduleActivity::factory()->for($pilot)->create();
        $rows = collect(app(ScheduleCompliance::class)->evaluate($pilot, $marker, [...self::FACTS, 'complete' => false]))->pluck('status', 'rule');
        $this->assertSame('Potential conflict', $rows['Roster · 1-in-7']);
        $this->assertSame('Insufficient data', $rows['FAR §121.503(c)']);
    }

    public function test_rolling_duty_counts_only_the_intersection_and_never_counts_legs_twice(): void
    {
        $this->assertSame(57600, DutyHistory::peak([[0, 14400], [43200, 90000]], 43200, 90000)[0]);
    }

    #[TestWith([2, true, '18:00'])]
    #[TestWith([2, false, '14:00'])]
    #[TestWith([3, true, '20:00'])]
    #[TestWith([3, false, '17:00'])]
    #[TestWith([4, false, '24:00'])]
    public function test_deadhead_order_and_crew_select_the_scheduled_limit(int $crew, bool $trailing, string $limit): void
    {
        $pilot = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        foreach ([false, true] as $second) {
            PilotFlightLeg::factory()->for($pilot)->create([
                'schedule_activity_id' => $duty->id,
                'participation' => $second === $trailing ? 'deadhead' : 'operating',
                'scheduled_departure_at' => $second ? '2026-12-03 19:00' : '2026-12-03 15:00',
                'scheduled_arrival_at' => $second ? '2026-12-03 21:30' : '2026-12-03 18:00',
            ]);
        }

        $rows = app(ScheduleCompliance::class)->evaluate($pilot, $duty, [...self::FACTS, 'crew' => $crew]);
        $row = collect($rows)->first(fn ($row) => str_starts_with($row['rule'], 'CBA §18.C.'));
        $this->assertStringContainsString('maximum '.$limit, $row['detail']);
    }

    #[TestWith([-1, 'Potential conflict'])]
    #[TestWith([0, 'Meets checked rule'])]
    #[TestWith([1, 'Meets checked rule'])]
    public function test_weekly_relief_uses_elapsed_utc_time_across_dst_and_month_change(int $offset, string $status): void
    {
        $pilot = User::factory()->create();
        $first = CarbonImmutable::parse('2026-10-29 06:00 UTC');
        for ($day = 0; $day < 7; $day++) {
            $start = $first->addDays($day);
            $duty = ScheduleActivity::factory()->for($pilot)->create([
                'service_date' => $start->toDateString(),
                'starts_at' => $day === 3 ? $start->addHours(6)->addMinutes($offset) : $start,
                'ends_at' => $start->addHours($day === 2 ? 6 : 10),
                'details' => ['timezone' => 'America/New_York'],
            ]);
        }

        $rows = app(ScheduleCompliance::class)->evaluate($pilot, $duty, self::FACTS);
        $this->assertSame($status, collect($rows)->firstWhere('rule', 'FAR §121.503(c)')['status']);
    }

    public function test_conflicting_sources_cannot_establish_coverage_even_after_confirmation(): void
    {
        $pilot = User::factory()->create();
        $this->actingAs($pilot);
        $key = (string) Str::ulid();
        app(EngineResultCache::class)->putEvidence($key, [
            'source' => 'image', 'failed_file_count' => 0, 'conflict_count' => 1,
            'events' => [['type' => 'duty', 'start' => '2026-12-03T09:00:00Z', 'end' => '2026-12-03T17:00:00Z']],
        ]);
        Livewire::test(ScheduleImportReview::class, ['parseKey' => $key])
            ->assertSee('Uploaded sources disagree')->assertDontSee('This upload is my complete schedule')
            ->call('apply')->assertHasNoErrors();

        $rows = app(ScheduleCompliance::class)->evaluate($pilot, $pilot->scheduleActivities()->sole(), self::FACTS);
        $this->assertSame('Insufficient data', collect($rows)->firstWhere('rule', 'FAR §121.505(b) · 2 pilots')['status']);
    }

    public function test_overrunning_leg_and_missing_election_do_not_generate_a_pass(): void
    {
        config(['schedule.legality.part_117_election.other_cargo' => null]);
        $pilot = User::factory()->create();
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        $leg = PilotFlightLeg::factory()->for($pilot)->create(['schedule_activity_id' => $duty->id, 'scheduled_arrival_at' => '2026-12-03 22:01']);

        $rows = collect(app(ScheduleCompliance::class)->evaluate($pilot, $leg, self::FACTS))->pluck('status', 'rule');
        $this->assertSame('Insufficient data', $rows['FAR §121.500 / §121.513']);
        $this->assertSame('Insufficient data', $rows['CBA §18.C.1 · Scheduled duty']);
    }

    public function test_domestic_reduced_rest_requires_timely_compensation(): void
    {
        $pilot = User::factory()->create();
        ScheduleActivity::factory()->for($pilot)->create(['service_date' => '2026-12-02', 'starts_at' => '2026-12-02 20:00', 'ends_at' => '2026-12-03 06:00']);
        $duty = ScheduleActivity::factory()->for($pilot)->create();
        PilotFlightLeg::factory()->for($pilot)->create(['schedule_activity_id' => $duty->id]);
        ScheduleActivity::factory()->for($pilot)->create(['service_date' => '2026-12-04', 'starts_at' => '2026-12-04 07:59', 'ends_at' => '2026-12-04 19:00']);

        $rows = collect(app(ScheduleCompliance::class)->evaluate($pilot, $duty, [...self::FACTS, 'authority' => 'domestic']))->pluck('status', 'rule');
        $this->assertSame('Meets checked rule', $rows['FAR §121.471(c) · Reduced rest']);
        $this->assertSame('Potential conflict', $rows['FAR §121.471(c) · Compensation']);
    }

    public function test_rest_tiers_change_only_after_inclusive_maxima(): void
    {
        foreach ([1080 => 11, 1200 => 13, 1440 => 14] as $minutes => $hours) {
            foreach ([-1, 0, 1] as $offset) {
                $next = [1080 => 13, 1200 => 14, 1440 => 18][$minutes];
                $this->assertSame(($offset > 0 ? $next : $hours) * 3600, ScheduleCompliance::internationalMinimum(($minutes + $offset) * 60, 3));
            }
        }
        $this->assertSame(64800, ScheduleCompliance::internationalMinimum(36000, 4));
        $this->assertSame([32400, 28800, 36000], ScheduleCompliance::domesticLimits(28740));
        $this->assertSame([36000, 28800, 39600], ScheduleCompliance::domesticLimits(28800));
        $this->assertSame([36000, 28800, 39600], ScheduleCompliance::domesticLimits(32340));
        $this->assertSame([39600, 32400, 43200], ScheduleCompliance::domesticLimits(32400));
    }
}
