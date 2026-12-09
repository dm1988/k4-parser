<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Actions\PayAudit\SavePayAuditRun;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\View\Models\PayAuditReportViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditResultsTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIT = ['mode' => 'exact_dates', 'from' => '2026-12-01', 'to' => '2026-12-07', 'cutoff' => '2026-12-05'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
    }

    public function test_flight_credit_that_assumes_a_work_day_is_conditional_until_the_day_is_stated(): void
    {
        $user = User::factory()->create();
        $this->linkedFlight($user);

        $this->audit($user)
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => $this->line($report, 'conditional', 'BLKCR') !== null
                && str_contains((string) $this->line($report, 'conditional', 'BLKCR')['note'], 'Assumes this was not a Scheduled Duty Free Day Off')
                && $this->line($report, 'calculated', 'BLKCR') === null
                && $this->category($report, 'credits') === 'Calculated with assumptions');

        app(RecordPayAuditDay::class)->handle($user, '2026-12-03', PayAuditInputType::DayStatus, ['value' => 'work_day', 'source' => 'Scheduling Portal'], null);

        $this->audit($user)
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => $this->line($report, 'calculated', 'BLKCR')['cell']['clock'] === '6:36'
                && $this->line($report, 'conditional', 'BLKCR') === null
                && $this->category($report, 'credits') === 'Calculated');
    }

    public function test_a_flight_without_actual_times_is_missing_information_and_never_a_calculated_result(): void
    {
        $user = User::factory()->create();
        $this->linkedFlight($user, ['out_at' => null, 'in_at' => null, 'total_seconds' => null]);

        $this->audit($user)
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => $this->line($report, 'missing', 'BLKCR') !== null
                && $this->line($report, 'calculated', 'BLKCR') === null
                && $this->category($report, 'credits') === 'Waiting on your inputs')
            ->assertSee('Missing information you can supply');
    }

    public function test_known_zero_unknown_and_not_calculated_stay_apart_and_gross_pay_is_never_a_result(): void
    {
        $user = User::factory()->create();
        $this->linkedFlight($user);

        $this->audit($user)
            ->assertViewHas('report', function (PayAuditReportViewModel $report): bool {
                $status = $report->resultStatus;
                $notCalculated = array_column($status['notCalculated'], 'label');

                return in_array('RSRV (so far)', $status['zero'], true)
                    && in_array('Gross pay', $notCalculated, true)
                    && in_array('Per diem', $notCalculated, true)
                    && in_array('Credit Hours Due', $notCalculated, true)
                    && array_intersect(['Gross pay', 'Per diem'], array_column([...$status['calculated'], ...$status['conditional']], 'label')) === []
                    && $this->category($report, 'per_diem') === 'Not calculated';
            });
    }

    public function test_the_results_drop_the_stale_panel_and_keep_internal_labels_in_technical_details(): void
    {
        $user = User::factory()->create();
        $this->linkedFlight($user);

        $this->audit($user)->set('showDetails', true)
            ->assertDontSee('What is not calculated')
            ->assertDontSee('Not recorded yet')
            ->assertDontSee('checkpoint')
            ->assertSeeHtml('data-pay-audit-technical')
            ->assertSeeHtmlInOrder(['data-pay-audit-status', 'data-pay-audit-technical', 'data-pay-audit-versions'])
            ->assertSee('No value on this page is a payable total.')
            ->assertSee('Your bid award is read from K4 Bids, which this account cannot open.');
    }

    public function test_a_run_saved_with_internal_labels_reads_without_them(): void
    {
        $user = User::factory()->create();
        $this->linkedFlight($user);
        $run = app(SavePayAuditRun::class)->handle($user, app(ResolvePayAuditSelection::class)->handle(self::AUDIT));
        $payload = $run->payload;
        $payload['rules']['rules'][0]['note'] = '§6 has not been fully reviewed. Arrives with checkpoint 4.';
        $payload['table']['header']['gross']['reason'] = 'Not calculated yet. Needs credits, guarantees, premiums and dated pay rates (checkpoint 4).';
        $run->forceFill(['payload' => $payload])->save();

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertDontSee('checkpoint')
            ->assertSee('§6 has not been fully reviewed, so it is not calculated yet.')
            ->assertSee('Not calculated yet. Needs credits, guarantees, premiums and dated pay rates.');
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function linkedFlight(User $user, array $facts = []): LogbookEntry
    {
        $leg = PilotFlightLeg::factory()->for($user)->create();

        return LogbookEntry::factory()->for($user)->confirmed($facts)->create(['pilot_flight_leg_id' => $leg->id]);
    }

    private function audit(User $user): Testable
    {
        return Livewire::actingAs($user)->withQueryParams(self::AUDIT)->test(PayAudit::class);
    }

    /**
     * @return ?array<string, mixed>
     */
    private function line(PayAuditReportViewModel $report, string $group, string $key): ?array
    {
        return collect($report->resultStatus[$group])->firstWhere('key', $key);
    }

    private function category(PayAuditReportViewModel $report, string $key): ?string
    {
        return collect($report->categories)->firstWhere('key', $key)['status'] ?? null;
    }
}
