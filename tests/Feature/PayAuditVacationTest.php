<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayRuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditVacationTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

    private const MONTH = ['mode' => 'payroll_month', 'month' => '2026-11'];

    private const DAY_OFF_CONDITION = 'Assumes this was not a Scheduled Duty Free Day Off, which is not deducted from your vacation bank (§8.C.2).';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_a_stated_vacation_or_personal_day_is_four_pch_and_only_your_own_statements_count(): void
    {
        $user = User::factory()->create();
        $this->state($user, '2026-11-03', PayAuditInputType::VacationStatus, 'personal_day');
        $this->state($user, '2026-11-04', PayAuditInputType::VacationStatus, 'none');
        $this->state(User::factory()->create(), '2026-11-05', PayAuditInputType::VacationStatus, 'vacation');

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-02')
            ->call('startDayReview', 'vacation_status')
            ->set('reviewValue', 'vacation')
            ->set('reviewSource', 'Vacation award')
            ->set('reviewReason', 'Primary vacation block')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('Vacation Day')
            ->assertSeeText('Personal Day');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 14400, self::DAY_OFF_CONDITION], $this->cell($report, '2026-11-02', 'VAC'));
        $this->assertSame(['known', 0], array_slice($this->cell($report, '2026-11-02', 'REG'), 0, 2));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-03', 'VAC'), 0, 2));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-04', 'VAC'));
        $this->assertSame('unknown', $this->cell($report, '2026-11-05', 'VAC')[0]);

        $vacation = collect($report['components'])->where('code', 'VAC')->keyBy('date');
        $this->assertSame([PayRuleCatalog::VACATION, '1', true], [$vacation['2026-11-02']['rule_id'], $vacation['2026-11-02']['pay_weight'], $vacation['2026-11-02']['toward_guarantee']]);
        $this->assertStringContainsString('§8.L.3', $vacation['2026-11-03']['explanation']);
        $this->assertSame(['unknown', 28800], [$report['table']['totals']['VAC']['state'], $report['table']['totals']['VAC']['known_subtotal']]);

        $this->state($user, '2026-11-02', PayAuditInputType::DayStatus, 'work_day');
        $this->assertSame(['known', 14400, null], $this->cell($this->build($user, self::WEEK), '2026-11-02', 'VAC'));
    }

    public function test_vacation_counts_toward_the_contract_months_guarantee(): void
    {
        $user = User::factory()->create();

        for ($day = 1; $day <= 30; $day++) {
            $this->state($user, sprintf('2026-11-%02d', $day), PayAuditInputType::VacationStatus, $day <= 17 ? 'vacation' : 'none');
        }

        $items = $this->build($user, self::MONTH)['bid_months'][0]['items'];

        $this->assertSame(['known', 17 * 14400], [$items['CRTMBG']['state'], $items['CRTMBG']['value']]);
        $this->assertSame(['needs_evidence', 17 * 14400], [$items['TLDON']['state'], $items['TLDON']['known_subtotal']]);
    }

    public function test_vacation_on_a_day_with_duty_or_on_a_stated_day_off_is_not_credited(): void
    {
        $user = User::factory()->create();
        $this->flown($user, '2026-11-02');
        $this->state($user, '2026-11-03', PayAuditInputType::ReserveStatus, 'r4');
        $this->state($user, '2026-11-04', PayAuditInputType::DayStatus, 'day_off');

        foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $date) {
            $this->state($user, $date, PayAuditInputType::VacationStatus, 'vacation');
        }

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['needs_evidence', null, null], $this->cell($report, '2026-11-02', 'VAC'));
        $this->assertStringContainsString('§8.C.1', $this->reason($report, '2026-11-02', 'VAC'));
        $this->assertSame(['known', 3600], array_slice($this->cell($report, '2026-11-02', 'BLKCR'), 0, 2));
        $this->assertSame('needs_evidence', $this->cell($report, '2026-11-03', 'VAC')[0]);
        $this->assertSame(['unsupported', null, null], $this->cell($report, '2026-11-04', 'VAC'));
        $this->assertStringContainsString('§8.C.2', $this->reason($report, '2026-11-04', 'VAC'));
    }

    public function test_a_vacation_statement_rejects_another_answer_and_a_stale_form_and_marks_a_saved_run_changed(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'vacation', 'source' => 'Vacation award', 'reason' => 'Primary block'];

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::VacationStatus, [...$input, 'value' => 'r1'], null);
            $this->fail('Expected a validation error on value.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('value', $exception->errors());
        }

        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(self::MONTH));
        $record->handle($user, '2026-11-02', PayAuditInputType::VacationStatus, $input, null);

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::VacationStatus, $input, null);
            $this->fail('Expected the stale form to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['This Day\'s vacation statement changed in another tab. Reload to see it.'], $exception->errors()['review']);
        }

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('changes', ['Your audit confirmations changed.']);
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    private function build(User $user, array $input): array
    {
        return app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle($input));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: string, 1: int|string|null, 2: ?string}
     */
    private function cell(array $report, string $date, string $code): array
    {
        $cell = collect($report['table']['days'])->firstWhere('date', $date)['cells'][$code];

        return [$cell['state'], $cell['value'], $cell['condition'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function reason(array $report, string $date, string $code): string
    {
        return (string) collect($report['table']['days'])->firstWhere('date', $date)['cells'][$code]['reason'];
    }

    private function state(User $user, string $date, PayAuditInputType $type, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, $type, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, $type));
    }

    private function flown(User $user, string $date): LogbookEntry
    {
        $leg = PilotFlightLeg::factory()->for($user)->create([
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 01:00:00',
            'scheduled_arrival_at' => $date.' 02:00:00',
        ]);

        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $leg->scheduled_departure_at,
            'in_at' => $leg->scheduled_arrival_at,
            'total_seconds' => null,
        ])->create(['flight_date' => $date, 'pilot_flight_leg_id' => $leg->id]);
    }
}
