<?php

namespace App\Services\Schedule\Extractor;

use App\Enums\DutyEventType;
use App\Enums\MetadataKey;
use App\Enums\ScheduleEventType;
use App\Services\Clients\AirlineCodeLookupClient;
use App\Services\Schedule\DutyTypeResolver;
use App\Services\Schedule\ScheduleAirlineCodes;
use Illuminate\Support\Carbon;

class PublishedRosterParser
{
    private const string ONE_IN_SEVEN_PATTERN = '/^(?:AFO|FO)?(?:PL-)?1IN7/';

    public function __construct(
        private readonly AirlineCodeLookupClient $airlineCodeLookupClient,
        private readonly ScheduleAirlineCodes $scheduleAirlineCodes,
        private readonly DutyTypeResolver $dutyTypeResolver,
    ) {}

    public function parse(string $text): array
    {
        $lines = $this->normaliseLines($text);
        $planningPeriod = $this->detectPlanningPeriod($lines);
        $entries = $this->extractEntries($lines, $planningPeriod);
        $tripIds = [];
        $events = [];
        $pendingFlight = null;
        $pendingDuty = null;
        $pendingReport = null;

        foreach ($entries as $index => $entry) {
            $body = $entry['body'];
            $pendingReport = $this->reportTime($entry) ?? $pendingReport;

            if (preg_match('/^\d{2}:\d{2}$/', $body) === 1) {
                continue;
            }

            $report = $pendingReport;
            $pendingReport = null;
            $compactBody = $this->compact($body);

            if ($compactBody === '' || str_contains($compactBody, 'OFF') || str_starts_with($compactBody, 'LAYOVER:')) {
                continue;
            }

            if ($this->isCancelledFlight($entry['body'])) {
                continue;
            }

            if ($this->isOneInSeven($entry)) {
                if (! isset($entries[$index + 1]) || ! $this->isOneInSeven($entries[$index + 1])) {
                    $rest = $this->buildOneInSevenEvent($entry, array_slice($entries, $index + 1), $events);
                    $events = $rest === null ? $events : [...$events, $rest];
                }

                continue;
            }

            $flightFragment = $this->extractFlightFragment($entry);

            if ($flightFragment !== null) {
                $flightFragment['report'] = $report;
                [$parsedEvents, $pendingFlight, $fragmentTripIds] = $this->consumeFlightFragment($flightFragment, $pendingFlight);

                $events = [...$events, ...$parsedEvents];
                $tripIds = [...$tripIds, ...$fragmentTripIds];

                continue;
            }

            $pendingFlight = null;

            $dutyFragment = $this->extractDutyFragment($entry);

            if ($dutyFragment === null) {
                continue;
            }

            if ($dutyFragment['end_time'] === null) {
                $pendingDuty = $dutyFragment;

                continue;
            }

            if ($dutyFragment['station'] === null) {
                if ($pendingDuty === null || $pendingDuty['activity_code'] !== $dutyFragment['activity_code']) {
                    continue;
                }

                $dutyFragment = [
                    ...$dutyFragment,
                    'station' => $pendingDuty['station'],
                    'start_date' => $pendingDuty['start_date'],
                    'start_time' => $pendingDuty['start_time'],
                ];
            }

            $pendingDuty = null;
            $dutyEvent = $this->buildDutyEvent($dutyFragment);

            $events[] = $dutyEvent;

            if (! empty($dutyEvent['metadata'][MetadataKey::LayoverDuration->value])) {
                $events[] = $this->buildLayoverEvent(
                    $dutyEvent['metadata'][MetadataKey::Station->value] ?? null,
                    Carbon::parse($dutyEvent['end']),
                    $dutyEvent['metadata'][MetadataKey::LayoverDuration->value],
                );
            }
        }

        usort(
            $events,
            fn (array $left, array $right): int => strcmp($left['start'], $right['start']),
        );

        return [
            'trip' => $this->extractTripSummary($lines, $events, $tripIds),
            'calendar_events' => $events,
            'roster_document' => $this->documentFacts($lines),
        ];
    }

    /**
     * What the roster prints about itself: its date range, planning month, creation time, and
     * any page its footers count but the text does not contain.
     *
     * @param  list<string>  $lines
     * @return array{ranges: list<string>, planning_months: list<string>, created_at: list<string>, missing_pages: list<string>}
     */
    private function documentFacts(array $lines): array
    {
        $ranges = [];
        $months = [];
        $created = [];
        $pages = [];
        $pageCount = 0;
        $headings = 0;

        foreach ($lines as $line) {
            $headings += preg_match('/^Published Roster\b/i', $line);

            if (preg_match('/^(\d{2}[A-Za-z]{3}-\d{2}[A-Za-z]{3}\d{4})\b/', $line, $matches) === 1) {
                $ranges[$matches[1]] = $matches[1];
            }

            if (preg_match('/Planning period:\s*([A-Za-z]+)\s+(\d{4})/i', $line, $matches) === 1
                && Carbon::hasFormat('1 '.ucfirst(strtolower($matches[1])).' '.$matches[2], 'j F Y')) {
                $month = Carbon::parse('1 '.$matches[1].' '.$matches[2])->format('Y-m');
                $months[$month] = $month;
            }

            if (preg_match('/^Created (\d{2}[A-Za-z]{3}\d{4} \d{2}:\d{2}) \(UTC\)(?:.*?\s(\d+)\s*\(\s*(\d+)\))?/', $line, $matches) === 1) {
                $time = Carbon::parse($matches[1], 'UTC')->toIso8601String();
                $created[$time] = $time;

                if (isset($matches[3])) {
                    $pages[] = (int) $matches[2];
                    $pageCount = max($pageCount, (int) $matches[3]);
                }
            }
        }

        // A page counts as present by its footer or, when extraction drops a footer, its heading.
        $missing = $pageCount > 0 && $headings < $pageCount ? array_values(array_diff(range(1, $pageCount), $pages)) : [];

        return [
            'ranges' => array_values($ranges),
            'planning_months' => array_values($months),
            'created_at' => array_values($created),
            'missing_pages' => array_map(static fn (int $page): string => $page.' of '.$pageCount, $missing),
        ];
    }

    private function normaliseLines(string $text): array
    {
        $text = str_replace(["\x00", "\r\n", "\r"], ['', "\n", "\n"], $text);

        return array_values(array_filter(array_map(
            static fn (string $line): string => trim($line),
            explode("\n", $text),
        ), static fn (string $line): bool => $line !== ''));
    }

    /**
     * @return array{month: int, year: int}
     */
    private function detectPlanningPeriod(array $lines): array
    {
        $monthMap = [
            'january' => 1,
            'february' => 2,
            'march' => 3,
            'april' => 4,
            'may' => 5,
            'june' => 6,
            'july' => 7,
            'august' => 8,
            'september' => 9,
            'october' => 10,
            'november' => 11,
            'december' => 12,
        ];

        foreach ($lines as $line) {
            if (! preg_match('/Planning period:\s*([A-Za-z]+)\s+(\d{4})/i', $line, $matches)) {
                continue;
            }

            $month = $monthMap[strtolower($matches[1])] ?? null;

            if ($month !== null) {
                return [
                    'month' => $month,
                    'year' => (int) $matches[2],
                ];
            }
        }

        return [
            'month' => (int) now()->month,
            'year' => (int) now()->year,
        ];
    }

    /**
     * @param  array{month: int, year: int}  $planningPeriod
     * @return list<array{date: Carbon, report_time: ?string, body: string}>
     */
    private function extractEntries(array $lines, array $planningPeriod): array
    {
        $entries = [];
        $currentDate = null;
        $firstMonth = $this->firstRosterMonth($lines, $planningPeriod);
        $currentMonth = (int) $firstMonth->month;
        $currentYear = (int) $firstMonth->year;
        $previousDay = null;

        foreach ($lines as $line) {
            if (preg_match('/^(\d{2})\s+([A-Z][a-z]{2})(\d{2}:\d{2})?\t(.+)$/', $line, $matches)) {
                $day = (int) $matches[1];

                if ($previousDay !== null && $day < $previousDay) {
                    $nextMonth = Carbon::create($currentYear, $currentMonth, 1)->addMonth();
                    $currentMonth = (int) $nextMonth->month;
                    $currentYear = (int) $nextMonth->year;
                }

                $currentDate = Carbon::create($currentYear, $currentMonth, $day)->startOfDay();
                $previousDay = $day;

                $entries[] = [
                    'date' => $currentDate->copy(),
                    'report_time' => $matches[3] !== '' ? $matches[3] : null,
                    'body' => trim($matches[4]),
                ];

                continue;
            }

            if ($currentDate === null || $this->isSummaryLine($line)) {
                continue;
            }

            $entries[] = [
                'date' => $currentDate->copy(),
                'report_time' => null,
                'body' => $line,
            ];
        }

        return $entries;
    }

    /**
     * The month of the first dated row. A roster can open with the last days of the month before
     * its planning period, so the printed weekday decides between the two. When the weekday fits
     * both months or neither, a day late in the month belongs to the previous one.
     *
     * @param  list<string>  $lines
     * @param  array{month: int, year: int}  $planningPeriod
     */
    private function firstRosterMonth(array $lines, array $planningPeriod): Carbon
    {
        $planningMonth = Carbon::create($planningPeriod['year'], $planningPeriod['month'], 1)->startOfDay();
        $previousMonth = $planningMonth->copy()->subMonth();

        foreach ($lines as $line) {
            if (preg_match('/^(\d{2})\s+(Mon|Tue|Wed|Thu|Fri|Sat|Sun)(?:\d{2}:\d{2})?\t/', $line, $matches) !== 1) {
                continue;
            }

            $day = (int) $matches[1];
            $fitsMonth = static fn (Carbon $month): bool => $day <= $month->daysInMonth
                && $month->copy()->setDay($day)->format('D') === $matches[2];
            $fitsPlanningMonth = $fitsMonth($planningMonth);
            $fitsPreviousMonth = $fitsMonth($previousMonth);

            if ($fitsPlanningMonth !== $fitsPreviousMonth) {
                return $fitsPreviousMonth ? $previousMonth : $planningMonth;
            }

            return $day > 20 && $day <= $previousMonth->daysInMonth ? $previousMonth : $planningMonth;
        }

        return $planningMonth;
    }

    private function isSummaryLine(string $line): bool
    {
        return preg_match('/^(?:Published Roster|Planning period:|Rank:|Passports:|DateReport \(UTC\)|OFF Days|Block time|DH time|Created \d{2}[A-Za-z]{3}\d{4}|0[1-9][A-Za-z]{3}-\d{2}[A-Za-z]{3}\d{4})/i', $line) === 1
            || preg_match('/^\d{5,},\s+/', $line) === 1;
    }

    /**
     * @param  array{date: Carbon, report_time: ?string, body: string}  $entry
     * @return array{
     *     mode: 'complete'|'start'|'end',
     *     start_date: Carbon,
     *     end_date: Carbon,
     *     flight_number: string,
     *     origin: string,
     *     destination?: string,
     *     start_time?: string,
     *     end_time?: string,
     *     aircraft?: ?string,
     *     layover_duration?: ?string,
     *     deadhead: bool,
     *     trip_id?: ?string,
     *     airline_name: ?string,
     *     report?: ?Carbon
     * }|null
     */
    private function extractFlightFragment(array $entry): ?array
    {
        $body = $this->compact($entry['body']);
        $body = preg_replace('/^\d{2}:\d{2}/', '', $body, 1) ?? $body;

        if (! preg_match('/^(AFO|FO|DH)([A-Z]{0,3}\d{2,4})([A-Z]{3})([A-Z]{3})?(.*)$/', $body, $matches)) {
            return null;
        }

        $flightNumber = $matches[2];
        $origin = $matches[3];
        $destination = $matches[4] !== '' ? $matches[4] : null;
        $tail = $matches[5];

        if ($destination === null && strlen($flightNumber) <= 2 && ! preg_match('/^[A-Z]{1,2}\d{3,4}$/', $flightNumber)) {
            return null;
        }

        preg_match_all('/\d{1,3}:\d{2}/', $tail, $timeMatches);
        $times = $timeMatches[0];

        if ($times === []) {
            return null;
        }

        preg_match('/77[A-Z]/', $tail, $aircraftMatches);
        preg_match('/(?:^|\s)(\d{4,})\s*$/', $entry['body'], $tripIdMatches);

        $commercialDeadhead = $this->resolveCommercialDeadhead(
            $this->normalizeFlightNumber($flightNumber),
            $matches[1] === 'DH',
        );

        $fragment = [
            'start_date' => $entry['date'],
            'end_date' => $entry['date'],
            'flight_number' => $commercialDeadhead['flight_number'],
            'origin' => $origin,
            'deadhead' => $matches[1] === 'DH',
            'aircraft' => $aircraftMatches[0] ?? null,
            'trip_id' => $tripIdMatches[1] ?? null,
            'airline_name' => $commercialDeadhead['airline_name'],
        ];

        if ($destination !== null && count($times) >= 2) {
            $fragment['mode'] = 'complete';
            $fragment['destination'] = $destination;
            $fragment['start_time'] = $times[0];
            $fragment['end_time'] = $times[1];
            $fragment['layover_duration'] = $times[2] ?? null;

            return $fragment;
        }

        if ($destination === null && count($times) >= 2) {
            $fragment['mode'] = 'end';
            $fragment['destination'] = $origin;
            $fragment['end_time'] = $times[0];
            $fragment['layover_duration'] = $times[1];

            return $fragment;
        }

        $fragment['mode'] = 'start';
        $fragment['start_time'] = $times[0];

        return $fragment;
    }

    /**
     * @param array{
     *     mode: 'complete'|'start'|'end',
     *     start_date: Carbon,
     *     end_date: Carbon,
     *     flight_number: string,
     *     origin: string,
     *     destination?: string,
     *     start_time?: string,
     *     end_time?: string,
     *     aircraft?: ?string,
     *     layover_duration?: ?string,
     *     deadhead: bool,
     *     trip_id?: ?string,
     *     airline_name: ?string,
     *     report?: ?Carbon
     * } $fragment
     * @param array{
     *     start_date: Carbon,
     *     flight_number: string,
     *     origin: string,
     *     start_time: string,
     *     aircraft?: ?string,
     *     deadhead: bool,
     *     trip_id?: ?string,
     *     airline_name: ?string,
     *     report?: ?Carbon
     * }|null $pendingFlight
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>|null, 2: list<string>}
     */
    private function consumeFlightFragment(array $fragment, ?array $pendingFlight): array
    {
        $events = [];
        $tripIds = [];

        if (! empty($fragment['trip_id'])) {
            $tripIds[] = $fragment['trip_id'];
        }

        if ($fragment['mode'] === 'start') {
            return [$events, [
                'start_date' => $fragment['start_date'],
                'flight_number' => $fragment['flight_number'],
                'origin' => $fragment['origin'],
                'start_time' => $fragment['start_time'],
                'aircraft' => $fragment['aircraft'] ?? null,
                'deadhead' => $fragment['deadhead'],
                'trip_id' => $fragment['trip_id'] ?? null,
                'airline_name' => $fragment['airline_name'] ?? null,
                'report' => $fragment['report'] ?? null,
            ], $tripIds];
        }

        if ($fragment['mode'] === 'end' && $pendingFlight !== null && $pendingFlight['flight_number'] === $fragment['flight_number']) {
            $flightEvent = $this->buildFlightEvent(
                startDate: $pendingFlight['start_date'],
                startTime: $pendingFlight['start_time'],
                endDate: $fragment['end_date'],
                endTime: $fragment['end_time'],
                flightNumber: $fragment['flight_number'],
                origin: $pendingFlight['origin'],
                destination: $fragment['destination'],
                deadhead: $pendingFlight['deadhead'],
                aircraft: $fragment['aircraft'] ?? $pendingFlight['aircraft'] ?? null,
                tripId: $pendingFlight['trip_id'] ?? $fragment['trip_id'] ?? null,
                airlineName: $pendingFlight['airline_name'] ?? $fragment['airline_name'] ?? null,
                report: $pendingFlight['report'] ?? null,
            );

            $events[] = $flightEvent;

            if (! empty($fragment['layover_duration'])) {
                $events[] = $this->buildLayoverEvent(
                    $fragment['destination'],
                    Carbon::parse($flightEvent['end']),
                    $fragment['layover_duration'],
                );
            }

            return [$events, null, $tripIds];
        }

        if ($fragment['mode'] === 'complete') {
            $flightEvent = $this->buildFlightEvent(
                startDate: $fragment['start_date'],
                startTime: $fragment['start_time'],
                endDate: $fragment['end_date'],
                endTime: $fragment['end_time'],
                flightNumber: $fragment['flight_number'],
                origin: $fragment['origin'],
                destination: $fragment['destination'],
                deadhead: $fragment['deadhead'],
                aircraft: $fragment['aircraft'] ?? null,
                tripId: $fragment['trip_id'] ?? null,
                airlineName: $fragment['airline_name'] ?? null,
                report: $fragment['report'] ?? null,
            );

            $events[] = $flightEvent;

            if (! empty($fragment['layover_duration'])) {
                $events[] = $this->buildLayoverEvent(
                    $fragment['destination'],
                    Carbon::parse($flightEvent['end']),
                    $fragment['layover_duration'],
                );
            }

            return [$events, null, $tripIds];
        }

        return [$events, null, $tripIds];
    }

    /**
     * The report time printed before an activity. A duty that reports late in the evening
     * prints it alone on the day before its first flight.
     *
     * @param  array{date: Carbon, report_time: ?string, body: string}  $entry
     */
    private function reportTime(array $entry): ?Carbon
    {
        $time = $entry['report_time'] ?? (preg_match('/^(\d{2}:\d{2})(?:\s|$)/', $entry['body'], $matches) === 1 ? $matches[1] : null);

        return $time === null ? null : $this->applyTime($entry['date'], $time);
    }

    /**
     * A cancelled flight prints CNL between its number and its route.
     */
    private function isCancelledFlight(string $body): bool
    {
        return preg_match('/^(?:\d{2}:\d{2}\s+)?(?:AFO|FO|DH)\s*[A-Z]{0,3}\d{1,4}\s+CNL/', $body) === 1;
    }

    /**
     * @param  array{date: Carbon, report_time: ?string, body: string}  $entry
     */
    private function isOneInSeven(array $entry): bool
    {
        return preg_match(self::ONE_IN_SEVEN_PATTERN, $this->compact($entry['body'])) === 1;
    }

    /**
     * A 1-in-7 rest prints no start or end, only the time left between its end and the next
     * report. That dates the 24 hours exactly. Without it, the rest is taken to begin when the
     * previous assignment ends, and its title says the times are estimated.
     *
     * @param  array{date: Carbon, report_time: ?string, body: string}  $lastRow
     * @param  list<array{date: Carbon, report_time: ?string, body: string}>  $followingEntries
     * @param  list<array<string, mixed>>  $events
     * @return array<string, mixed>|null
     */
    private function buildOneInSevenEvent(array $lastRow, array $followingEntries, array $events): ?array
    {
        $previous = null;

        foreach ($events as $event) {
            $previous = $event['type'] === 'layover' ? $previous : $event;
        }

        $nextReport = $this->nextReport($followingEntries);
        $hasRemainder = preg_match('/1IN7\D*(\d{2,3}):(\d{2})$/', $this->compact($lastRow['body']), $remainder) === 1;

        if ($hasRemainder && $nextReport !== null) {
            $end = $nextReport->subHours((int) $remainder[1])->subMinutes((int) $remainder[2]);
            $start = $end->copy()->subDay();
        } elseif ($previous !== null) {
            $start = Carbon::parse($previous['end']);
            $end = $start->copy()->addDay();
            $isEstimated = true;
        } else {
            return null;
        }

        $station = $previous['metadata']['destination'] ?? $previous['metadata']['station'] ?? null;

        return $this->calendarEvent(
            type: ScheduleEventType::OneInSeven->value,
            title: trim(ScheduleEventType::OneInSeven->label().' '.$station).(isset($isEstimated) ? ' (times estimated)' : ''),
            start: $start,
            end: $end,
            metadata: array_filter([
                MetadataKey::Station->value => $station,
                MetadataKey::ActivityCode->value => '1IN7',
            ]),
        );
    }

    /**
     * When the next assignment reports, or starts if it prints no report time.
     *
     * @param  list<array{date: Carbon, report_time: ?string, body: string}>  $entries
     */
    private function nextReport(array $entries): ?Carbon
    {
        $entry = $entries[0] ?? null;

        if ($entry === null || str_contains($this->compact($entry['body']), 'OFF')) {
            return null;
        }

        $time = $entry['report_time'] ?? (preg_match('/\d{2}:\d{2}/', $entry['body'], $matches) === 1 ? $matches[0] : null);

        return $time === null ? null : $this->applyTime($entry['date'], $time);
    }

    /**
     * Read a reserve row. A reserve that crosses midnight is split over two rows: the first has
     * the station and start, the second only the end.
     *
     * @param  array{date: Carbon, report_time: ?string, body: string}  $entry
     * @return array{activity_code: string, station: ?string, start_date: Carbon, start_time: ?string, end_date: Carbon, end_time: ?string, layover_duration: ?string}|null
     */
    private function extractDutyFragment(array $entry): ?array
    {
        $body = preg_replace('/^\d{2}:\d{2}/', '', $this->compact($entry['body']), 1) ?? '';

        if (! preg_match('/^(?:AFO|FO)?((?:FD)?R\d)([A-Z]{3})?((?:\d{1,3}:\d{2})+)$/', $body, $matches)) {
            return null;
        }

        $station = $matches[2] !== '' ? $matches[2] : null;
        preg_match_all('/\d{2}:\d{2}|\d{3}:\d{2}/', $matches[3], $timeMatches);
        $times = $timeMatches[0];

        if ($station === null) {
            array_unshift($times, null);
        }

        return [
            'activity_code' => $matches[1],
            'station' => $station,
            'start_date' => $entry['date'],
            'start_time' => $times[0],
            'end_date' => $entry['date'],
            'end_time' => $times[1] ?? null,
            'layover_duration' => $times[2] ?? null,
        ];
    }

    /**
     * @param  array{activity_code: string, station: string, start_date: Carbon, start_time: string, end_date: Carbon, end_time: string, layover_duration: ?string}  $fragment
     * @return array<string, mixed>
     */
    private function buildDutyEvent(array $fragment): array
    {
        $start = $this->applyTime($fragment['start_date'], $fragment['start_time']);
        $end = $this->applyTime($fragment['end_date'], $fragment['end_time']);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        // Other roster documents list an FDR1 window as the R1 reserve it is.
        $dutyType = $this->dutyTypeResolver->resolve(preg_replace('/^FD/', '', $fragment['activity_code']));

        return $this->calendarEvent(
            type: 'duty',
            title: "{$fragment['activity_code']} {$fragment['station']}",
            start: $start,
            end: $end,
            metadata: array_filter([
                'station' => $fragment['station'],
                'activity_code' => $fragment['activity_code'],
                'duty_type' => $dutyType->value,
                'layover_duration' => $fragment['layover_duration'],
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
        );
    }

    private function buildFlightEvent(
        Carbon $startDate,
        string $startTime,
        Carbon $endDate,
        string $endTime,
        string $flightNumber,
        string $origin,
        string $destination,
        bool $deadhead,
        ?string $aircraft,
        ?string $tripId,
        ?string $airlineName,
        ?Carbon $report = null,
    ): array {
        $start = $this->applyTime($startDate, $startTime);
        $end = $this->applyTime($endDate, $endTime);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return $this->calendarEvent(
            type: $deadhead ? 'duty' : 'flight',
            title: trim("{$flightNumber} {$origin}-{$destination}"),
            start: $start,
            end: $end,
            metadata: array_filter([
                'flight_number' => $flightNumber,
                'origin' => $origin,
                'destination' => $destination,
                'aircraft' => $aircraft,
                'deadhead' => $deadhead,
                ...($deadhead ? ['duty_type' => DutyEventType::Deadhead->value] : []),
                'trip_id' => $tripId,
                'airline_name' => $airlineName,
                MetadataKey::RosterReportUtc->value => $report !== null && $report <= $start && $report->diffInHours($start) <= 24 ? $report->toIso8601String() : null,
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
        );
    }

    /**
     * @return array{flight_number: string, airline_name: ?string}
     */
    private function resolveCommercialDeadhead(string $flightNumber, bool $isDeadhead): array
    {
        if (! $isDeadhead || preg_match('/^([A-Z0-9]{2})\s?(\d+)$/', $flightNumber, $matches) !== 1) {
            return [
                'flight_number' => $flightNumber,
                'airline_name' => null,
            ];
        }

        $airlineName = $this->airlineCodeLookupClient->airlineNameForIataCode($matches[1]);

        if ($airlineName === null) {
            return [
                'flight_number' => $flightNumber,
                'airline_name' => null,
            ];
        }

        return [
            'flight_number' => "{$matches[1]} {$matches[2]}",
            'airline_name' => $airlineName,
        ];
    }

    private function buildLayoverEvent(?string $station, Carbon $start, string $duration): array
    {
        $end = $start->copy();
        [$hours, $minutes] = array_map('intval', explode(':', $duration));
        $end->addHours($hours)->addMinutes($minutes);

        return $this->calendarEvent(
            type: 'layover',
            title: 'Layover '.($station ?? 'Unknown'),
            start: $start,
            end: $end,
            metadata: array_filter([
                'station' => $station,
                'layover_duration' => $duration,
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
        );
    }

    private function extractTripSummary(array $lines, array $events, array $tripIds): array
    {
        $summary = [
            'trip_number' => null,
            'position' => null,
            'base' => null,
            'layovers' => [],
            'block_time' => null,
            'roster_range' => null,
        ];

        $fullText = implode("\n", $lines);

        if (preg_match('/Rank:\s*([A-Z]{2})\b/i', $fullText, $matches)) {
            $summary['position'] = strtoupper($matches[1]);
        }

        if (preg_match('/Base:\s*([A-Z]{3})\b/i', $fullText, $matches)) {
            $summary['base'] = strtoupper($matches[1]);
        }

        if (preg_match('/Block time\s+(\d{1,3}:\d{2})\b/i', $fullText, $matches)) {
            $summary['block_time'] = $matches[1];
        }

        if (preg_match('/\b(\d{2}[A-Za-z]{3}-\d{2}[A-Za-z]{3}\d{4})\b/', $fullText, $matches)) {
            $summary['roster_range'] = $matches[1];
        }

        $stations = [];

        foreach ($events as $event) {
            if (($event['type'] ?? null) !== 'layover') {
                continue;
            }

            $station = $event['metadata']['station'] ?? null;

            if ($station !== null && $station !== '' && $station !== $summary['base']) {
                $stations[] = $station;
            }
        }

        $summary['layovers'] = array_values(array_unique($stations));

        if (count(array_unique($tripIds)) === 1) {
            $summary['trip_number'] = $tripIds[0];
        }

        return $summary;
    }

    private function applyTime(Carbon $date, string $time): Carbon
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $date->copy()->setTime($hours, $minutes);
    }

    private function calendarEvent(string $type, string $title, Carbon $start, Carbon $end, array $metadata = []): array
    {
        return [
            'type' => $type,
            'title' => $title,
            'start' => $start->toIso8601String(),
            'end' => $end->toIso8601String(),
            'timezone' => config('app.timezone'),
            'metadata' => $metadata,
        ];
    }

    private function normalizeFlightNumber(string $flightNumber): string
    {
        return preg_match('/^\d+$/', $flightNumber) === 1
            ? $this->scheduleAirlineCodes->icao().' '.$flightNumber
            : $flightNumber;
    }

    private function compact(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', $value) ?? '');
    }
}
