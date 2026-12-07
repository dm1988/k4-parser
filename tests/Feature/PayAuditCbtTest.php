<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\PayCalendar;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayRuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditCbtTest extends TestCase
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

    public function test_completed_cq_cbt_is_paid_in_addition_to_monthly_pay_and_a_tested_course_counts_toward_it(): void
    {
        $user = User::factory()->create();
        $this->state($user, '2026-11-03', 'special_test');
        $this->state($user, '2026-11-04', 'none');
        $this->state(User::factory()->create(), '2026-11-05', 'cq_complete');

        Livewire::actingAs($user)->withQueryParams(self::WEEK)->test(PayAudit::class)
            ->set('dayDate', '2026-11-02')
            ->call('startDayReview', 'cbt_status')
            ->set('reviewValue', 'cq_complete')
            ->set('reviewSource', 'Training records')
            ->set('reviewReason', 'Annual CQ modules')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSeeText('Completed all CQ CBT examinations');

        $report = $this->build($user, self::WEEK);

        $this->assertSame(['known', 14400], array_slice($this->cell($report, '2026-11-02', 'CBT'), 0, 2));
        $this->assertStringContainsString('read as paid in addition to Monthly Pay', (string) $this->cell($report, '2026-11-02', 'CBT')[2]);
        $this->assertSame(['known', 3600, null], $this->cell($report, '2026-11-03', 'CBT'));
        $this->assertSame(['known', 0, null], $this->cell($report, '2026-11-04', 'CBT'));
        $this->assertSame('unknown', $this->cell($report, '2026-11-05', 'CBT')[0]);

        $cbt = collect($report['components'])->where('code', 'CBT')->keyBy('date');
        $this->assertSame([PayRuleCatalog::CBT, false], [$cbt['2026-11-02']['rule_id'], $cbt['2026-11-02']['toward_guarantee']]);
        $this->assertTrue($cbt['2026-11-03']['toward_guarantee']);

        for ($day = 1; $day <= 30; $day++) {
            if (! in_array($day, [2, 3, 4], true)) {
                $this->state($user, sprintf('2026-11-%02d', $day), 'none');
            }
        }

        $month = $this->build($user, self::MONTH);

        $this->assertSame(['known', 18000], [$month['table']['totals']['CBT']['state'], $month['table']['totals']['CBT']['value']]);
        $this->assertSame(['known', 3600], [$month['bid_months'][0]['items']['CRTMBG']['state'], $month['bid_months'][0]['items']['CRTMBG']['value']]);
    }

    public function test_a_cbt_statement_rejects_another_answer_and_a_stale_form(): void
    {
        $user = User::factory()->create();
        $record = app(RecordPayAuditDay::class);
        $input = ['value' => 'cq_complete', 'source' => 'Training records', 'reason' => 'Annual CQ modules'];

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::CbtStatus, [...$input, 'value' => 'training'], null);
            $this->fail('Expected a validation error on value.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('value', $exception->errors());
        }

        $record->handle($user, '2026-11-02', PayAuditInputType::CbtStatus, $input, null);

        try {
            $record->handle($user, '2026-11-02', PayAuditInputType::CbtStatus, $input, null);
            $this->fail('Expected the stale form to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['This Day\'s Computer Based Training statement changed in another tab. Reload to see it.'], $exception->errors()['review']);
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

    private function state(User $user, string $date, string $value): void
    {
        app(RecordPayAuditDay::class)->handle($user, $date, PayAuditInputType::CbtStatus, ['value' => $value, 'source' => 'Training records', 'reason' => 'Recorded for the audit'], RecordPayAuditDay::activeId($user, $date, PayAuditInputType::CbtStatus));
    }
}
