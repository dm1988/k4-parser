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
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayRuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditReserveTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

    private const MONTH = ['mode' => 'payroll_month', 'month' => '2026-11'];

    private const DAY_OFF_CONDITION = 'Assumes this was not a Scheduled Duty Free Day Off; reserve on a day off is paid under §5.L.2 instead.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_performed_r1_to_r3_tops_the_days_flight_credit_up_to_four_pch_and_r4_earns_none(): void
    {
        $user = User::factory()->create();
        $this->flown($user, '2026-11-02', '02:10');
        $this->flown($user, '2026-11-03', '05:00');
        $this->state($user, '2026-11-02', 'r1');
        $this->state($user, '2026-11-03', 'r3');
        $this->state($user, '2026-11-04', 'r4');
        $this->state(User::factory()->create(), '2026-11-05', 'r1');

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-01')
            ->call('startDayReview', 'reserve_status')
            ->set('reviewValue', 'r2')
            ->set('reviewSource', 'Crew scheduling message')
            ->set('reviewReason', 'Short call at the hotel')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('Performed R-2 (Short Call Reserve)');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 14400, self::DAY_OFF_CONDITION], $this->cell($report, '2026-11-01', 'RSRV'));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-01', 'REG'), 0, 2));
        $this->assertSame(['known', 6600], array_slice($this->cell($report, '2026-11-02', 'RSRV'), 0, 2));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-02', 'REG'), 0, 2));
        $this->assertSame(['known', 0], array_slice($this->cell($report, '2026-11-03', 'RSRV'), 0, 2));
        $this->assertSame(['known', 18000], array_slice($this->cell($report, '2026-11-03', 'REG'), 0, 2));
        $this->assertSame(['known', 0], array_slice($this->cell($report, '2026-11-04', 'RSRV'), 0, 2));
        $this->assertSame('unknown', $this->cell($report, '2026-11-05', 'RSRV')[0]);

        $reserve = collect($report['components'])->where('code', 'RSRV')->keyBy('date');
        $this->assertSame([PayRuleCatalog::RESERVE, '1', true], [$reserve['2026-11-01']['rule_id'], $reserve['2026-11-01']['pay_weight'], $reserve['2026-11-01']['toward_guarantee']]);
        $this->assertStringContainsString('reserve adds 1:50', $reserve['2026-11-02']['explanation']);
        $this->assertStringContainsString('§25.D.6', $reserve['2026-11-04']['explanation']);

        $this->dayStatus($user, '2026-11-01', 'work_day');
        $this->assertSame(['known', 14400, null], $this->cell($this->build($user, self::WEEK), '2026-11-01', 'RSRV'));
    }

    public function test_planned_reserve_needs_a_statement_and_reserve_on_an_incomplete_day_or_a_day_off_is_not_regular_credit(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-11-04')->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-11-05')->create();
        $this->leg($user, '2026-11-06', '02:00');
        $this->state($user, '2026-11-05', 'none');
        $this->state($user, '2026-11-06', 'r1');
        $this->state($user, '2026-11-07', 'r2');
        $this->dayStatus($user, '2026-11-07', 'day_off');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['needs_evidence', null, null], $this->cell($report, '2026-11-04', 'RSRV'));
        $this->assertStringContainsString('State whether you performed it', $this->reason($report, '2026-11-04', 'RSRV'));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-05', 'RSRV'));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-05', 'REG'));
        $this->assertSame(['needs_evidence', null, null], $this->cell($report, '2026-11-06', 'RSRV'));
        $this->assertStringContainsString('incomplete', $this->reason($report, '2026-11-06', 'RSRV'));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-07', 'RSRV'));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-07', 'OTRSRV'), 0, 2));
    }

    public function test_a_reserve_statement_rejects_another_answer_and_a_stale_form_and_marks_a_saved_run_changed(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'r1', 'source' => 'Scheduling Portal', 'reason' => 'Airport standby'];

        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::ReserveStatus, [...$input, 'value' => 'day_off'], null), 'value');

        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(self::MONTH));
        $record->handle($user, '2026-11-02', PayAuditInputType::ReserveStatus, $input, null);

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::ReserveStatus, $input, null);
            $this->fail('Expected the stale form to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['This Day\'s reserve statement changed in another tab. Reload to see it.'], $exception->errors()['review']);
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

    private function state(User $user, string $date, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, PayAuditInputType::ReserveStatus, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, PayAuditInputType::ReserveStatus));
    }

    private function dayStatus(User $user, string $date, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, PayAuditInputType::DayStatus, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, PayAuditInputType::DayStatus));
    }

    private function leg(User $user, string $date, string $duration): PilotFlightLeg
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $duration));

        return PilotFlightLeg::factory()->for($user)->create([
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 01:00:00',
            'scheduled_arrival_at' => sprintf('%s %02d:%02d:00', $date, 1 + $hours, $minutes),
        ]);
    }

    private function flown(User $user, string $date, string $duration): LogbookEntry
    {
        $leg = $this->leg($user, $date, $duration);

        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $leg->scheduled_departure_at,
            'in_at' => $leg->scheduled_arrival_at,
            'total_seconds' => null,
        ])->create(['flight_date' => $date, 'pilot_flight_leg_id' => $leg->id]);
    }

    private function assertValidationError(callable $action, string $key): void
    {
        try {
            $action();
            $this->fail('Expected a validation error on '.$key.'.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($key, $exception->errors());
        }
    }
}
