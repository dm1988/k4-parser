<?php

namespace Tests\Feature;

use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Livewire\PayAudit;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\CompensationPeriod;
use App\Models\Fleet;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditGuaranteeTest extends TestCase
{
    use RefreshDatabase;

    private const MONTH = ['mode' => 'payroll_month', 'month' => '2026-11'];

    private const MBPG = 64 * 3600;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_a_hard_lines_published_value_is_the_floor_and_credits_top_up_to_it_once_every_day_is_known(): void
    {
        $user = $this->bidder('910001');
        BidAwardReport::factory()->for(BidPackage::factory()->withSourceGuarantee(), 'package')->create();

        for ($day = 1; $day <= 30; $day++) {
            $this->logged($user, sprintf('2026-11-%02d', $day));
        }

        $report = $this->build($user, self::MONTH);
        $month = $report['bid_months'][0];

        $this->assertSame(['known', 'F1', 'hard', 234000], [$month['award']['state'], $month['award']['line_id'], $month['award']['line_type'], $month['award']['credit_seconds']]);
        $this->assertSame([
            'MBPG' => ['known', self::MBPG],
            'AWDBPG' => ['known', 234000],
            'CRTMBG' => ['known', 108000],
            'MBGBAL' => ['known', 126000],
            'TLDON' => ['known', 234000],
            'ADLMBG' => ['known', 3600],
        ], array_map(fn (array $cell): array => [$cell['state'], $cell['value']], array_intersect_key($month['items'], array_flip(['MBPG', 'AWDBPG', 'CRTMBG', 'MBGBAL', 'TLDON', 'ADLMBG']))));
        $this->assertStringContainsString('available and qualified to perform line F1', (string) $month['items']['TLDON']['condition']);
        $this->assertSame(['known', 234000], [$report['table']['header']['line_guarantee:2026-11']['state'], $report['table']['header']['line_guarantee:2026-11']['value']]);
        $this->assertSame([['known', 7800]], collect($report['table']['days'])->map(fn (array $day): array => [$day['cells']['DYMBG']['state'], $day['cells']['DYMBG']['value']])->unique()->values()->all());

        Livewire::actingAs($user)->withQueryParams(self::MONTH)->test(PayAudit::class)->set('showDetails', true)
            ->assertSeeText('Line Guarantee · 2026-11')
            ->assertSeeText('65:00')
            ->assertSeeText('2026-11 (2026-11-01 to 2026-11-30): line F1');
    }

    public function test_a_reserve_line_falls_back_to_mbpg_and_an_incomplete_month_keeps_only_a_lower_bound(): void
    {
        $user = $this->bidder('910003');
        BidAwardReport::factory()->for(BidPackage::factory()->withSourceGuarantee(), 'package')->create();
        $this->logged($user, '2026-11-02');

        $items = $this->build($user, self::MONTH)['bid_months'][0]['items'];

        $this->assertSame([
            'AWDBPG' => ['not_applicable', null, null],
            'CRTMBG' => ['needs_evidence', null, 3600],
            'MBGBAL' => ['needs_evidence', null, null],
            'TLDON' => ['needs_evidence', null, self::MBPG],
            'ADLMBG' => ['not_applicable', null, null],
        ], array_map(fn (array $cell): array => [$cell['state'], $cell['value'], $cell['known_subtotal']], array_intersect_key($items, array_flip(['AWDBPG', 'CRTMBG', 'MBGBAL', 'TLDON', 'ADLMBG']))));
        $this->assertStringContainsString('Line R2 is a Reserve Line', (string) $items['AWDBPG']['reason']);
    }

    public function test_a_missing_or_unreadable_award_leaves_the_guarantee_at_least_mbpg_and_names_what_is_missing(): void
    {
        $user = User::factory()->create(['crew_bids_access' => false]);
        $guarantee = fn (): array => $this->build($user->refresh(), self::MONTH)['bid_months'][0];

        $month = $guarantee();
        $this->assertSame(['needs_evidence', null, self::MBPG], [$month['guarantee']['state'], $month['guarantee']['value'], $month['guarantee']['known_subtotal']]);
        $this->assertSame(['unsupported', 'Your bid award is read from K4 Bids, which this account cannot open.'], [$month['items']['AWDBPG']['state'], $month['items']['AWDBPG']['reason']]);
        $this->assertStringContainsString('Composite Line', (string) $month['items']['MBPG']['condition']);
        $this->assertSame(['needs_evidence', 7680], [$month['daily']['state'], $month['daily']['known_subtotal']]);

        $user->forceFill(['crew_bids_access' => true])->save();
        $this->assertSame('Set your fleet in your profile so the 2026-11 bid award can be found.', $guarantee()['award']['reason']);

        $user->fleet()->associate(Fleet::factory()->create(['code' => '777']))->save();
        $this->assertSame('Save your employee number in K4 Bids so your 2026-11 bid award can be found.', $guarantee()['award']['reason']);

        $user->forceFill(['crew_bid_employee_number' => '910001'])->save();
        BidAwardReport::factory()->for(BidPackage::factory()->state(['fleet' => '747']), 'package')->create(['fleet' => '747']);
        $this->assertSame('No published 777 bid award for 2026-11 has been imported.', $guarantee()['award']['reason']);

        BidAwardReport::factory()->for(BidPackage::factory(), 'package')->create();
        $this->assertSame('The 2026-11 package has no published credit for line F1.', $guarantee()['award']['reason']);

        $user->forceFill(['crew_bid_employee_number' => '999999'])->save();
        $this->assertSame('Your employee number is not in the 2026-11 bid award.', $guarantee()['award']['reason']);
    }

    public function test_dates_that_touch_two_contract_months_compare_each_months_guarantee_separately(): void
    {
        $user = User::factory()->create();

        $table = $this->build($user, ['mode' => 'exact_dates', 'from' => '2026-10-30', 'to' => '2026-11-02', 'cutoff' => '2026-11-02'])['table'];
        $day = fn (string $date): array => collect($table['days'])->firstWhere('date', $date)['cells']['DYMBG'];

        $this->assertSame(['credit_hours_due', 'line_guarantee:2026-10', 'line_guarantee:2026-11', 'gross'], array_keys($table['header']));
        $this->assertSame([self::MBPG, self::MBPG], [$table['header']['line_guarantee:2026-10']['known_subtotal'], $table['header']['line_guarantee:2026-11']['known_subtotal']]);
        $this->assertSame(['2026-10', '2026-11'], array_keys($table['summary_groups'][0]['items'][0]['cells']));
        $this->assertSame(['230400/31', 7680], [$day('2026-10-31')['known_subtotal'], $day('2026-11-01')['known_subtotal']]);
    }

    public function test_a_saved_run_names_a_later_change_to_the_bid_award(): void
    {
        $user = $this->bidder('910001');
        $package = BidPackage::factory()->withSourceGuarantee()->create();
        BidAwardReport::factory()->for($package, 'package')->create();
        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(self::MONTH));

        BidAwardReport::factory()->for($package, 'package')->create(['awards' => ['910001' => ['crew_id' => '910001', 'line' => '2', 'seat' => 'FO']]]);

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('changes', ['Your 2026-11 bid award or its line changed.'])
            ->assertViewHas('report', fn ($report): bool => $report->table->header[1]['cell']['clock'] === '65:00');
    }

    public function test_a_run_saved_before_contract_months_still_opens_with_its_single_line_guarantee(): void
    {
        $user = User::factory()->create();
        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(self::MONTH));
        $table = $run->payload['table'];
        $notCalculated = ['code' => 'LINE', 'unit' => 'seconds', 'state' => 'unsupported', 'value' => null, 'known_subtotal' => null, 'missing' => 0, 'reason' => 'Not calculated yet.'];
        unset($table['bid_months']);
        $table['header'] = ['credit_hours_due' => $table['header']['credit_hours_due'], 'line_guarantee' => $notCalculated, 'gross' => $table['header']['gross']];
        $table['summary_groups'] = array_map(fn (array $group): array => [
            ...array_diff_key($group, ['per_month' => true]),
            'items' => array_map(fn (array $item): array => [...array_diff_key($item, ['cells' => true]), 'cell' => $notCalculated], $group['items']),
        ], $table['summary_groups']);
        $run->forceFill(['payload' => [...$run->payload, 'schema_version' => 2, 'table' => $table]])->save();

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertSeeHtml('data-pay-audit-header-item="Line Guarantee"')
            ->assertSeeHtml('data-pay-audit-summary-cell="period"');
    }

    private function bidder(string $employeeNumber): User
    {
        $user = User::factory()->crewBidsAccess()->for(Fleet::factory()->state(['code' => '777']))->create();
        $user->forceFill(['crew_bid_employee_number' => $employeeNumber, 'crew_bid_employee_verified_at' => now()])->save();

        return $user;
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    private function build(User $user, array $input): array
    {
        return app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle($input));
    }

    private function logged(User $user, string $date): LogbookEntry
    {
        $leg = PilotFlightLeg::factory()->for($user)->create([
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 01:00:00',
            'scheduled_arrival_at' => $date.' 02:00:00',
        ]);

        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $date.' 01:00:00',
            'in_at' => $date.' 02:00:00',
            'total_seconds' => null,
        ])->create(['flight_date' => $date, 'pilot_flight_leg_id' => $leg->id]);
    }
}
