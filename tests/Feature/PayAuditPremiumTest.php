<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayCreditBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PayAuditPremiumTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

    private const MONTH = ['mode' => 'payroll_month', 'month' => '2026-11'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_flying_on_a_stated_day_off_is_open_time_paid_in_addition_to_monthly_pay_and_a_stated_work_day_drops_the_condition(): void
    {
        $user = User::factory()->create();
        $this->flown($user, '2026-11-02', '02:10');
        $this->flown($user, '2026-11-03', '01:00');
        $this->flown($user, '2026-11-04', '01:00');
        $this->state(User::factory()->create(), '2026-11-04', PayAuditInputType::DayStatus, 'day_off');

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-02')
            ->call('startDayReview', 'day_status')
            ->set('reviewValue', 'day_off')
            ->set('reviewSource', 'Scheduling Portal')
            ->set('reviewReason', 'Picked up from Open Time')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->call('startDayReview', 'day_status', '2026-11-03')
            ->set('reviewValue', 'work_day')
            ->set('reviewSource', 'Awarded line')
            ->set('reviewReason', 'Line trip')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('Scheduled Duty Free Day Off')
            ->assertSeeText('Not a day off');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 7800, null], $this->cell($report, '2026-11-02', 'OTBLK'));
        $this->assertSame(['known', 0, 'No reserve in your saved schedule for this day.'], $this->cell($report, '2026-11-02', 'REG'));
        $this->assertSame(['known', 7800, null], $this->cell($report, '2026-11-02', 'DOFF'));
        $this->assertSame(['OTBLK', '1', '3/2', false], array_values(array_intersect_key(collect($report['components'])->firstWhere('date', '2026-11-02'), array_flip(['code', 'weight', 'pay_weight', 'toward_guarantee']))));
        $this->assertSame(['known', 3600, null], $this->cell($report, '2026-11-03', 'BLKCR'));
        $this->assertSame(['known', 3600, PayCreditBuilder::DAY_OFF_CONDITION], $this->cell($report, '2026-11-04', 'BLKCR'));
        $this->assertSame(['known', 0, 'Assumes this was not a Scheduled Duty Free Day Off.'], $this->cell($report, '2026-11-04', 'OTBLK'));

        $items = $report['bid_months'][0]['items'];
        $this->assertSame(['needs_evidence', 7200], [$items['CRTMBG']['state'], $items['CRTMBG']['known_subtotal']]);
        $this->assertSame(['needs_evidence', 7800], [$items['TLDOFF']['state'], $items['TLDOFF']['known_subtotal']]);
    }

    public function test_a_stated_day_off_is_evidence_of_no_regular_credit_and_non_flight_duty_on_it_needs_its_statements(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-11-04')->create();
        $this->leg($user, '2026-11-05', '02:00', ['participation' => FlightParticipation::Deadhead]);

        foreach (['2026-11-04', '2026-11-05', '2026-11-06'] as $date) {
            $this->state($user, $date, PayAuditInputType::DayStatus, 'day_off');
        }

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-04', 'RSRV'));
        $this->assertSame(['needs_evidence', null, null], $this->cell($report, '2026-11-04', 'OTRSRV'));
        $this->assertStringContainsString('State whether you performed it', (string) collect($report['table']['days'])->firstWhere('date', '2026-11-04')['cells']['OTRSRV']['reason']);
        $this->assertSame('needs_evidence', $this->cell($report, '2026-11-04', 'DOFF')[0]);
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-05', 'DHD'));
        $this->assertSame(['needs_evidence', null, null], $this->cell($report, '2026-11-05', 'OTDUTY'));
        $this->assertStringContainsString('Record when you reported and were released', (string) collect($report['table']['days'])->firstWhere('date', '2026-11-05')['cells']['OTDUTY']['reason']);
        $this->assertSame(['known', 0, 'No reserve in your saved schedule for this day.'], $this->cell($report, '2026-11-06', 'REG'));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-06', 'DOFF'));
        $this->assertSame('unknown', $this->cell($report, '2026-11-07', 'REG')[0]);
    }

    public function test_each_recorded_one_in_seven_beyond_three_in_a_contract_month_earns_four_pch_toward_the_guarantee(): void
    {
        $user = User::factory()->create();

        for ($day = 1; $day <= 30; $day++) {
            $this->state($user, sprintf('2026-11-%02d', $day), PayAuditInputType::DayStatus, 'day_off');
        }

        foreach (['2026-10-28', '2026-11-03', '2026-11-10', '2026-11-17', '2026-11-24'] as $date) {
            $this->state($user, $date, PayAuditInputType::OneInSeven, 'assigned');
        }

        $report = $this->build($user, self::MONTH);

        $this->assertSame(['known', 0], array_slice($this->cell($report, '2026-11-03', '1N7'), 0, 2));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-24', '1N7'), 0, 2));
        $this->assertSame(['known', 14400], [$report['table']['totals']['1N7']['state'], $report['table']['totals']['1N7']['value']]);
        $this->assertSame(['known', 14400], [$report['bid_months'][0]['items']['CRTMBG']['state'], $report['bid_months'][0]['items']['CRTMBG']['value']]);

        app(RecordPayAuditDay::class)->handle($user, '2026-11-10', PayAuditInputType::OneInSeven, ['value' => 'not_assigned', 'source' => 'Crew scheduling', 'reason' => 'Moved before it began'], RecordPayAuditDay::activeId($user, '2026-11-10', PayAuditInputType::OneInSeven));

        $this->assertSame(['known', 0], array_slice($this->cell($this->build($user, self::MONTH), '2026-11-24', '1N7'), 0, 2));
    }

    public function test_a_day_statement_must_be_a_past_day_with_a_valid_answer_and_rejects_a_stale_form(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'day_off', 'source' => 'Scheduling Portal', 'reason' => 'Day off'];

        $this->assertValidationError(fn () => $record->handle($user, '2026-12-05', PayAuditInputType::DayStatus, $input, null), 'date');
        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::DayStatus, [...$input, 'value' => 'assigned'], null), 'value');

        $record->handle($user, '2026-11-02', PayAuditInputType::DayStatus, $input, null);
        $this->assertValidationError(fn () => $record->handle($user, '2026-11-02', PayAuditInputType::DayStatus, $input, null), 'review');

        $this->expectException(NotFoundHttpException::class);
        $record->handle($user, '2026-11-02', PayAuditInputType::Inclusion, $input, null);
    }

    public function test_the_page_asks_for_a_day_first_and_a_saved_run_names_a_later_day_statement(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->call('startDayReview', 'one_in_seven')
            ->assertHasErrors(['dayDate'])
            ->assertSet('reviewDate', null);

        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(self::MONTH));
        $this->state($user, '2026-11-20', PayAuditInputType::OneInSeven, 'assigned');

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

    private function state(User $user, string $date, PayAuditInputType $type, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, $type, ['value' => $value, 'source' => 'Scheduling Portal', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, $type));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function leg(User $user, string $date, string $duration, array $attributes = []): PilotFlightLeg
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $duration));

        return PilotFlightLeg::factory()->for($user)->create([
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 01:00:00',
            'scheduled_arrival_at' => sprintf('%s %02d:%02d:00', $date, 1 + $hours, $minutes),
            ...$attributes,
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
