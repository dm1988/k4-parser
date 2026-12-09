<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditDay;
use App\Enums\PayAuditInputType;
use App\Enums\PayAuditTaskStatus;
use App\Livewire\Logbook;
use App\Livewire\PayAudit;
use App\Livewire\PilotSchedule;
use App\Models\CompensationPeriod;
use App\Models\Fleet;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Models\User;
use App\View\Models\PayAuditReportViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditPreparationTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIT = ['mode' => 'exact_dates', 'from' => '2026-12-01', 'to' => '2026-12-10', 'cutoff' => '2026-12-05'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
    }

    public function test_preparation_comes_first_and_the_daily_table_opens_only_on_request(): void
    {
        $user = User::factory()->create();

        $this->audit($user)
            ->assertSeeHtmlInOrder(['data-pay-audit-step="profile"', 'data-pay-audit-step="coverage"', 'data-pay-audit-step="actuals"', 'data-pay-audit-step="days"', 'data-pay-audit-step="results"'])
            ->assertDontSeeHtml('id="pay-audit-details"')
            ->toggle('showDetails')
            ->assertSeeHtml('id="pay-audit-details"')
            ->assertSeeHtml('data-pay-audit-table');
    }

    public function test_a_missing_fleet_needs_input_and_points_to_the_profile_for_each_contract_month(): void
    {
        $user = User::factory()->crewBidsAccess()->create(['fleet_id' => null]);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'fleet')['status'] === PayAuditTaskStatus::NeedsInput
                && $this->task($preparation, 'award-2026-12')['status'] === PayAuditTaskStatus::NeedsInput
                && $this->task($preparation, 'award-2026-12')['action']['href'] === route('profile.edit').'#k4-bids-preferences')
            ->assertSee('Your profile has no fleet.');
    }

    public function test_a_fleet_set_in_the_profile_completes_its_task(): void
    {
        $user = User::factory()->create(['fleet_id' => Fleet::factory()->create(['code' => '744'])->id]);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'fleet')['status'] === PayAuditTaskStatus::Complete);
    }

    public function test_days_no_imported_schedule_covers_are_listed_as_gaps_and_never_as_days_off(): void
    {
        $user = User::factory()->create();
        ScheduleImport::factory()->for($user)->create(['coverage_starts_on' => '2026-12-01', 'coverage_ends_on' => '2026-12-04']);
        ScheduleImport::factory()->for($user)->create(['coverage_starts_on' => '2026-12-07', 'coverage_ends_on' => '2026-12-10']);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'schedule')['status'] === PayAuditTaskStatus::NeedsInput
                && array_column($this->task($preparation, 'schedule')['items'], 'label') === ['2026-12-05 to 2026-12-06'])
            ->assertSee('the day is never treated as a day off');
    }

    public function test_another_pilots_imports_do_not_cover_these_dates(): void
    {
        $user = User::factory()->create();
        ScheduleImport::factory()->create(['coverage_starts_on' => '2026-12-01', 'coverage_ends_on' => '2026-12-10']);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'schedule')['summary'] === 'No imported schedule covers these dates.');
    }

    public function test_partial_payroll_dates_are_explained_against_whole_contract_months(): void
    {
        $user = User::factory()->create();
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-12', 'starts_on' => '2026-11-26', 'ends_on' => '2026-12-25']);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'payroll_month')['status'] === PayAuditTaskStatus::NeedsReview
                && str_contains($this->task($preparation, 'payroll_month')['action']['href'], 'month=2026-12'))
            ->assertSee('guarantees are compared over each whole contract Month');
    }

    public function test_an_ended_flight_without_an_entry_needs_input_and_a_later_flight_is_not_counted_as_missing(): void
    {
        $user = User::factory()->create();
        $ended = PilotFlightLeg::factory()->for($user)->create();
        PilotFlightLeg::factory()->for($user)->create(['flight_number' => '257', 'flight_designator' => 'K4 257', 'service_date' => '2026-12-06', 'scheduled_departure_at' => '2026-12-06 15:00:00', 'scheduled_arrival_at' => '2026-12-06 21:30:00']);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => array_column($this->task($preparation, 'unlogged')['items'], 'key') === ['leg-'.$ended->public_id]
                && $this->task($preparation, 'unlogged')['items'][0]['action']['href'] === route('logbook.entries.create', ['leg' => $ended->public_id, 'audit' => self::AUDIT]))
            ->assertSee('1 flight is after the actuals cutoff and is not counted as missing.');
    }

    public function test_a_draft_needs_confirming_and_continues_with_the_audit_period(): void
    {
        $user = User::factory()->create();
        $draft = LogbookEntry::factory()->for($user)->create(['flight_date' => '2026-12-02']);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'drafts')['status'] === PayAuditTaskStatus::NeedsInput
                && $this->task($preparation, 'drafts')['items'][0]['action']['href'] === route('logbook.entries.show', ['entry' => $draft->public_id, 'audit' => self::AUDIT]));
    }

    public function test_a_confirmed_flight_without_actual_times_needs_block_evidence(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create();
        $entry = LogbookEntry::factory()->for($user)->confirmed(['out_at' => null, 'in_at' => null])->create(['pilot_flight_leg_id' => $leg->id]);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'block')['status'] === PayAuditTaskStatus::NeedsInput)
            ->assertSeeHtml('href="'.e(route('logbook.entries.show', ['entry' => $entry->public_id, 'audit' => self::AUDIT])).'"')
            ->assertSee('Add OUT and IN');
    }

    public function test_a_reserve_day_needs_a_statement_until_one_is_saved_and_stays_complete_on_a_new_visit(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-04')->create();

        $page = $this->audit($user);
        $page->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'reserve_status')['status'] === PayAuditTaskStatus::NeedsInput
            && $this->task($preparation, 'reserve_status')['items'][0]['action']['day'] === ['type' => 'reserve_status', 'date' => '2026-12-04']);
        $page->call('startDayReview', 'reserve_status', '2026-12-04')
            ->set('reviewValue', 'r2')
            ->set('reviewSource', 'Scheduling Portal')
            ->call('submitReview')
            ->assertHasNoErrors();

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'reserve_status')['status'] === PayAuditTaskStatus::Complete);
    }

    public function test_reserve_after_the_cutoff_is_not_asked_about_yet(): void
    {
        $user = User::factory()->create();
        ScheduleActivity::factory()->for($user)->allDayReserve('2026-12-07')->create();

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'reserve_status')['status'] === PayAuditTaskStatus::NotApplicable);
    }

    public function test_finished_inputs_still_leave_a_partial_preview_that_is_not_a_complete_gross_pay_audit(): void
    {
        $user = User::factory()->create(['fleet_id' => Fleet::factory()->create()->id]);
        ScheduleImport::factory()->for($user)->create(['coverage_starts_on' => '2026-12-01', 'coverage_ends_on' => '2026-12-10']);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $preparation['open'] === 0)
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => in_array('Gross pay', array_column($report->resultStatus['notCalculated'], 'label'), true))
            ->assertSee('Partial preview')
            ->assertSee('This is still not a complete gross-pay audit');
    }

    public function test_statements_the_schedule_cannot_show_are_asked_for_only_if_they_apply(): void
    {
        $user = User::factory()->create();

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'other_days')['status'] === PayAuditTaskStatus::IfApplicable);

        app(RecordPayAuditDay::class)->handle($user, '2026-12-02', PayAuditInputType::SickStatus, ['value' => 'sick', 'source' => 'Scheduling Portal', 'reason' => 'Called in sick'], null);

        $this->audit($user)
            ->assertViewHas('preparation', fn (array $preparation): bool => $this->task($preparation, 'other_days')['status'] === PayAuditTaskStatus::Complete);
    }

    public function test_the_page_resumes_the_last_selection_when_opened_without_one(): void
    {
        $user = User::factory()->create();
        $this->audit($user);

        Livewire::actingAs($user)->test(PayAudit::class)
            ->assertSet('mode', 'exact_dates')
            ->assertSet('from', '2026-12-01')
            ->assertSet('to', '2026-12-10')
            ->assertSet('cutoff', '2026-12-05');
    }

    public function test_the_schedule_links_its_month_to_the_published_payroll_month(): void
    {
        $user = User::factory()->create();
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-12', 'starts_on' => '2026-11-26', 'ends_on' => '2026-12-25']);

        Livewire::actingAs($user)->withQueryParams(['month' => '2026-12'])->test(PilotSchedule::class)
            ->assertSeeHtml('href="'.e(route('audits.pay', ['mode' => 'payroll_month', 'month' => '2026-12'])).'"');
    }

    public function test_the_schedule_links_an_unpublished_month_as_exact_dates(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->withQueryParams(['month' => '2026-11'])->test(PilotSchedule::class)
            ->assertSeeHtml('href="'.e(route('audits.pay', ['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-30'])).'"');
    }

    public function test_logbook_and_schedule_hide_the_audit_link_from_pilots_without_the_pay_audit(): void
    {
        config(['features.pay_audit.for_all_users' => false]);
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Logbook::class)->assertDontSeeHtml('data-logbook-pay-audit');
        Livewire::actingAs($user)->test(PilotSchedule::class)->assertDontSeeHtml('data-schedule-pay-audit');
        $this->actingAs($user)->get(route('audits.pay'))->assertForbidden();
    }

    private function audit(User $user): Testable
    {
        return Livewire::actingAs($user)->withQueryParams(self::AUDIT)->test(PayAudit::class);
    }

    /**
     * @param  array<string, mixed>  $preparation
     * @return array<string, mixed>
     */
    private function task(array $preparation, string $key): array
    {
        return collect($preparation['steps'])->flatMap(fn (array $step): array => $step['tasks'])->firstWhere('key', $key);
    }
}
