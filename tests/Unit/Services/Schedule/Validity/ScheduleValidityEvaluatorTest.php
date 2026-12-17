<?php

namespace Tests\Unit\Services\Schedule\Validity;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\DTOs\ScheduleValidity\ScheduleValidityData;
use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;
use App\Services\Clients\AirportLookupClient;
use App\Services\Schedule\Validity\ScheduleValidityEvaluator;
use Carbon\CarbonImmutable;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleValidityEvaluatorTest extends TestCase
{
    private const array ICAO_CODES = ['CVG' => 'KCVG', 'LAX' => 'KLAX', 'ORD' => 'KORD', 'ANC' => 'PANC', 'HKG' => 'VHHH', 'ICN' => 'RKSI', 'NRT' => 'RJAA'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(AirportLookupClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolveByCodes')->andReturnUsing(static fn (array $codes): array => array_combine($codes, array_map(
                static fn (string $code): AirportResolution => isset(self::ICAO_CODES[$code])
                    ? AirportResolution::found($code, new AirportData(self::ICAO_CODES[$code], $code, $code, $code, null, ''))
                    : AirportResolution::unavailable($code),
                $codes,
            )));
        });
    }

    public function test_warns_when_the_longest_break_in_seven_utc_days_is_one_minute_short(): void
    {
        $validity = $this->evaluate($this->dutiesAroundBreak('2026-12-31T09:59:00Z'));

        $finding = $this->onlyFinding($validity, ScheduleValidityRule::OneInSeven);
        $this->assertSame(ScheduleFindingSeverity::Warning, $finding->severity);
        $this->assertSame(1439, $finding->observedMinutes);
        $this->assertSame(1440, $finding->requiredMinutes);
        $this->assertSame('2026-12-30T10:00:00+00:00', $finding->start);
        $this->assertSame('2026-12-31T09:59:00+00:00', $finding->end);
        $this->assertSame('2026-12-28T00:00:00+00:00', $finding->windowStart);
        $this->assertSame('2027-01-04T00:00:00+00:00', $finding->windowEnd);
    }

    public function test_accepts_a_break_of_exactly_24_hours_across_midnight(): void
    {
        $validity = $this->evaluate($this->dutiesAroundBreak('2026-12-31T10:00:00Z'));

        $this->assertSame([], $this->findings($validity, ScheduleValidityRule::OneInSeven));
    }

    public function test_finds_a_failing_second_window_after_a_passing_first_window(): void
    {
        $events = [$this->reserve('R2', '2026-06-01T00:00:00Z', '2026-06-01T12:00:00Z')];

        foreach (range(3, 9) as $day) {
            $events[] = $this->reserve('R2', sprintf('2026-06-%02dT06:00:00Z', $day), sprintf('2026-06-%02dT18:00:00Z', $day));
        }

        $finding = $this->onlyFinding($this->evaluate($events), ScheduleValidityRule::OneInSeven);

        $this->assertSame('2026-06-03T00:00:00+00:00', $finding->windowStart);
        $this->assertSame(12 * 60, $finding->observedMinutes);
    }

    public function test_split_breaks_do_not_add_up_to_24_hours(): void
    {
        $events = array_map(
            fn (int $day): array => $this->reserve('R3', sprintf('2026-06-%02dT00:00:00Z', $day), sprintf('2026-06-%02dT10:00:00Z', $day)),
            range(1, 7),
        );

        $this->assertSame(14 * 60, $this->onlyFinding($this->evaluate($events), ScheduleValidityRule::OneInSeven)->observedMinutes);
    }

    public function test_reports_duty_that_interrupts_an_assigned_one_in_seven(): void
    {
        $validity = $this->evaluate([
            $this->event('1in7', '1-in-7 HKG', '2026-06-02T09:00:00Z', '2026-06-03T09:00:00Z'),
            $this->reserve('R1', '2026-06-03T08:00:00Z', '2026-06-03T12:00:00Z'),
        ]);

        $finding = $this->onlyFinding($validity, ScheduleValidityRule::OneInSeven);
        $this->assertSame(ScheduleFindingSeverity::Warning, $finding->severity);
        $this->assertSame(23 * 60, $finding->observedMinutes);
        $this->assertSame(['1-in-7 HKG', 'R1 HKG'], array_column($finding->events, 'title'));
    }

    public function test_short_uploads_report_incomplete_one_in_seven_coverage_once(): void
    {
        $validity = $this->evaluate([$this->reserve('R2', '2026-06-01T00:00:00Z', '2026-06-01T08:00:00Z')]);

        $this->assertSame([], $validity->findings);
        $this->assertCount(1, preg_grep('/One-in-seven was not checked/', $validity->gaps));
    }

    #[DataProvider('internationalRestThresholds')]
    public function test_measures_international_rest_against_the_preceding_duty_length(int $dutyMinutes, int $restMinutes, ?ScheduleFindingSeverity $expected, int $requiredHours): void
    {
        $validity = $this->evaluate($this->flightsWithRest($dutyMinutes, $restMinutes));

        $findings = $this->findings($validity, ScheduleValidityRule::MinimumRest);
        $this->assertSame($expected === null ? [] : [$expected], array_map(static fn (ScheduleFindingData $finding): ScheduleFindingSeverity => $finding->severity, $findings));
        $this->assertSame($expected === null ? [] : [$requiredHours * 60], array_column($findings, 'requiredMinutes'));
    }

    public static function internationalRestThresholds(): array
    {
        return [
            '18 h duty, rest one minute short' => [1080, 659, ScheduleFindingSeverity::Warning, 11],
            '18 h duty, rest meets the limit but not the check-in margin' => [1080, 660, ScheduleFindingSeverity::Caution, 11],
            '18 h duty, rest one minute inside the check-in margin' => [1080, 704, ScheduleFindingSeverity::Caution, 11],
            '18 h duty, rest clears the check-in margin' => [1080, 705, null, 11],
            '18 h 1 min duty requires 13 h' => [1081, 779, ScheduleFindingSeverity::Warning, 13],
            '20 h duty requires 13 h' => [1200, 825, null, 13],
            '20 h 1 min duty requires 14 h' => [1201, 839, ScheduleFindingSeverity::Warning, 14],
            '24 h duty requires 14 h' => [1440, 885, null, 14],
            '24 h 1 min duty requires 18 h' => [1441, 1079, ScheduleFindingSeverity::Warning, 18],
        ];
    }

    public function test_domestic_only_pairings_leave_minimum_rest_to_the_fars(): void
    {
        $validity = $this->evaluate($this->flightsWithRest(600, 620, 'CVG', 'LAX'));

        $this->assertSame([], $this->findings($validity, ScheduleValidityRule::MinimumRest));
        $this->assertContains('Minimum rest on domestic-only pairings follows the FARs, which were not checked.', $validity->gaps);
    }

    public function test_an_unknown_airport_makes_a_short_rest_a_caution(): void
    {
        $validity = $this->evaluate($this->flightsWithRest(600, 620, 'CVG', 'ZZZ'));

        $this->assertSame(ScheduleFindingSeverity::Caution, $this->onlyFinding($validity, ScheduleValidityRule::MinimumRest)->severity);
    }

    public function test_one_finding_covers_overlapping_minimum_and_pre_duty_rest(): void
    {
        $validity = $this->evaluate($this->flightsWithRest(600, 540));

        $this->assertCount(1, $validity->findings);
        $this->assertSame(ScheduleValidityRule::MinimumRest, $validity->findings[0]->rule);
    }

    public function test_an_undocumented_sit_is_read_as_the_same_duty(): void
    {
        $validity = $this->evaluate([
            $this->flight('CKS 1', 'ICN', 'NRT', '2026-06-01T00:00:00Z', '2026-06-01T02:00:00Z'),
            $this->flight('CKS 2', 'NRT', 'HKG', '2026-06-01T07:30:00Z', '2026-06-01T11:00:00Z'),
        ]);

        $this->assertSame(1, $validity->dutyPeriodCount);
        $this->assertSame([], $validity->findings);
    }

    #[DataProvider('dutyLimits')]
    public function test_compares_duty_with_the_limit_for_the_listed_crew(?int $crew, int $dutyMinutes, ?ScheduleFindingSeverity $expected): void
    {
        $validity = $this->evaluate([$this->dutyFlight('2026-06-01T00:00:00Z', $dutyMinutes, crew: $crew)]);

        $this->assertSame($expected === null ? [] : [$expected], array_column($this->findings($validity, ScheduleValidityRule::DutyLimit), 'severity'));
    }

    public static function dutyLimits(): array
    {
        return [
            'two pilots at 14 h' => [2, 840, null],
            'two pilots at 14 h 1 min' => [2, 841, ScheduleFindingSeverity::Caution],
            'two pilots at 16 h' => [2, 960, ScheduleFindingSeverity::Caution],
            'two pilots at 16 h 1 min' => [2, 961, ScheduleFindingSeverity::Warning],
            'three pilots at 17 h' => [3, 1020, null],
            'three pilots at 17 h 1 min' => [3, 1021, ScheduleFindingSeverity::Caution],
            'three pilots at 19 h 1 min' => [3, 1141, ScheduleFindingSeverity::Warning],
            'unknown crew at 14 h' => [null, 840, null],
            'unknown crew at 14 h 1 min' => [null, 841, ScheduleFindingSeverity::Caution],
            'any crew over 26 h' => [null, 1561, ScheduleFindingSeverity::Warning],
        ];
    }

    #[DataProvider('deadheadOrders')]
    public function test_deadhead_order_changes_the_duty_limit(bool $deadheadFirst, ?ScheduleFindingSeverity $expected): void
    {
        $times = ['report_utc' => '2026-06-01T00:00:00+00:00', 'release_utc' => '2026-06-01T17:00:00+00:00'];
        $legs = [['2026-06-01T01:00:00Z', '2026-06-01T08:00:00Z'], ['2026-06-01T09:30:00Z', '2026-06-01T16:30:00Z']];
        $operating = $this->flight('CKS 1', 'HKG', 'ICN', ...$legs[$deadheadFirst ? 1 : 0], metadata: [...$times, 'operating_crew_count' => 2]);
        $deadhead = $this->flight('CKS 2', 'ICN', 'NRT', ...$legs[$deadheadFirst ? 0 : 1], metadata: [...$times, 'deadhead' => true, 'duty_type' => 'deadhead'], type: 'duty');

        $validity = $this->evaluate([$operating, $deadhead]);

        $this->assertSame($expected === null ? [] : [$expected], array_column($this->findings($validity, ScheduleValidityRule::DutyLimit), 'severity'));
    }

    public static function deadheadOrders(): array
    {
        return [
            '17 h of deadhead to operating exceeds the 16 h extension' => [true, ScheduleFindingSeverity::Warning],
            '17 h of operating to deadhead stays under the 18 h total' => [false, null],
        ];
    }

    public function test_four_pilot_duty_over_two_legs_needs_a_second_captain(): void
    {
        $crew = fn (string ...$roles): array => array_map(static fn (string $role): array => ['name' => $role, 'role' => $role, 'deadheading' => false], $roles);
        $legs = fn (array $members): array => array_map(fn (int $hour): array => $this->flight(
            "CKS {$hour}", 'HKG', 'ICN', sprintf('2026-06-01T%02d:00:00Z', $hour), sprintf('2026-06-01T%02d:00:00Z', $hour + 2),
            metadata: ['crew' => $members, 'operating_crew_count' => 4],
        ), [1, 4, 7]);

        $this->assertCount(1, $this->findings($this->evaluate($legs($crew('CP', 'FO', 'AFO', 'AFO'))), ScheduleValidityRule::DutyLimit));
        $this->assertSame([], $this->findings($this->evaluate($legs($crew('CP', 'CP', 'FO', 'AFO'))), ScheduleValidityRule::DutyLimit));
    }

    #[DataProvider('reserveTransitions')]
    public function test_rest_after_reserve_follows_the_reserve_type_and_next_assignment(string $code, string $station, int $restMinutes, bool $toFlight, array $expected): void
    {
        $released = CarbonImmutable::parse('2026-06-01T12:00:00Z');
        $report = $released->addMinutes($restMinutes);
        $next = $toFlight
            ? $this->flight('CKS 9', $station, 'NRT', $report->addHours(2)->toIso8601String(), $report->addHours(5)->toIso8601String(), metadata: ['report_utc' => $report->toIso8601String()])
            : $this->reserve('R4', $report->toIso8601String(), $report->addHours(8)->toIso8601String(), $station);

        $validity = $this->evaluate([$this->reserve($code, '2026-06-01T04:00:00Z', $released->toIso8601String(), $station), $next]);

        $this->assertSame($expected, array_map(
            static fn (ScheduleFindingData $finding): array => [$finding->rule, $finding->severity, intdiv($finding->requiredMinutes, 60)],
            $validity->findings,
        ));
    }

    public static function reserveTransitions(): array
    {
        return [
            'domestic R2 with 8 h' => ['R2', 'CVG', 480, false, []],
            'domestic R2 one minute short' => ['R2', 'CVG', 479, false, [[ScheduleValidityRule::ReserveRest, ScheduleFindingSeverity::Warning, 8]]],
            'international R3 one minute short' => ['R3', 'HKG', 659, false, [[ScheduleValidityRule::ReserveRest, ScheduleFindingSeverity::Warning, 11]]],
            'international R4 with 8 h' => ['R4', 'HKG', 480, false, []],
            'R3 to a flight with 12 h' => ['R3', 'HKG', 720, true, []],
            'R3 to a flight one minute short' => ['R3', 'HKG', 719, true, [[ScheduleValidityRule::ReserveRest, ScheduleFindingSeverity::Warning, 12]]],
            'R4 to a flight with no rest' => ['R4', 'CVG', 0, true, [[ScheduleValidityRule::ReserveRest, ScheduleFindingSeverity::Warning, 12]]],
            'R2 called out to a flight continues the same duty past 14 h' => ['R2', 'CVG', 60, true, [[ScheduleValidityRule::DutyLimit, ScheduleFindingSeverity::Caution, 14]]],
        ];
    }

    public function test_an_unrecognized_reserve_code_counts_as_duty_and_is_listed_for_review(): void
    {
        $validity = $this->evaluate([$this->event('duty', 'Duty HKG', '2026-06-01T00:00:00Z', '2026-06-01T08:00:00Z', ['activity_code' => 'R7', 'station' => 'HKG'])]);

        $this->assertSame(1, $validity->dutyPeriodCount);
        $this->assertStringStartsWith('Reserve code R7 on Jun 1 is not recognized.', $validity->gaps[0]);
    }

    public function test_conflicting_sources_lower_a_warning_to_a_caution(): void
    {
        $events = $this->flightsWithRest(600, 540);
        $observation = ['source_id' => 'a', 'event_index' => 0];
        $events[0]['metadata']['source_observations'] = [$observation];

        $validity = app(ScheduleValidityEvaluator::class)->evaluate([
            'calendar_events' => $events,
            'merge_conflicts' => [['kind' => 'event', 'observations' => [$observation]]],
        ]);

        $this->assertSame([ScheduleFindingSeverity::Caution], array_column($validity->findings, 'severity'));
    }

    public function test_an_implausibly_long_event_is_listed_instead_of_creating_a_warning(): void
    {
        $validity = $this->evaluate([$this->event('duty', 'Duty AUS', '2026-06-12T22:44:00Z', '2026-06-28T18:30:00Z')]);

        $this->assertSame([], $validity->findings);
        $this->assertSame(['Duty AUS on Jun 12 could not be read as a single duty.'], $validity->gaps);
    }

    /** @return list<array<string, mixed>> Six days of reserve with a single long break that ends at the given time */
    private function dutiesAroundBreak(string $nextReport): array
    {
        return [
            $this->reserve('R2', '2026-12-28T00:00:00Z', '2026-12-28T10:00:00Z'),
            $this->reserve('R2', '2026-12-29T00:00:00Z', '2026-12-29T10:00:00Z'),
            $this->reserve('R2', '2026-12-30T00:00:00Z', '2026-12-30T10:00:00Z'),
            $this->reserve('R2', $nextReport, '2026-12-31T20:00:00Z'),
            $this->reserve('R2', '2027-01-01T10:00:00Z', '2027-01-01T20:00:00Z'),
            $this->reserve('R2', '2027-01-02T10:00:00Z', '2027-01-02T20:00:00Z'),
            $this->reserve('R2', '2027-01-03T10:00:00Z', '2027-01-03T20:00:00Z'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function flightsWithRest(int $dutyMinutes, int $restMinutes, string $origin = 'HKG', string $destination = 'ICN'): array
    {
        $nextReport = CarbonImmutable::parse('2026-06-01T00:00:00Z')->addMinutes($dutyMinutes + $restMinutes);

        return [
            $this->dutyFlight('2026-06-01T00:00:00Z', $dutyMinutes, $origin, $destination),
            $this->dutyFlight($nextReport->toIso8601String(), 600, $destination, $origin),
        ];
    }

    /** @return array<string, mixed> */
    private function dutyFlight(string $report, int $dutyMinutes, string $origin = 'HKG', string $destination = 'ICN', ?int $crew = null): array
    {
        $report = CarbonImmutable::parse($report);
        $release = $report->addMinutes($dutyMinutes);

        return $this->flight('CKS 1', $origin, $destination, $report->addHours(2)->toIso8601String(), $release->subMinutes(30)->toIso8601String(), metadata: array_filter([
            'report_utc' => $report->toIso8601String(),
            'release_utc' => $release->toIso8601String(),
            'operating_crew_count' => $crew,
        ]));
    }

    /** @return array<string, mixed> */
    private function flight(string $number, string $origin, string $destination, string $start, string $end, array $metadata = [], string $type = 'flight'): array
    {
        return $this->event($type, "{$number} {$origin}-{$destination}", $start, $end, ['flight_number' => $number, 'origin' => $origin, 'destination' => $destination, ...$metadata]);
    }

    /** @return array<string, mixed> */
    private function reserve(string $code, string $start, string $end, string $station = 'HKG'): array
    {
        return $this->event('duty', "{$code} {$station}", $start, $end, ['duty_type' => $code, 'activity_code' => $code, 'station' => $station]);
    }

    /** @return array<string, mixed> */
    private function event(string $type, string $title, string $start, string $end, array $metadata = []): array
    {
        return ['type' => $type, 'title' => $title, 'start' => $start, 'end' => $end, 'timezone' => 'UTC', 'metadata' => $metadata];
    }

    /** @param list<array<string, mixed>> $events */
    private function evaluate(array $events): ScheduleValidityData
    {
        return app(ScheduleValidityEvaluator::class)->evaluate(['calendar_events' => $events]);
    }

    /** @return list<ScheduleFindingData> */
    private function findings(ScheduleValidityData $validity, ScheduleValidityRule $rule): array
    {
        return array_values(array_filter($validity->findings, static fn (ScheduleFindingData $finding): bool => $finding->rule === $rule));
    }

    private function onlyFinding(ScheduleValidityData $validity, ScheduleValidityRule $rule): ScheduleFindingData
    {
        $findings = $this->findings($validity, $rule);
        $this->assertCount(1, $findings);

        return $findings[0];
    }
}
