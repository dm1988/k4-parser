<?php

namespace Tests\Feature;

use App\Actions\PayAudit\ResolvePayAuditSelection;
use App\Livewire\PayAudit;
use App\Models\CompensationPeriod;
use App\Models\LogbookEntry;
use App\Models\PayCalendar;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleTrip;
use App\Models\User;
use App\Services\PayAudit\ConfirmedFlightAdapter;
use App\Services\PayAudit\PayAuditReportBuilder;
use App\Services\PayAudit\PayAuditSelection;
use App\Services\PayAudit\PayPeriodCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PayAuditReadsTest extends TestCase
{
    use RefreshDatabase;

    /** Exact dates across two contract Months, so the audit covers three ranges. */
    private const ACROSS_MONTHS = ['mode' => 'exact_dates', 'from' => '2026-10-25', 'to' => '2026-11-05', 'cutoff' => '2026-11-05'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 12:00:00');
        config(['features.pilot_schedule.for_all_users' => true, 'features.pay_audit.for_all_users' => true]);
        CompensationPeriod::factory()->for(PayCalendar::factory()->create(['year' => 2026]), 'calendar')->published()
            ->create(['label' => '2026-11', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
    }

    public function test_opening_and_cancelling_a_review_do_not_rebuild_the_report(): void
    {
        $user = User::factory()->create();
        $entry = $this->flight($user, '2026-11-06');
        $page = Livewire::actingAs($user)->withQueryParams(['mode' => 'payroll_month', 'month' => '2026-11'])->test(PayAudit::class)
            ->assertSeeHtml('wire:show="reviewEntry === \''.$entry->public_id.'\'"');

        $this->assertSame(0, $this->logbookReads(fn () => $page->call('startReview', $entry->public_id, 'inclusion')->assertSet('reviewEntry', $entry->public_id)));
        $this->assertSame(0, $this->logbookReads(fn () => $page->call('cancelReview')->assertSet('reviewEntry', null)));

        $page->call('startReview', $entry->public_id, 'inclusion')->call('submitReview')->assertHasErrors('reviewSource');
        $this->assertGreaterThan(0, $this->logbookReads(fn () => $page->call('startReview', $entry->public_id, 'inclusion')->assertHasNoErrors()));

        $this->assertGreaterThan(0, $this->logbookReads(fn () => $page->set('reviewSource', 'Company roster')->call('submitReview')->assertHasNoErrors()->assertSet('reviewEntry', null)));
        $page->assertSee('You confirmed this as Kalitta flying. Source: Company roster');
    }

    public function test_the_selection_and_its_contract_months_share_one_read_of_logbook_and_schedule_records(): void
    {
        $user = User::factory()->create();
        $trip = ScheduleTrip::factory()->for($user)->create(['starts_on' => '2026-10-31', 'ends_on' => '2026-11-02']);
        $lastOfOctober = $this->flight($user, '2026-10-31', $trip);
        $tripEnd = $this->flight($user, '2026-11-02', $trip);
        $octoberOnly = $this->flight($user, '2026-10-10');
        $laterTrip = ScheduleTrip::factory()->for($user)->create(['starts_on' => '2026-11-05', 'ends_on' => '2026-11-07']);
        $selectionEnd = $this->flight($user, '2026-11-05', $laterTrip);
        $tripContext = $this->flight($user, '2026-11-07', $laterTrip);
        $novemberLeg = PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-11-20', 'scheduled_departure_at' => '2026-11-20 10:00:00', 'scheduled_arrival_at' => '2026-11-20 14:00:00']);
        $reserve = ScheduleActivity::factory()->for($user)->allDayReserve('2026-10-28')->create();
        $selection = app(ResolvePayAuditSelection::class)->handle(self::ACROSS_MONTHS);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $report = app(PayAuditReportBuilder::class)->build($user, $selection);
        $queries = array_column(DB::getQueryLog(), 'query');

        $this->assertCount(2, preg_grep('/from "logbook_entry_revisions"/', $queries), 'Dated revisions and their trips are read once.');
        $this->assertCount(1, preg_grep('/from "pilot_flight_legs" where .*"scheduled_departure_at"/', $queries));
        $this->assertCount(1, preg_grep('/from "schedule_activities"/', $queries));

        $this->assertSame(
            [$lastOfOctober->public_id => 'in_range', $tripEnd->public_id => 'in_range', $selectionEnd->public_id => 'in_range', $tripContext->public_id => 'context'],
            array_column($report['activities'], 'scope', 'entry_public_id'),
        );
        $this->assertSame($this->ownRead($user, $selection), $report['activities'], 'Sharing the read changes nothing in the selection.');
        $this->assertSame([], $report['scheduled']);
        $this->assertSame([$reserve->id], array_keys($report['dependencies']['reserve']));
        $this->assertEqualsCanonicalizing(
            [$lastOfOctober->id, $tripEnd->id, $octoberOnly->id, $selectionEnd->id, $tripContext->id],
            array_keys($report['dependencies']['revisions']),
            'Each contract Month still sees its own flights.',
        );
        $this->assertArrayHasKey($novemberLeg->id, $report['dependencies']['legs']);
    }

    /**
     * The selection's activities when it reads its own records instead of sharing them.
     *
     * @return list<array<string, mixed>>
     */
    private function ownRead(User $user, PayAuditSelection $selection): array
    {
        $nearby = app(PayPeriodCatalog::class)->overlapping($selection->context, $selection->startsOn->subDays(62), $selection->endsOn->addDays(62));

        return app(ConfirmedFlightAdapter::class)->activities($user, $selection, $nearby, $user->payAuditInputs()->active()->get());
    }

    private function logbookReads(callable $action): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();

        return count(preg_grep('/logbook_entry_revisions/', array_column(DB::getQueryLog(), 'query')));
    }

    private function flight(User $user, string $date, ?ScheduleTrip $trip = null): LogbookEntry
    {
        $leg = $trip === null ? null : PilotFlightLeg::factory()->for($user)->create([
            'schedule_trip_id' => $trip->id,
            'service_date' => $date,
            'scheduled_departure_at' => $date.' 10:00:00',
            'scheduled_arrival_at' => $date.' 13:00:00',
        ]);

        return LogbookEntry::factory()->for($user)->confirmed([
            'out_at' => $date.' 10:00:00',
            'in_at' => $date.' 13:00:00',
            'total_seconds' => null,
        ])->create(['flight_date' => $date, 'pilot_flight_leg_id' => $leg?->id]);
    }
}
