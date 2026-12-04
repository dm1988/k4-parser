<?php

namespace Tests\Feature;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\View\Models\FlightTimeReportViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FlightTimeReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pilot_schedule.for_all_users' => true]);
    }

    public function test_period_totals_count_current_confirmed_revisions_in_separate_categories(): void
    {
        $user = User::factory()->create();
        $first = $this->confirmed($user, LogbookEntryKind::Flight, '2026-11-01', ['total_seconds' => 7200, 'pic_seconds' => 7200, 'night_seconds' => 1800, 'day_landings' => 1]);
        $last = $this->confirmed($user, LogbookEntryKind::Flight, '2026-11-30', ['total_seconds' => 3600, 'pic_seconds' => 3600, 'day_landings' => 0], ['draft' => ['total' => '9:00']]);
        $untimed = $this->confirmed($user, LogbookEntryKind::Flight, '2026-11-15', ['total_seconds' => null, 'out_at' => null, 'in_at' => null]);
        $simulator = $this->confirmed($user, LogbookEntryKind::Simulator, '2026-11-10', ['total_seconds' => 14400, 'simulated_instrument_seconds' => 3600]);
        $positioning = $this->confirmed($user, LogbookEntryKind::Positioning, '2026-11-11', ['total_seconds' => 10800]);
        $ground = $this->confirmed($user, LogbookEntryKind::Ground, '2026-11-12', ['total_seconds' => 3600]);
        $this->confirmed($user, LogbookEntryKind::Flight, '2026-10-31', ['total_seconds' => 36000]);
        $this->confirmed($user, LogbookEntryKind::Flight, '2026-12-01', ['total_seconds' => 36000]);
        LogbookEntry::factory()->for($user)->create(['flight_date' => '2026-11-20', 'draft' => ['total' => '5:00']]);
        $this->confirmed(User::factory()->create(), LogbookEntryKind::Flight, '2026-11-20', ['total_seconds' => 36000]);

        $response = $this->actingAs($user)->get(route('reports.flight-time', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']));

        $response->assertOk()->assertViewHas('report', function (FlightTimeReportViewModel $report): bool {
            [$flight, $simulator, $nonFlying] = $report->categories;

            $this->assertSame('Nov 1 – Nov 30, 2026', $report->periodLabel);
            $this->assertSame(['flight', 3, 1, '3:00'], [$flight['key'], $flight['entries'], $flight['untimed'], $flight['total']]);
            $this->assertSame([['label' => 'PIC', 'value' => '3:00'], ['label' => 'Night', 'value' => '0:30'], ['label' => 'Day landings', 'value' => '1']], $flight['details']);
            $this->assertSame(['simulator', 1, '4:00'], [$simulator['key'], $simulator['entries'], $simulator['total']]);
            $this->assertSame([['label' => 'Simulated instrument', 'value' => '1:00']], $simulator['details']);
            $this->assertSame(['non-flying', 2, '4:00'], [$nonFlying['key'], $nonFlying['entries'], $nonFlying['total']]);
            $this->assertSame([['label' => 'Positioning', 'entries' => 1, 'total' => '3:00'], ['label' => 'Ground', 'entries' => 1, 'total' => '1:00']], $nonFlying['breakdown']);

            return true;
        });
        $response->assertViewHas('rows', fn (array $rows): bool => array_column($rows, 'id') === [
            $last->public_id, $untimed->public_id, $ground->public_id, $positioning->public_id, $simulator->public_id, $first->public_id,
        ]);
        $response->assertSeeText('Amendment in progress · counted as confirmed revision 1')
            ->assertSeeText('1 entry without a recorded total is not included in the total.')
            ->assertSee('href="'.e(route('logbook.export', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])).'" data-report-export', false);
    }

    public function test_entries_link_to_their_logbook_entry_and_linked_schedule_leg(): void
    {
        $user = User::factory()->create();
        $leg = PilotFlightLeg::factory()->for($user)->create(['service_date' => '2026-11-05']);
        $entry = $this->confirmed($user, LogbookEntryKind::Flight, '2026-11-05', [], ['pilot_flight_leg_id' => $leg->id]);

        $response = $this->actingAs($user)->get(route('reports.flight-time', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']));

        $response->assertOk()
            ->assertSee('href="'.route('logbook.entries.show', $entry->public_id).'"', false)
            ->assertSee('href="'.route('schedule.index', ['month' => '2026-11']).'#leg-'.$leg->public_id.'"', false);
    }

    public function test_report_defaults_to_the_current_utc_month(): void
    {
        $this->travelTo('2026-12-04 03:00:00');

        $response = $this->actingAs(User::factory()->create())->get(route('reports.flight-time'));

        $response->assertOk()
            ->assertViewHas('period', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31'])
            ->assertSeeText('Dec 1 – Dec 31, 2026')
            ->assertSeeText('No confirmed logbook entries fall in this period.')
            ->assertDontSee('data-report-export', false);
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidPeriods(): array
    {
        return [
            'end before start' => [['date_from' => '2026-11-30', 'date_to' => '2026-11-01'], 'date_to', 'The end date must be on or after the start date.'],
            'start without end' => [['date_from' => '2026-11-01'], 'date_to', 'Enter the last day of the period.'],
            'end without start' => [['date_to' => '2026-11-30'], 'date_from', 'Enter the first day of the period.'],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('invalidPeriods')]
    public function test_invalid_periods_return_to_the_report_with_a_message(array $query, string $field, string $message): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('reports.flight-time', $query));

        $response->assertRedirect(route('reports.flight-time'))->assertSessionHasErrors([$field => $message]);
    }

    public function test_report_requires_sign_in_the_logbook_feature_and_the_pilot_cohort(): void
    {
        $this->get(route('reports.flight-time'))->assertRedirect(route('login'));

        config(['features.pilot_logbook.enabled' => false]);
        $this->actingAs(User::factory()->create())->get(route('reports.flight-time'))->assertNotFound();

        config(['features.pilot_logbook.enabled' => true, 'features.pilot_schedule.for_all_users' => false]);
        $this->get(route('reports.flight-time'))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $attributes
     */
    private function confirmed(User $user, LogbookEntryKind $kind, string $date, array $facts, array $attributes = []): LogbookEntry
    {
        return LogbookEntry::factory()->for($user)->confirmed($facts)->create(['kind' => $kind, 'flight_date' => $date, ...$attributes]);
    }
}
