<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\CompensationPeriod;
use App\Models\Fleet;
use App\Models\PayCalendar;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditSickLeaveTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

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

    public function test_a_sick_day_earns_no_daily_credit_and_mbpg_assumes_the_bank_covered_it(): void
    {
        $user = User::factory()->create();
        $this->state($user, '2026-11-03', PayAuditInputType::DayStatus, 'day_off');
        $this->state($user, '2026-11-04', PayAuditInputType::VacationStatus, 'vacation');

        foreach (['2026-11-03', '2026-11-04'] as $date) {
            $this->state($user, $date, PayAuditInputType::SickStatus, 'sick');
        }

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-02')
            ->call('startDayReview', 'sick_status')
            ->set('reviewValue', 'sick')
            ->set('reviewSource', 'Crew scheduling message')
            ->set('reviewReason', 'Called in sick')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('Sick leave');

        $week = $this->build($user, self::WEEK);
        $day = collect($week['table']['days'])->firstWhere('date', '2026-11-02')['cells'];

        $this->assertSame(['known', 0], [$day['REG']['state'], $day['REG']['value']]);
        $this->assertSame([], collect($week['components'])->where('date', '2026-11-02')->all());

        $mbpg = $this->build($user, self::MONTH)['bid_months'][0]['items']['MBPG'];

        $this->assertSame(['known', self::MBPG], [$mbpg['state'], $mbpg['value']]);
        $this->assertStringContainsString('You recorded 1 sick Day in 2026-11. Assumes your sick leave bank covered the Days needed', (string) $mbpg['condition']);
    }

    public function test_a_hard_lines_guarantee_is_left_open_in_a_month_with_sick_leave(): void
    {
        $user = User::factory()->crewBidsAccess()->for(Fleet::factory()->state(['code' => '777']))->create();
        $user->forceFill(['crew_bid_employee_number' => '910001', 'crew_bid_employee_verified_at' => now()])->save();
        BidAwardReport::factory()->for(BidPackage::factory()->withSourceGuarantee(), 'package')->create();
        $this->state(User::factory()->create(), '2026-11-11', PayAuditInputType::SickStatus, 'sick');
        $this->state($user, '2026-11-10', PayAuditInputType::SickStatus, 'sick');

        $month = $this->build($user, self::MONTH)['bid_months'][0];

        $this->assertSame(['needs_evidence', null], [$month['items']['AWDBPG']['state'], $month['items']['AWDBPG']['value']]);
        $this->assertStringContainsString('first Duty Day', (string) $month['items']['AWDBPG']['reason']);
        $this->assertSame(['needs_evidence', self::MBPG], [$month['guarantee']['state'], $month['guarantee']['known_subtotal']]);

        $this->state($user, '2026-11-10', PayAuditInputType::SickStatus, 'none');

        $awarded = $this->build($user, self::MONTH)['bid_months'][0]['items']['AWDBPG'];
        $this->assertSame(['known', 234000], [$awarded['state'], $awarded['value']]);
    }

    public function test_a_sick_leave_statement_rejects_another_answer_and_a_stale_form(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'sick', 'source' => 'Crew scheduling message', 'reason' => 'Called in sick'];

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::SickStatus, [...$input, 'value' => 'training'], null);
            $this->fail('Expected a validation error on value.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('value', $exception->errors());
        }

        $record->handle($user, '2026-11-02', PayAuditInputType::SickStatus, $input, null);

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::SickStatus, $input, null);
            $this->fail('Expected the stale form to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['This Day\'s sick leave statement changed in another tab. Reload to see it.'], $exception->errors()['review']);
        }
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    private function build(User $user, array $input): array
    {
        return app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle($input));
    }

    private function state(User $user, string $date, PayAuditInputType $type, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, $type, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, $type));
    }
}
