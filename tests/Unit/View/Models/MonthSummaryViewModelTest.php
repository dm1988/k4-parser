<?php

namespace Tests\Unit\View\Models;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Services\PilotSchedule\MonthSummary;
use App\View\Models\MonthSummaryViewModel;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MonthSummaryViewModelTest extends TestCase
{
    public function test_describes_flights_and_entries_without_times(): void
    {
        $view = $this->present(legs: [
            $this->leg('2026-12-03 15:00', '2026-12-03 21:30'),
            $this->leg('2026-12-20 10:00', '2026-12-20 12:15'),
            $this->leg('2026-12-21 10:00', null),
            $this->leg('2026-12-22 08:00', '2026-12-22 10:05', FlightParticipation::Deadhead),
        ]);

        $this->assertSame('8:45', $view->flightTime);
        $this->assertSame('3 operating flights', $view->operatingFlights);
        $this->assertSame(['1 without times, not in the total'], $view->flightNotes);
        $this->assertSame([
            'completedMinutes' => 390, 'totalMinutes' => 525, 'completed' => '6:30', 'remaining' => '2:15',
        ], $view->flightProgress);
        $this->assertSame(['label' => 'Deadhead', 'value' => '2:05', 'notes' => ['1 flight']], $view->metrics[0]);
        $this->assertSame(['label' => 'Reserve', 'value' => '0:00', 'notes' => ['0 periods']], $view->metrics[1]);
    }

    public function test_leaves_out_progress_when_the_month_is_not_current(): void
    {
        $view = $this->present(legs: [$this->leg('2026-12-03 15:00', '2026-12-03 21:30')], now: '2027-01-02');

        $this->assertSame('1 operating flight', $view->operatingFlights);
        $this->assertNull($view->flightProgress);
    }

    public function test_leaves_out_progress_when_no_operating_flight_has_a_duration(): void
    {
        $view = $this->present(legs: [$this->leg('2026-12-03 15:00', null)]);

        $this->assertNull($view->flightProgress);
        $this->assertSame(['1 without times, not in the total'], $view->flightNotes);
    }

    /** @param  list<string>  $notes */
    #[TestWith([[], []])]
    #[TestWith([[null], ['1 without times']])]
    #[TestWith([['2026-12-05 10:38', null], ['9:38 LAX', '1 without times']])]
    #[TestWith([['2026-12-05 10:38', '2026-12-06 13:00'], ['Shortest 9:38 LAX', 'Longest 36:00 LAX']])]
    public function test_names_layover_extremes_only_when_there_are_several(array $ends, array $notes): void
    {
        $view = $this->present(activities: array_map(static fn (?string $end): ScheduleActivity => ScheduleActivity::factory()->make([
            'user_id' => 1, 'kind' => ScheduleActivityKind::Layover, 'station' => 'LAX',
            'service_date' => '2026-12-05', 'starts_at' => '2026-12-05 01:00', 'ends_at' => $end,
        ]), $ends));

        $this->assertSame(['label' => 'Layovers', 'value' => (string) count($ends), 'notes' => $notes], $view->metrics[3]);
    }

    /** @param  list<string>  $notes */
    #[TestWith([null, 'No data', ['No data for 31 days'], 'No complete roster covers 31 of 31 days, so these totals may be incomplete.'])]
    #[TestWith(['2026-12-30', '30', ['No data for 1 day'], 'No complete roster covers 1 of 31 days, so these totals may be incomplete.'])]
    #[TestWith(['2026-12-31', '31', [], null])]
    public function test_warns_about_days_without_roster_coverage(?string $coveredUntil, string $value, array $notes, ?string $warning): void
    {
        $view = $this->present(rosters: $coveredUntil === null ? [] : [
            ScheduleImport::factory()->make(['user_id' => 1, 'coverage_starts_on' => '2026-12-01', 'coverage_ends_on' => $coveredUntil]),
        ]);

        $this->assertSame(['label' => 'Unassigned days', 'value' => $value, 'notes' => $notes], $view->metrics[2]);
        $this->assertSame($warning, $view->coverageWarning);
    }

    public function test_formats_minutes_past_a_day_as_hours(): void
    {
        $this->assertSame('72:00', MonthSummaryViewModel::hoursAndMinutes(4320));
        $this->assertSame('0:05', MonthSummaryViewModel::hoursAndMinutes(5));
    }

    /**
     * @param  list<PilotFlightLeg>  $legs
     * @param  list<ScheduleActivity>  $activities
     * @param  list<ScheduleImport>  $rosters
     */
    private function present(array $legs = [], array $activities = [], array $rosters = [], string $now = '2026-12-10'): MonthSummaryViewModel
    {
        $summary = MonthSummary::build(CarbonImmutable::parse('2026-12-01', 'UTC'), collect($legs), collect($activities), collect($rosters), CarbonImmutable::parse($now, 'UTC'));

        return MonthSummaryViewModel::fromSummary($summary, 'December 2026');
    }

    private function leg(string $departure, ?string $arrival, FlightParticipation $participation = FlightParticipation::Operating): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->make([
            'user_id' => 1, 'service_date' => substr($departure, 0, 10), 'participation' => $participation,
            'scheduled_departure_at' => $departure, 'scheduled_arrival_at' => $arrival,
        ]);
    }
}
