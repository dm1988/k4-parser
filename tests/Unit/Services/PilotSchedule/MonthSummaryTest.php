<?php

namespace Tests\Unit\Services\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use App\Services\PilotSchedule\MonthSummary;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MonthSummaryTest extends TestCase
{
    public function test_totals_operating_flights_apart_from_deadheads_and_ground_transfers(): void
    {
        $summary = $this->summarize(legs: [
            $this->leg('2026-12-03 15:00', '2026-12-03 21:30'),
            $this->leg('2026-12-04 10:00', '2026-12-04 11:45'),
            $this->leg('2026-12-05 08:00', '2026-12-05 10:05', FlightParticipation::Deadhead),
            $this->leg('2026-12-06 08:00', '2026-12-06 09:00', FlightParticipation::GroundTransfer),
        ]);

        $this->assertSame(['count' => 2, 'minutes' => 495, 'untimed' => 0], $summary->flight);
        $this->assertSame(['count' => 1, 'minutes' => 125, 'untimed' => 0], $summary->deadhead);
    }

    public function test_counts_a_flight_in_full_in_the_month_it_starts(): void
    {
        $legs = [
            $this->leg('2026-11-30 22:00', '2026-12-01 04:00'),
            $this->leg('2026-12-10 23:00', '2026-12-11 02:30'),
            $this->leg('2026-12-31 21:00', '2027-01-01 05:00'),
        ];

        $this->assertSame(['count' => 2, 'minutes' => 690, 'untimed' => 0], $this->summarize($legs)->flight);
        $this->assertSame(['count' => 1, 'minutes' => 360, 'untimed' => 0], $this->summarize($legs, month: '2026-11')->flight);
    }

    #[TestWith(['2026-12-05 11:59', 120])]
    #[TestWith(['2026-12-05 12:00', 360])]
    public function test_a_flight_in_the_air_stays_remaining_until_its_planned_arrival(string $now, int $completedMinutes): void
    {
        $summary = $this->summarize(legs: [
            $this->leg('2026-12-04 08:00', '2026-12-04 10:00'),
            $this->leg('2026-12-05 08:00', '2026-12-05 12:00'),
        ], now: $now);

        $this->assertSame($completedMinutes, $summary->completedMinutes);
        $this->assertSame(360, $summary->flight['minutes']);
    }

    public function test_completed_time_is_shown_only_for_the_current_month(): void
    {
        $this->assertNull($this->summarize([$this->leg('2026-12-04 08:00', '2026-12-04 10:00')], now: '2027-01-01 00:00')->completedMinutes);
    }

    public function test_reports_layover_extremes_and_never_adds_overlapping_rest(): void
    {
        $summary = $this->summarize(activities: [
            $this->activity(ScheduleActivityKind::Layover, '2026-12-03 06:00', '2026-12-04 21:55', 'ANC'),
            $this->activity(ScheduleActivityKind::OneInSeven, '2026-12-03 08:00', '2026-12-04 08:00', 'ANC'),
            $this->activity(ScheduleActivityKind::Layover, '2026-12-06 01:00', '2026-12-06 10:38', 'LAX'),
            $this->activity(ScheduleActivityKind::Reserve, '2026-12-08 04:00', '2026-12-08 10:05'),
        ]);

        $this->assertSame(2, $summary->layovers['count']);
        $this->assertSame(['minutes' => 578, 'station' => 'LAX'], $summary->shortestLayover);
        $this->assertSame(['minutes' => 2395, 'station' => 'ANC'], $summary->longestLayover);
        $this->assertSame(['count' => 1, 'minutes' => 365, 'untimed' => 0], $summary->reserve);
    }

    #[TestWith([ScheduleDisposition::Proposed])]
    #[TestWith([ScheduleDisposition::Cancelled])]
    #[TestWith([ScheduleDisposition::Removed])]
    #[TestWith([ScheduleDisposition::Duplicate])]
    public function test_ignores_entries_that_are_not_scheduled(ScheduleDisposition $disposition): void
    {
        $leg = $this->leg('2026-12-03 15:00', '2026-12-03 21:30');
        $leg->disposition = $disposition;

        $summary = $this->summarize([$leg], rosters: [$this->roster('2026-12-03', '2026-12-03')]);

        $this->assertTrue($summary->isEmpty);
        $this->assertSame(0, $summary->flight['count']);
        $this->assertSame(1, $summary->unassignedDays);
    }

    public function test_entries_without_usable_times_are_counted_but_add_no_time(): void
    {
        $summary = $this->summarize(
            legs: [
                $this->leg('2026-12-03 15:00', null),
                $this->leg('2026-12-04 15:00', '2026-12-04 15:00'),
                $this->leg('2026-12-05 15:00', '2026-12-05 16:00'),
            ],
            activities: [
                ScheduleActivity::factory()->allDayReserve('2026-12-06')->make(['user_id' => 1]),
                $this->activity(ScheduleActivityKind::Layover, '2026-12-07 01:00', null, 'LAX'),
            ],
            rosters: [$this->roster('2026-12-03', '2026-12-08')],
        );

        $this->assertSame(['count' => 3, 'minutes' => 60, 'untimed' => 2], $summary->flight);
        $this->assertSame(['count' => 1, 'minutes' => 0, 'untimed' => 1], $summary->reserve);
        $this->assertSame(['count' => 1, 'minutes' => 0, 'untimed' => 1], $summary->layovers);
        $this->assertNull($summary->shortestLayover);
        $this->assertSame(1, $summary->unassignedDays);
    }

    public function test_a_layover_from_last_month_assigns_the_days_it_reaches_but_is_not_counted(): void
    {
        $summary = $this->summarize(
            activities: [$this->activity(ScheduleActivityKind::Layover, '2026-11-30 10:00', '2026-12-03 00:00', 'HKG')],
            rosters: [$this->roster('2026-11-30', '2026-12-04')],
        );

        $this->assertSame(0, $summary->layovers['count']);
        $this->assertSame(2, $summary->unassignedDays);
    }

    public function test_dates_outside_complete_rosters_are_never_unassigned(): void
    {
        $summary = $this->summarize(
            legs: [$this->leg('2026-12-03 15:00', '2026-12-03 21:30')],
            rosters: [$this->roster('2026-12-02', '2026-12-04'), $this->roster('2026-12-04', '2026-12-06')],
        );

        $this->assertSame(4, $summary->unassignedDays);
        $this->assertSame(26, $summary->uncoveredDays);
    }

    /**
     * @param  list<PilotFlightLeg>  $legs
     * @param  list<ScheduleActivity>  $activities
     * @param  list<ScheduleImport>  $rosters
     */
    private function summarize(array $legs = [], array $activities = [], array $rosters = [], string $month = '2026-12', string $now = '2026-12-29 04:21'): MonthSummary
    {
        return MonthSummary::build(CarbonImmutable::parse($month.'-01', 'UTC'), collect($legs), collect($activities), collect($rosters), CarbonImmutable::parse($now, 'UTC'));
    }

    private function leg(string $departure, ?string $arrival, FlightParticipation $participation = FlightParticipation::Operating): PilotFlightLeg
    {
        return PilotFlightLeg::factory()->make([
            'user_id' => 1,
            'service_date' => substr($departure, 0, 10),
            'scheduled_departure_at' => $departure,
            'scheduled_arrival_at' => $arrival,
            'participation' => $participation,
        ]);
    }

    private function activity(ScheduleActivityKind $kind, string $start, ?string $end, string $station = 'ANC'): ScheduleActivity
    {
        return ScheduleActivity::factory()->make([
            'user_id' => 1,
            'kind' => $kind,
            'station' => $station,
            'service_date' => substr($start, 0, 10),
            'starts_at' => $start,
            'ends_at' => $end,
        ]);
    }

    private function roster(string $from, string $until): ScheduleImport
    {
        return ScheduleImport::factory()->make(['user_id' => 1, 'coverage_starts_on' => $from, 'coverage_ends_on' => $until]);
    }
}
