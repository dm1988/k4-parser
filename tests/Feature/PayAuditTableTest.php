<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Enums\ScheduleDisposition;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\Fleet;
use App\Models\LogbookEntry;
use App\Models\PayAuditRun;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_every_date_gets_a_row_with_typed_cells_and_totals_never_pass_a_partial_sum_as_complete(): void
    {
        $user = User::factory()->create();
        $this->loggedFlight($user, '2026-11-02', '10:00', '12:00', $this->leg($user, '2026-11-02', '10:00', '12:10'));
        $this->loggedFlight($user, '2026-11-03', '09:00', '10:00');
        $this->loggedFlight($user, '2026-11-03', '12:00', '13:00', $this->leg($user, '2026-11-03', '12:00', '13:00'));
        $this->leg($user, '2026-11-04', '08:00', '09:30');
        $this->leg($user, '2026-11-05', '08:00', '11:00', ['participation' => FlightParticipation::Deadhead]);
        $this->leg($user, '2026-11-06', '08:00', '11:00', ['disposition' => ScheduleDisposition::Cancelled]);
        $this->leg(User::factory()->create(), '2026-11-06', '08:00', '11:00');

        $report = $this->build($user, ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-06']);
        $table = $report['table'];
        $cells = fn (string $code): array => array_map(fn (array $day): array => [$day['cells'][$code]['state'], $day['cells'][$code]['value'] ?? $day['cells'][$code]['known_subtotal'], $day['cells'][$code]['missing']], $table['days']);

        $this->assertSame(['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06', '2026-11-07'], array_column($table['days'], 'date'));
        $this->assertSame([[], ['logbook', 'schedule'], ['logbook', 'schedule'], ['schedule'], ['schedule'], [], []], array_column($table['days'], 'sources'));
        $this->assertSame([
            ['unknown', null, 0], ['known', 7800, 0], ['known', 3600, 0], ['known', 5400, 0], ['known', 0, 0], ['unknown', null, 0], ['unknown', null, 0],
        ], $cells('SKDBLK'));
        $this->assertSame([
            ['unknown', null, 0], ['known', 7200, 0], ['needs_evidence', 3600, 1], ['needs_evidence', 0, 1], ['known', 0, 0], ['unknown', null, 0], ['unknown', null, 0],
        ], $cells('ACTBLK'));
        $this->assertSame('After the actuals cutoff (2026-11-06).', $table['days'][6]['cells']['ACTBLK']['reason']);
        $this->assertSame(['K4 255 is scheduled but has no confirmed logbook entry.'], $table['days'][3]['review']);
        $this->assertSame([
            ['unknown', null, 0], ['known', 7200, 0], ['needs_evidence', 3600, 1], ['needs_evidence', 0, 1], ['known', 0, 0], ['unknown', null, 0], ['unknown', null, 0],
        ], $cells('BLKCR'));
        $this->assertSame(array_fill(0, 7, ['unsupported', null, 0]), $cells('PDDOM'));

        $this->assertSame(
            ['state' => 'needs_evidence', 'value' => null, 'known_subtotal' => 10800, 'missing' => 2, 'unknown_days' => 3, 'reason' => 'Known subtotal; 2 inputs missing; 3 days without a known value.'],
            array_intersect_key($table['totals']['ACTBLK'], array_flip(['state', 'value', 'known_subtotal', 'missing', 'unknown_days', 'reason'])),
        );
        $this->assertSame($report['summary']['completed_block_seconds'], $table['totals']['ACTBLK']['known_subtotal']);
        $this->assertSame('unsupported', $table['totals']['PDDOM']['state']);
    }

    public function test_columns_parents_and_summary_groups_follow_the_registry(): void
    {
        $table = $this->build(User::factory()->create(), ['mode' => 'payroll_month', 'month' => '2026-11'])['table'];

        $this->assertSame(['SKDBLK', 'ACTBLK', 'REG', 'BLKCR', 'DHD', 'RSRV', 'DOFF', 'OTBLK', 'OTRSRV', 'OTDUTY', '1N7', 'TRNG', 'CBT', 'VAC', 'PDDOM', 'PDINTL', 'DYMBG'], array_column($table['columns'], 'code'));
        $this->assertSame(['BLKCR' => 'REG', 'DHD' => 'REG', 'RSRV' => 'REG', 'OTBLK' => 'DOFF', 'OTRSRV' => 'DOFF', 'OTDUTY' => 'DOFF'], array_filter(array_column($table['columns'], 'parent', 'code')));
        $this->assertCount(30, $table['days']);
        $this->assertSame(['bid', 'credit', 'day_off', 'other', 'bid_period_pay'], array_column($table['summary_groups'], 'key'));
        $this->assertSame(['MBPG', 'AWDBPG', 'ADJBPG'], array_column($table['summary_groups'][0]['items'], 'code'));
        $this->assertTrue($table['summary_groups'][4]['deferred']);
        $this->assertSame([true, true, true, false, false], array_column($table['summary_groups'], 'per_month'));
        $this->assertSame(['2026-11'], array_keys($table['summary_groups'][0]['items'][0]['cells']));
        $this->assertSame(['unsupported'], collect(array_slice($table['summary_groups'], 3))->flatMap(fn (array $group): array => array_column(array_column(array_column($group['items'], 'cells'), 'period'), 'state'))->unique()->values()->all());
        $this->assertSame(['credit_hours_due', 'line_guarantee:2026-11', 'gross'], array_keys($table['header']));
        $this->assertSame(['unknown', null, 'No known value on any day in these dates.'], [$table['totals']['SKDBLK']['state'], $table['totals']['SKDBLK']['value'], $table['totals']['SKDBLK']['reason']]);
    }

    public function test_the_page_shows_both_duration_formats_repeats_totals_for_a_long_period_and_offers_print(): void
    {
        $user = User::factory()->create();
        $this->loggedFlight($user, '2026-11-02', '10:00', '12:00', $this->leg($user, '2026-11-02', '10:00', '12:10'));

        $month = Livewire::actingAs($user)->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-11'])->test(PayAudit::class)->set('showDetails', true);
        $week = Livewire::actingAs($user)->withQueryParams(['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07'])->test(PayAudit::class)->set('showDetails', true);

        $this->assertSame(30, substr_count($month->html(), 'data-pay-audit-day="'));
        $month->assertSeeHtml('data-pay-audit-totals="bottom"')
            ->assertSeeHtml('<span x-show="unit === \'hhmm\'">2:00</span><span x-show="unit === \'decimal\'" x-cloak>2.00</span>')
            ->assertSeeHtml('aria-label="Show REG components: BLKCR, DHD, RSRV"')
            ->assertSeeText('Print with all details')
            ->assertSeeText('Known subtotal; 29 days without a known value.')
            ->assertSeeText('Not an employer pay statement.')
            ->assertDontSeeText('Domicile');
        $week->assertDontSeeHtml('data-pay-audit-totals="bottom"');
    }

    public function test_the_table_hides_day_off_and_other_credit_columns_that_are_zero_or_blank_on_every_day(): void
    {
        $user = User::factory()->create();
        $week = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07'];
        $this->loggedFlight($user, '2026-11-02', '10:00', '12:00', $this->leg($user, '2026-11-02', '10:00', '12:10'));

        $page = Livewire::actingAs($user)->withQueryParams($week)->test(PayAudit::class)->set('showDetails', true)
            ->assertSeeHtml('data-pay-audit-column="REG"')
            ->assertSeeText('Hidden because every day is 0 or blank: DOFF, 1N7, TRNG, CBT, VAC.');

        foreach (['DOFF', 'OTBLK', 'OTRSRV', 'OTDUTY', '1N7', 'TRNG', 'CBT', 'VAC'] as $code) {
            $page->assertDontSeeHtml('data-pay-audit-column="'.$code.'"')->assertDontSeeHtml('data-pay-audit-cell="'.$code.'"');
        }

        $this->dayStatement($user, '2026-11-03', PayAuditInputType::VacationStatus, 'vacation');
        $this->dayStatement($user, '2026-11-04', PayAuditInputType::DayStatus, 'day_off');
        $this->leg($user, '2026-11-04', '08:00', '11:00', ['participation' => FlightParticipation::Deadhead]);

        Livewire::actingAs($user)->withQueryParams($week)->test(PayAudit::class)->set('showDetails', true)
            ->assertSeeHtml('data-pay-audit-column="VAC"')
            ->assertSeeHtml('data-pay-audit-column="DOFF"')
            ->assertSeeHtml('data-pay-audit-column="OTDUTY"')
            ->assertSeeText('Hidden because every day is 0 or blank: 1N7, TRNG, CBT.');
    }

    public function test_a_saved_run_keeps_its_table_and_names_a_changed_schedule_leg(): void
    {
        $user = User::factory()->create();
        $leg = $this->leg($user, '2026-11-04', '08:00', '09:30');
        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(['mode' => 'payroll_month', 'month' => '2026-11']));

        $leg->update(['scheduled_arrival_at' => '2026-11-04 10:00:00', 'revision' => 2]);

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('changes', ['1 scheduled leg changed.'])
            ->assertViewHas('report', fn ($report): bool => $report->table->days[3]['cells']['SKDBLK']['clock'] === '1:30');
    }

    public function test_the_header_uses_the_profile_position_and_fleet_and_a_saved_run_names_a_later_change(): void
    {
        $user = User::factory()->create(['crew_bid_seat_preference' => 'CA', 'fleet_id' => Fleet::factory()->create(['code' => '777', 'name' => 'Boeing 777'])->id]);
        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(['mode' => 'payroll_month', 'month' => '2026-11']));

        $user->fill(['crew_bid_seat_preference' => 'FO'])->fleet()->dissociate();
        $user->save();

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('report', fn ($report): bool => [$report->position, $report->fleet] === ['Captain', '777 · Boeing 777'])
            ->assertViewHas('changes', ['Your profile position changed.', 'Your profile fleet changed.']);
    }

    public function test_a_run_saved_before_the_table_existed_still_opens(): void
    {
        $user = User::factory()->create();
        $payload = $this->build($user, ['mode' => 'payroll_month', 'month' => '2026-11']);
        unset($payload['table'], $payload['scheduled']);
        $run = PayAuditRun::factory()->for($user)->create([
            'selection_mode' => 'payroll_month', 'period_label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30', 'actuals_cutoff' => '2026-11-30',
            'schema_version' => 1, 'payload' => [...$payload, 'schema_version' => 1],
        ]);

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertSee('data-pay-audit-old-format', false)
            ->assertDontSee('data-pay-audit-table', false);
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    private function build(User $user, array $input): array
    {
        return app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle($input));
    }

    private function dayStatement(User $user, string $date, PayAuditInputType $type, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, $type, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function leg(User $user, string $date, string $departure, string $arrival, array $attributes = []): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->for($user)->create([
            'service_date' => $date,
            'scheduled_departure_at' => $date.' '.$departure.':00',
            'scheduled_arrival_at' => $date.' '.$arrival.':00',
            ...$attributes,
        ]);
    }

    private function loggedFlight(User $user, string $date, string $out, string $in, ?PilotFlightLeg $leg = null): LogbookEntry
    {
        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $date.' '.$out.':00',
            'in_at' => $date.' '.$in.':00',
            'total_seconds' => null,
        ])->create(['flight_date' => $date, 'pilot_flight_leg_id' => $leg?->id]);
    }
}
