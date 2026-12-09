<?php

namespace Tests\Feature;

use App\Actions\PayAudit\RecordPayAuditInput;
use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Enums\LogbookEntryKind;
use App\Enums\PayAuditInputType;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use App\Models\PayAuditInput;
use App\Models\PayAuditRun;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleTrip;
use App\Models\User;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\View\Models\PayAuditReportViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayAuditTest extends TestCase
{
    use RefreshDatabase;

    private PayCalendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        $this->calendar = PayCalendar::factory()->create(['year' => 2026]);
        $this->month('2026-11', '2026-11-01', '2026-11-30');
        $this->month('2026-12', '2026-12-01', '2026-12-31');
    }

    public function test_a_payroll_month_counts_actual_block_of_included_confirmed_flights_and_keeps_missing_inputs_visible(): void
    {
        $user = User::factory()->create();
        $linked = $this->flight($user, '2026-11-05', '10:00', '12:00', ['total_seconds' => 7260], linked: true);
        $unlinked = $this->flight($user, '2026-11-06', '10:00', '13:00');
        $otherOwnersLeg = $this->flight($user, '2026-11-06', '15:00', '16:00', attributes: ['pilot_flight_leg_id' => PilotFlightLeg::factory()->create()->id]);
        $untimed = $this->flight($user, '2026-11-07', null, null, ['total_seconds' => 3600], linked: true);
        $amending = $this->flight($user, '2026-11-08', '08:00', '09:30', linked: true, attributes: ['draft' => ['total' => '9:00']]);
        $simulator = LogbookEntry::factory()->for($user)->confirmed(['out_at' => null, 'in_at' => null, 'total_seconds' => 14400])->create(['kind' => LogbookEntryKind::Simulator, 'flight_date' => '2026-11-09']);
        LogbookEntry::factory()->for($user)->create(['flight_date' => '2026-11-10', 'draft' => ['total' => '5:00']]);
        $this->flight(User::factory()->create(), '2026-11-11', '10:00', '20:00', linked: true);
        $this->flight($user, '2026-10-31', '10:00', '20:00', linked: true);

        Livewire::actingAs($user)->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-11'])->test(PayAudit::class)->set('showDetails', true)
            ->assertHasNoErrors()
            ->assertViewHas('report', function (PayAuditReportViewModel $report) use ($linked, $unlinked, $otherOwnersLeg, $untimed, $amending, $simulator): bool {
                $this->assertSame(['2026-11 payroll month', '2026-11-01 to 2026-11-30 (UTC) · Actuals through 2026-11-30'], [$report->title, $report->periodLabel]);
                $this->assertSame(['3:30', '3.50'], [$report->subtotalClock, $report->subtotalDecimal]);
                $this->assertSame(['included' => 3, 'needs_review' => 2, 'excluded' => 0, 'separate_rule' => 1, 'needs_block' => 1, 'prospective' => 0, 'context' => 0], $report->counts);
                $this->assertSame([$linked->public_id, $untimed->public_id, $amending->public_id], array_column($report->groups['included'], 'entryPublicId'));
                $this->assertSame([$unlinked->public_id, $otherOwnersLeg->public_id], array_column($report->groups['needs_review'], 'entryPublicId'));
                $this->assertSame([$simulator->public_id], array_column($report->groups['other'], 'entryPublicId'));
                [$timed, $missing, $amended] = $report->groups['included'];
                $this->assertSame('Logbook total 2:01 differs from OUT–IN by 0:01. OUT–IN is used.', $timed['totalNote']);
                $this->assertSame([null, true], [$missing['block'], $missing['canConfirmBlock']]);
                $this->assertSame(['1:30', true, 1], [$amended['block'], $amended['amending'], $amended['revision']]);
                $this->assertSame(['credits', 'reserve', 'training', 'sick', 'cbt', 'vacation', 'guarantees', 'premiums', 'surface_deadhead', 'protections', 'per_diem', 'banks', 'gross'], array_column($report->coverage, 'key'));

                return true;
            })
            ->assertSeeText('Block unknown')
            ->assertSeeHtml('data-pay-audit-result="gross"');
    }

    public function test_exact_dates_matching_a_published_month_select_the_same_flights_and_part_of_a_month_is_partial(): void
    {
        $user = User::factory()->create();
        $this->flight($user, '2026-11-01', '00:30', '02:00', linked: true);
        $this->flight($user, '2026-11-15', '10:00', '12:00', linked: true);
        $this->flight($user, '2026-11-30', '23:00', '23:45', linked: true);
        $builder = app(PayAuditReportBuilder::class);
        $resolve = app(ResolvePayAuditSelection::class);

        $month = $builder->build($user, $resolve->handle(['mode' => 'payroll_month', 'month' => '2026-11']));
        $exact = $builder->build($user, $resolve->handle(['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-30']));
        $partial = PayAuditReportViewModel::make($builder->build($user, $resolve->handle(['mode' => 'exact_dates', 'from' => '2026-11-10', 'to' => '2026-11-20'])));

        $this->assertSame($month['activities'], $exact['activities']);
        $this->assertSame($month['summary'], $exact['summary']);
        $this->assertFalse($exact['selection']['partial']);
        $this->assertSame(['Exact dates · partial month', '2:00'], [$partial->title, $partial->subtotalClock]);
        $this->assertSame('conditional', $partial->coverage[0]['state']);
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidSelections(): array
    {
        return [
            'unpublished month' => [['mode' => 'payroll_month', 'month' => '2026-09'], 'month', 'That payroll month is not published. Choose another month, or use exact dates.'],
            'inverted dates' => [['mode' => 'exact_dates', 'from' => '2026-11-30', 'to' => '2026-11-01'], 'to', 'The last day must be on or after the first day.'],
            'over a year' => [['mode' => 'exact_dates', 'from' => '2025-11-01', 'to' => '2026-11-30'], 'to', 'Choose a range of 366 days or fewer.'],
            'future cutoff' => [['mode' => 'exact_dates', 'from' => '2026-11-01', 'to' => '2026-11-30', 'cutoff' => '2026-12-05'], 'cutoff', 'The actuals cutoff cannot be in the future.'],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('invalidSelections')]
    public function test_invalid_selections_show_a_message_instead_of_a_report(array $query, string $field, string $message): void
    {
        Livewire::actingAs(User::factory()->create())->withQueryParams($query)->test(PayAudit::class)
            ->assertHasErrors([$field => $message])
            ->assertViewHas('report', null);
    }

    public function test_a_trip_crossing_the_month_edge_is_shown_as_context_and_flagged_and_the_cutoff_leaves_later_flights_out(): void
    {
        $user = User::factory()->create();
        $trip = ScheduleTrip::factory()->for($user)->create(['starts_on' => '2026-11-30', 'ends_on' => '2026-12-01']);
        $first = $this->flight($user, '2026-11-30', '22:00', '23:30', linked: true, trip: $trip);
        $next = $this->flight($user, '2026-12-01', '02:00', '04:00', linked: true, trip: $trip);
        $later = $this->flight($user, '2026-11-20', '10:00', '11:00', linked: true);

        $report = app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle(['mode' => 'payroll_month', 'month' => '2026-11', 'cutoff' => '2026-11-15']));
        $activities = collect($report['activities'])->keyBy('entry_public_id');

        $this->assertSame(['in_range', 'conditional', false], [$activities[$first->public_id]['scope'], $activities[$first->public_id]['attribution'], $activities[$first->public_id]['completed']]);
        $this->assertSame('context', $activities[$next->public_id]['scope']);
        $this->assertFalse($activities[$later->public_id]['completed']);
        $this->assertSame([0, 2, 1], [$report['summary']['completed_block_seconds'], $report['summary']['counts']['prospective'], $report['summary']['counts']['context']]);
    }

    public function test_pilots_confirm_an_unlinked_flight_and_a_form_opened_before_another_change_is_rejected(): void
    {
        $user = User::factory()->create();
        $entry = $this->flight($user, '2026-11-06', '10:00', '13:00');
        $query = ['mode' => 'payroll_month', 'month' => '2026-11'];
        $staleTab = Livewire::actingAs($user)->withQueryParams($query)->test(PayAudit::class)->call('startReview', $entry->public_id, 'inclusion');

        Livewire::actingAs($user)->withQueryParams($query)->test(PayAudit::class)
            ->call('startReview', $entry->public_id, 'inclusion')
            ->call('submitReview')
            ->assertHasErrors(['reviewSource' => 'Name the source, such as your roster or the company schedule.'])
            ->assertHasNoErrors('reviewReason')
            ->set('reviewSource', 'Company roster')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSet('reviewEntry', null)
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => $report->subtotalClock === '3:00' && $report->groups['included'][0]['inclusionReason'] === 'You confirmed this as Kalitta flying. Source: Company roster');

        $staleTab->set('reviewValue', 'exclude')->set('reviewSource', 'Roster')->set('reviewReason', 'Personal flight')->call('submitReview')
            ->assertHasErrors(['review' => 'This flight\'s audit confirmation changed in another tab. Reload to see it.']);

        $input = PayAuditInput::query()->sole();
        $this->assertSame(['include', $entry->current_revision_id, 'Company roster'], [$input->value, $input->logbook_entry_revision_id, $input->source]);
    }

    public function test_an_excluded_flight_without_a_note_keeps_its_source_and_reopens_with_the_saved_answer(): void
    {
        $user = User::factory()->create();
        $entry = $this->flight($user, '2026-11-06', '10:00', '13:00');

        Livewire::actingAs($user)->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-11'])->test(PayAudit::class)
            ->call('startReview', $entry->public_id, 'inclusion')
            ->set('reviewValue', 'exclude')
            ->assertSee('Other employer')
            ->set('reviewSource', 'Company roster')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->assertSee('You excluded this flight. Source: Company roster')
            ->call('startReview', $entry->public_id, 'inclusion')
            ->assertSet('reviewValue', 'exclude')
            ->assertSet('reviewSource', 'Company roster');
    }

    public function test_a_daily_table_statement_prefills_the_date_and_reuses_the_saved_answer(): void
    {
        Livewire::actingAs(User::factory()->create())->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-12'])->test(PayAudit::class)->set('showDetails', true)
            ->assertSeeHtml('data-day-statement-date="2026-12-03"')
            ->assertDontSeeHtml('data-day-statement-date="2026-12-05"')
            ->call('startDayReview', 'day_status', '2026-12-03')
            ->assertSet('dayDate', '2026-12-03')
            ->set('reviewValue', 'day_off')
            ->set('reviewSource', 'Scheduling Portal')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->call('startDayReview', 'day_status', '2026-12-03')
            ->assertSet('reviewValue', 'day_off')
            ->assertSet('reviewSource', 'Scheduling Portal');
    }

    public function test_a_deadhead_confirmation_reuses_its_answer_and_source_for_the_same_leg_revision(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->deadhead()->create();

        $component = Livewire::actingAs($user)->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-12'])->test(PayAudit::class)
            ->call('startDeadheadReview', $leg->public_id)
            ->set('reviewValue', 'passenger')
            ->set('reviewSource', 'Travel itinerary')
            ->call('submitReview')
            ->assertHasNoErrors()
            ->call('startDeadheadReview', $leg->public_id)
            ->assertSet('reviewValue', 'passenger')
            ->assertSet('reviewSource', 'Travel itinerary');

        $leg->increment('revision');

        $component->call('startDeadheadReview', $leg->public_id)
            ->assertSet('reviewValue', '')
            ->assertSet('reviewSource', '');
    }

    public function test_a_reported_total_counts_only_for_the_revision_the_pilot_confirmed(): void
    {
        $user = User::factory()->create();
        $untimed = $this->flight($user, '2026-11-07', null, null, ['total_seconds' => 3600], linked: true);
        $timed = $this->flight($user, '2026-11-08', '10:00', '11:00', linked: true);
        $record = app(RecordPayAuditInput::class);
        $evidence = ['value' => 'reported_total', 'source' => 'ACARS printout', 'reason' => 'Block from the company record'];

        $record->handle($user, $untimed->public_id, PayAuditInputType::BlockBasis, $evidence, null);

        $this->assertSame(['reviewed_total', 3600], $this->blockOf($user, $untimed));

        $this->amend($untimed, ['out_at' => null, 'in_at' => null, 'total_seconds' => 4200]);

        $this->assertSame([null, null], $this->blockOf($user, $untimed));

        try {
            $record->handle($user, $timed->public_id, PayAuditInputType::BlockBasis, $evidence, null);
            $this->fail('A flight with OUT and IN times cannot use its reported total.');
        } catch (ValidationException $exception) {
            $this->assertSame(['review' => ['Only an entry with a reported total and no OUT and IN times needs this confirmation.']], $exception->errors());
        }
    }

    public function test_a_saved_run_is_idempotent_and_stays_as_saved_after_the_logbook_changes(): void
    {
        $user = User::factory()->create();
        $entry = $this->flight($user, '2026-11-05', '10:00', '12:00', linked: true);
        $component = Livewire::actingAs($user)->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-11'])->test(PayAudit::class);

        $component->call('saveRun');
        $component->call('saveRun');
        $run = PayAuditRun::query()->sole();
        $component->assertRedirect(route('audits.pay.runs.show', $run));

        $this->actingAs($user)->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('changes', [])
            ->assertDontSee('data-pay-audit-stale', false);

        $this->amend($entry, ['out_at' => '2026-11-05 10:00:00', 'in_at' => '2026-11-05 13:00:00']);

        $this->get(route('audits.pay.runs.show', $run))
            ->assertOk()
            ->assertViewHas('report', fn (PayAuditReportViewModel $report): bool => $report->subtotalClock === '2:00')
            ->assertViewHas('changes', ['1 logbook entry was amended.'])
            ->assertSee('href="'.e(route('audits.pay', ['mode' => 'payroll_month', 'month' => '2026-11', 'cutoff' => '2026-11-30'])).'"', false);

        $this->actingAs(User::factory()->create())->get(route('audits.pay.runs.show', $run))->assertNotFound();
    }

    public function test_deleting_an_account_removes_its_saved_runs_and_confirmations(): void
    {
        $user = User::factory()->create();
        PayAuditRun::factory()->for($user)->create();
        PayAuditInput::factory()->create(['logbook_entry_id' => $this->flight($user, '2026-11-06', '10:00', '13:00')->id]);

        $user->delete();

        $this->assertDatabaseCount('pay_audit_runs', 0);
        $this->assertDatabaseCount('pay_audit_inputs', 0);
    }

    public function test_the_pay_audit_requires_sign_in_the_feature_and_the_cohort_and_appears_as_a_report_tab(): void
    {
        $this->get(route('audits.pay'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('reports.flight-time'))->assertSee('data-report-tab="pay-audit"', false);
        $this->get(route('audits.pay'))->assertOk()->assertSee('data-report-tab="pay-audit" aria-current="page"', false);

        config(['features.pay_audit.for_all_users' => false]);
        $this->get(route('audits.pay'))->assertForbidden();
        $this->get(route('reports.flight-time'))->assertDontSee('data-report-tab="pay-audit"', false);

        config(['features.pay_audit.enabled' => false]);
        $this->get(route('audits.pay'))->assertNotFound();
    }

    private function month(string $label, string $startsOn, string $endsOn): void
    {
        CompensationPeriod::factory()->for($this->calendar, 'calendar')->published()->create(['label' => $label, 'starts_on' => $startsOn, 'ends_on' => $endsOn]);
    }

    /**
     * A confirmed flight with UTC OUT and IN on its flight date, optionally linked to a schedule leg.
     *
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $attributes
     */
    private function flight(User $user, string $date, ?string $out, ?string $in, array $facts = [], bool $linked = false, ?ScheduleTrip $trip = null, array $attributes = []): LogbookEntry
    {
        if ($linked) {
            $attributes['pilot_flight_leg_id'] = PilotFlightLeg::factory()->for($user)->create(['service_date' => $date, 'schedule_trip_id' => $trip?->id])->id;
        }

        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $out === null ? null : $date.' '.$out.':00',
            'in_at' => $in === null ? null : $date.' '.$in.':00',
            'total_seconds' => null,
            ...$facts,
        ])->create(['flight_date' => $date, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function amend(LogbookEntry $entry, array $facts): void
    {
        $revision = LogbookEntryRevision::factory()->for($entry, 'entry')->create(['number' => 2, 'kind' => $entry->kind, 'flight_date' => $entry->flight_date, ...$facts]);
        $entry->forceFill(['current_revision_id' => $revision->id])->save();
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    private function blockOf(User $user, LogbookEntry $entry): array
    {
        $report = app(PayAuditReportBuilder::class)->build($user, app(ResolvePayAuditSelection::class)->handle(['mode' => 'payroll_month', 'month' => '2026-11']));
        $activity = collect($report['activities'])->firstWhere('entry_public_id', $entry->public_id);

        return [$activity['block_basis'], $activity['block_seconds']];
    }
}
