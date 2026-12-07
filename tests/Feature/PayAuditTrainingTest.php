<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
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

class PayAuditTrainingTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-07', 'cutoff' => '2026-11-07'];

    private const MONTH = ['mode' => 'payroll_month', 'month' => '2026-11'];

    private const DAY_OFF_CONDITION = 'Assumes this was not a Scheduled Duty Free Day Off; training on a day off is paid under §5.N.5 and §5.L.2 instead.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_a_stated_training_day_is_four_pch_assuming_fewer_than_sixteen_were_scheduled_in_the_month(): void
    {
        $user = User::factory()->create();
        $this->state($user, '2026-11-03', PayAuditInputType::TrainingStatus, 'training');
        $this->state($user, '2026-11-04', PayAuditInputType::TrainingStatus, 'none');
        $this->state(User::factory()->create(), '2026-11-05', PayAuditInputType::TrainingStatus, 'training');

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-02')
            ->call('startDayReview', 'training_status')
            ->set('reviewValue', 'training')
            ->set('reviewSource', 'Training schedule')
            ->set('reviewReason', 'Simulator recurrent')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('Training Day')
            ->assertSeeText('Not a Training Day');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 14400, 'Assumes fewer than 16 Days of Training were scheduled in 2026-11; you recorded 2. '.self::DAY_OFF_CONDITION], $this->cell($report, '2026-11-02', 'TRNG'));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-03', 'TRNG'), 0, 2));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-04', 'TRNG'));
        $this->assertSame('unknown', $this->cell($report, '2026-11-05', 'TRNG')[0]);

        $training = collect($report['components'])->firstWhere('date', '2026-11-02');
        $this->assertSame(['TRNG', PayRuleCatalog::TRAINING, '1', true], [$training['code'], $training['rule_id'], $training['pay_weight'], $training['toward_guarantee']]);
    }

    public function test_training_counts_toward_the_guarantee_until_sixteen_days_in_a_contract_month_switch_to_monthly_guarantee(): void
    {
        $user = User::factory()->create();

        for ($day = 1; $day <= 30; $day++) {
            $this->state($user, sprintf('2026-11-%02d', $day), PayAuditInputType::TrainingStatus, $day <= 15 ? 'training' : 'none');
        }

        $items = $this->build($user, self::MONTH)['bid_months'][0]['items'];
        $this->assertSame(['known', 15 * 14400], [$items['CRTMBG']['state'], $items['CRTMBG']['value']]);

        $this->state($user, '2026-11-16', PayAuditInputType::TrainingStatus, 'training');
        $report = $this->build($user, self::MONTH);

        $this->assertSame(['unsupported', null, null], $this->cell($report, '2026-11-01', 'TRNG'));
        $this->assertStringContainsString('§5.N.3', $this->reason($report, '2026-11-01', 'TRNG'));
        $this->assertSame(['needs_evidence', 0], [$report['bid_months'][0]['items']['CRTMBG']['state'], $report['bid_months'][0]['items']['CRTMBG']['known_subtotal']]);
    }

    public function test_training_on_a_stated_day_off_is_day_off_duty_and_on_a_day_with_other_duty_is_not_credited(): void
    {
        $user = User::factory()->create();
        $this->flown($user, '2026-11-02');
        $this->state($user, '2026-11-03', PayAuditInputType::VacationStatus, 'vacation');
        $this->state($user, '2026-11-04', PayAuditInputType::DayStatus, 'day_off');
        $this->state($user, '2026-11-05', PayAuditInputType::DayStatus, 'work_day');

        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'] as $date) {
            $this->state($user, $date, PayAuditInputType::TrainingStatus, 'training');
        }

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['needs_evidence', null, null], $this->cell($report, '2026-11-02', 'TRNG'));
        $this->assertSame(['known', 3600], array_slice($this->cell($report, '2026-11-02', 'BLKCR'), 0, 2));
        $this->assertSame('needs_evidence', $this->cell($report, '2026-11-03', 'TRNG')[0]);
        $this->assertSame('needs_evidence', $this->cell($report, '2026-11-03', 'VAC')[0]);
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-04', 'TRNG'));
        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-04', 'OTDUTY'), 0, 2));
        $this->assertStringContainsString('Reads §5.N.5', (string) $this->cell($report, '2026-11-04', 'OTDUTY')[2]);
        $this->assertFalse(collect($report['components'])->firstWhere('date', '2026-11-04')['toward_guarantee']);
        $this->assertSame(['known', 14400, 'Assumes fewer than 16 Days of Training were scheduled in 2026-11; you recorded 4.'], $this->cell($report, '2026-11-05', 'TRNG'));
    }

    public function test_a_training_statement_rejects_another_answer_and_a_stale_form(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'training', 'source' => 'Training schedule', 'reason' => 'Ground school'];

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::TrainingStatus, [...$input, 'value' => 'vacation'], null);
            $this->fail('Expected a validation error on value.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('value', $exception->errors());
        }

        $record->handle($user, '2026-11-02', PayAuditInputType::TrainingStatus, $input, null);

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::TrainingStatus, $input, null);
            $this->fail('Expected the stale form to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['This Day\'s training statement changed in another tab. Reload to see it.'], $exception->errors()['review']);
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
