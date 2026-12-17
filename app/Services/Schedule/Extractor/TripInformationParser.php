<?php

namespace App\Services\Schedule\Extractor;

use App\DTOs\Flight;
use App\Enums\CrewPosition;
use App\Enums\DutyEventType;
use App\Enums\MetadataKey;
use App\Enums\ScheduleEventType;
use App\Mappers\FlightMapper;
use App\Services\Clients\AirlineCodeLookupClient;
use App\Services\Schedule\DutyTypeResolver;
use App\Services\Schedule\FlightTrackerUrlGenerator;
use App\Services\Schedule\ScheduleAirlineCodes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;

class TripInformationParser
{
    private const string MONTH_ABBREVIATION_PATTERN = '(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)';

    public function __construct(
        private readonly FlightMapper $flightMapper,
        private readonly CrewListParser $crewListParser,
        private readonly AirlineCodeLookupClient $airlineCodeLookupClient,
        private readonly ScheduleAirlineCodes $scheduleAirlineCodes,
        private readonly TripInformationSections $sections,
        private readonly TripDutyFlightContext $dutyFlightContext,
        private readonly DutyTypeResolver $dutyTypeResolver,
        private readonly FlightTrackerUrlGenerator $flightTrackerUrlGenerator,
    ) {}

    public function parse(string $text): array
    {
        $lines = $this->sections->normaliseLines($text);
        $defaultYear = $this->sections->detectRosterYear($lines);
        $monthYears = $this->sections->detectMonthYears($lines, $defaultYear);
        $detailLines = $this->sections->detailSectionLines($lines);

        $events = [];
        $unparsedActivities = [];

        foreach ($this->sections->detailBlocks($detailLines) as $block) {
            $blockEvents = $this->parseDetailBlock($block, $monthYears, $defaultYear);

            if ($blockEvents === []) {
                $unparsedActivities[] = implode(' ', array_slice($block, 0, 3));
            }

            $events = [...$events, ...$blockEvents];
        }

        $events = $this->dutyFlightContext->attachDutyFlightContext($events);

        return [
            'trip' => $this->sections->extractTripSummary($lines),
            'calendar_events' => $events,
            ...($unparsedActivities === [] ? [] : ['unparsed_activities' => $unparsedActivities]),
        ];
    }

    public function extractFlights(string $text): array
    {
        return $this->parse($text)['calendar_events'];
    }

    /**
     * Return parsed flights as `App\DTOs\Flight` instances.
     *
     * @return list<Flight>
     */
    public function extractFlightsDto(string $text): array
    {
        $events = $this->extractFlights($text);

        $flights = [];

        foreach ($events as $event) {
            $dto = $this->flightMapper->fromCalendarEvent($event);

            if ($dto !== null) {
                $flights[] = $dto;
            }
        }

        return $flights;
    }

    public function extractHotels(string $text): array
    {
        return array_values(array_filter(
            $this->parse($text)['calendar_events'],
            fn (array $event) => $event['type'] === 'layover',
        ));
    }

    /** @return list<array<string, mixed>> */
    private function parseDetailBlock(array $block, array $monthYears, int $defaultYear): array
    {
        if ($this->sections->isDateRange($block[0] ?? '')) {
            $event = $this->parseDateRangeDetailBlock($block, $monthYears, $defaultYear);

            return $event === null ? [] : [$event];
        }

        $legs = $this->dutyBlockLegs($block, $monthYears, $defaultYear);

        if ($legs === []) {
            return [];
        }

        $dutyTimes = $this->dutyBlockTimes($block, $legs[0]['start'], $legs[array_key_last($legs)]['end']);

        return array_map(fn (array $leg): array => $this->dutyBlockEvent($leg, $dutyTimes), $legs);
    }

    /**
     * Read every activity between "Duty start" and "Duty end" using the printed UTC columns.
     * The printed date is the UTC departure date, so it can be a day later than the report time.
     *
     * @param  list<string>  $block
     * @param  array<string, int>  $monthYears
     * @return list<array{line: string, activity: string, origin: string, destination: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function dutyBlockLegs(array $block, array $monthYears, int $defaultYear): array
    {
        $legs = [];

        foreach (array_slice($block, 1) as $line) {
            $date = preg_match('/^(\d{1,2})('.self::MONTH_ABBREVIATION_PATTERN.')(?![a-z])/', $line, $dateMatches) === 1
                ? sprintf('%d-%s-%d', $this->sections->yearForMonth($dateMatches[2], $monthYears, $defaultYear), $dateMatches[2], $dateMatches[1])
                : null;
            $previous = array_key_last($legs);

            if ($date !== null && $previous !== null && $legs[$previous]['date'] === null) {
                $legs[$previous]['date'] = $date;
                $date = null;
            }

            preg_match_all('/\d{2}:\d{2}/', $line, $timeMatches);
            $times = $timeMatches[0];

            if (count($times) < 2 || preg_match('/(?:[A-Z]{2}\s+)?([A-Z0-9]+)\s*([A-Z]{3})-([A-Z]{3})/', $line, $matches) !== 1) {
                continue;
            }

            $utcColumn = count($times) >= 4 ? 2 : 0;
            $legs[] = [
                'line' => $line,
                'date' => $date,
                'activity' => $matches[1],
                'origin' => $matches[2],
                'destination' => $matches[3],
                'departure' => $times[$utcColumn],
                'arrival' => $times[$utcColumn + 1],
            ];
        }

        return $this->dateDutyBlockLegs($legs);
    }

    /**
     * @param  list<array{line: string, date: ?string, activity: string, origin: string, destination: string, departure: string, arrival: string}>  $legs
     * @return list<array{line: string, activity: string, origin: string, destination: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function dateDutyBlockLegs(array $legs): array
    {
        $anchor = array_find_key($legs, static fn (array $leg): bool => $leg['date'] !== null);

        if ($anchor === null) {
            return [];
        }

        $dated = [];

        try {
            foreach (array_slice($legs, $anchor, preserve_keys: true) as $index => $leg) {
                $start = $leg['date'] !== null
                    ? CarbonImmutable::createFromFormat('Y-M-j H:i', $leg['date'].' '.$leg['departure'], 'UTC')
                    : $dated[$index - 1]['end']->setTimeFromTimeString($leg['departure']);

                if ($leg['date'] === null && $start->lessThan($dated[$index - 1]['end'])) {
                    $start = $start->addDay();
                }

                $dated[$index] = [...$leg, 'start' => $start, 'end' => $this->timeAfter($start, $leg['arrival'])];
            }

            for ($index = $anchor - 1; $index >= 0; $index--) {
                $leg = $legs[$index];
                $start = $dated[$index + 1]['start']->setTimeFromTimeString($leg['departure']);

                while ($this->timeAfter($start, $leg['arrival'])->greaterThan($dated[$index + 1]['start'])) {
                    $start = $start->subDay();
                }

                $dated[$index] = [...$leg, 'start' => $start, 'end' => $this->timeAfter($start, $leg['arrival'])];
            }
        } catch (InvalidFormatException) {
            return [];
        }

        ksort($dated);

        return array_values($dated);
    }

    private function timeAfter(CarbonImmutable $start, string $time): CarbonImmutable
    {
        $end = $start->setTimeFromTimeString($time);

        return $end->lessThanOrEqualTo($start) ? $end->addDay() : $end;
    }

    /**
     * @param  list<string>  $block
     * @return array{report_utc?: string, release_utc?: string}
     */
    private function dutyBlockTimes(array $block, CarbonImmutable $firstDeparture, CarbonImmutable $lastArrival): array
    {
        $text = implode(' ', $block);
        $times = [];

        if (preg_match('/Duty start\s*(\d{2}:\d{2})/i', $text, $matches) === 1) {
            $report = $firstDeparture->setTimeFromTimeString($matches[1]);
            $times[MetadataKey::ReportUtc->value] = ($report->greaterThan($firstDeparture) ? $report->subDay() : $report)->toIso8601String();
        }

        if (preg_match('/Duty\s+end\s*(\d{2}:\d{2})/i', $text, $matches) === 1) {
            $release = $lastArrival->setTimeFromTimeString($matches[1]);
            $times[MetadataKey::ReleaseUtc->value] = ($release->lessThan($lastArrival) ? $release->addDay() : $release)->toIso8601String();
        }

        return $times;
    }

    /**
     * @param  array{line: string, activity: string, origin: string, destination: string, start: CarbonImmutable, end: CarbonImmutable}  $leg
     * @param  array{report_utc?: string, release_utc?: string}  $dutyTimes
     * @return array<string, mixed>
     */
    private function dutyBlockEvent(array $leg, array $dutyTimes): array
    {
        ['activity' => $activityCode, 'origin' => $origin, 'destination' => $destination] = $leg;
        $aircraft = $this->detectAircraft([$leg['line']]);
        $dutyType = $this->dutyTypeResolver->resolve($activityCode.' '.$leg['line']);
        $isDeadhead = $dutyType === DutyEventType::Deadhead;
        $commercialDeadhead = $this->resolveCommercialDeadhead($activityCode, $isDeadhead, $aircraft);
        $flightNumber = $commercialDeadhead['flight_number'];
        $type = $this->activityEventType($activityCode, $dutyType)->value;
        $isFlight = $type === ScheduleEventType::Flight->value || $isDeadhead;
        $title = $isFlight
            ? "{$origin} - {$destination} ({$flightNumber})"
            : ($type === ScheduleEventType::Duty->value ? $dutyType->label() : ScheduleEventType::fromValue($type)->label())." {$origin}";

        return $this->calendarEvent($type, $title, $leg['start'], $leg['end'], [
            ...($isFlight ? ['flight_number' => $flightNumber] : []),
            'activity_code' => $activityCode,
            ...($type === ScheduleEventType::Duty->value ? ['duty_type' => $dutyType->value] : []),
            'station' => $origin,
            'origin' => $origin,
            'destination' => $destination,
            'aircraft' => $aircraft,
            'deadhead' => $isDeadhead,
            'airline_name' => $commercialDeadhead['airline_name'],
            ...$dutyTimes,
        ]);
    }

    private function isReserveOrTraining(DutyEventType $dutyType): bool
    {
        return $dutyType->isReserve() || $dutyType === DutyEventType::Training;
    }

    private function activityEventType(string $activityCode, DutyEventType $dutyType): ScheduleEventType
    {
        if (strtoupper($activityCode) === '1IN7') {
            return ScheduleEventType::OneInSeven;
        }

        return $dutyType === DutyEventType::GeneralDuty ? ScheduleEventType::Flight : ScheduleEventType::Duty;
    }

    private function parseDateRangeDetailBlock(array $block, array $monthYears, int $defaultYear): ?array
    {
        if (! preg_match('/^('.self::MONTH_ABBREVIATION_PATTERN.'\s+\d{1,2}\s+\d{2}:\d{2})\s+-\s+('.self::MONTH_ABBREVIATION_PATTERN.'\s+\d{1,2}\s+\d{2}:\d{2})$/', $block[0], $matches)) {
            return null;
        }

        $start = $this->extractRosterDate($matches[1], $monthYears, $defaultYear);
        $end = $this->extractRosterDate($matches[2], $monthYears, $defaultYear);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addYear();
        }

        $body = array_values(array_filter(array_slice($block, 1), fn (string $line): bool => $line !== ''));
        $joinedBody = implode(' ', $body);
        $assignmentText = preg_split('/\b(?:Crew list|Duty LT|Leg LT|Customer)\b/i', $joinedBody, 2)[0] ?? '';
        $assignmentType = $this->dutyTypeResolver->resolve($assignmentText);

        if ($route = $this->extractFlightRoute($body)) {
            if (! $this->isReserveOrTraining($assignmentType)) {
                return $this->parseFlightDetailBlock($body, $route, $start, $end);
            }
        }

        if ($layover = $this->extractLayover($body)) {
            return $this->calendarEvent(
                'layover',
                "Layover {$layover['station']}",
                $start,
                $end,
                [
                    'station' => $layover['station'],
                    'hotel' => $layover['hotel'],
                    'raw_lines' => $body,
                ],
            );
        }

        $assignmentText = preg_split('/\bCrew list\b/i', $joinedBody, 2)[0] ?? '';
        $dutyType = $this->isReserveOrTraining($assignmentType)
            ? $assignmentType
            : $this->dutyTypeResolver->resolve($assignmentText);
        $station = $route['origin'] ?? $this->extractDutyStation($body);

        if ($dutyType !== DutyEventType::GeneralDuty) {
            $crewSummary = $this->crewListParser->parseWithSummary($body);

            return $this->calendarEvent('duty', trim($dutyType->label().' '.$station), $start, $end, array_filter([
                'duty_type' => $dutyType->value,
                'activity_code' => $dutyType->value,
                'station' => $station,
                'crew_count' => $crewSummary['crew_count'],
                'operating_crew_count' => $crewSummary['operating_crew_count'],
                'deadheading_crew_count' => $crewSummary['deadheading_crew_count'],
                'crew' => $crewSummary['crew'] !== [] ? $crewSummary['crew'] : null,
                'raw_lines' => $body,
            ], fn (mixed $value): bool => $value !== null));
        }

        if (preg_match('/\bCrew list\b/i', $joinedBody)) {
            $crewSummary = $this->crewListParser->parseWithSummary($body);

            return $this->calendarEvent(
                'duty',
                'Duty Crew',
                $start,
                $end,
                array_filter([
                    'crew_count' => $crewSummary['crew_count'],
                    'operating_crew_count' => $crewSummary['operating_crew_count'],
                    'deadheading_crew_count' => $crewSummary['deadheading_crew_count'],
                    'crew' => $crewSummary['crew'] !== [] ? $crewSummary['crew'] : null,
                    'raw_lines' => $body,
                ], fn (mixed $value): bool => $value !== null)
            );
        }

        if (preg_match('/\b([A-Z]{3})\b/', $joinedBody, $matches)) {
            return $this->calendarEvent(
                'duty',
                "Duty {$matches[1]}",
                $start,
                $end,
                [
                    'station' => $matches[1],
                    'duty_type' => DutyEventType::GeneralDuty->value,
                    'raw_lines' => $body,
                ],
            );
        }

        return null;
    }

    /** @param list<string> $body */
    private function extractDutyStation(array $body): ?string
    {
        foreach ($body as $line) {
            if (preg_match('/\b([A-Z]{3})\s+\1\b/', $line, $matches) === 1) {
                return $matches[1];
            }
        }

        foreach ($body as $line) {
            if (preg_match('/\b(?:R[1-4]|SIM|TRNG|TRAINING|DH|DEADHEAD)\s+([A-Z]{3})\b/i', $line, $matches) === 1) {
                return strtoupper($matches[1]);
            }

            if (preg_match('/^([A-Z]{3})$/', $line, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }

    /** @param array{origin: string, destination: string} $route */
    private function parseFlightDetailBlock(array $body, array $route, Carbon $start, Carbon $end): array
    {
        $flightNumber = $this->extractFlightNumber($body);
        $position = $this->extractFlightPosition($body);
        $aircraft = $this->detectAircraft($body);
        $tailNumber = $this->detectTailNumber($body);
        $flightAwareUrl = $this->flightTrackerUrlGenerator->flightAwareUrl($tailNumber);
        $blockTime = $this->extractBlockTime($body);
        $dutyStation = $this->dutyFlightContext->extractDutyStationFromLines($body);
        $dutyRawLines = $this->extractDutyRawLines($body);
        $isDeadhead = $position === CrewPosition::Deadhead->value;
        $commercialDeadhead = $this->resolveCommercialDeadhead($flightNumber, $isDeadhead);
        $flightNumber = $commercialDeadhead['flight_number'];
        $crewSummary = $this->crewListParser->parseWithSummary($body);
        $localTimes = $this->dutyFlightContext->extractFlightLocalTimes($body);

        return $this->calendarEvent(
            $isDeadhead ? ScheduleEventType::Duty->value : ScheduleEventType::Flight->value,
            trim(($flightNumber ? "{$flightNumber} " : '')."{$route['origin']}-{$route['destination']}"),
            $start,
            $end,
            array_filter([
                'flight_number' => $flightNumber,
                'origin' => $route['origin'],
                'destination' => $route['destination'],
                'position' => $position,
                'aircraft' => $aircraft,
                'tail_number' => $tailNumber,
                'flightaware_url' => $flightAwareUrl,
                'block_time' => $blockTime,
                'duty_station' => $dutyStation,
                'crew_count' => $crewSummary['crew_count'],
                'operating_crew_count' => $crewSummary['operating_crew_count'],
                'deadheading_crew_count' => $crewSummary['deadheading_crew_count'],
                'crew' => $crewSummary['crew'] !== [] ? $crewSummary['crew'] : null,
                'deadhead' => $isDeadhead,
                ...($isDeadhead ? ['duty_type' => DutyEventType::Deadhead->value] : []),
                'airline_name' => $commercialDeadhead['airline_name'],
                'raw_lines' => $body,
                'duty_raw_lines' => $dutyRawLines !== [] ? $dutyRawLines : null,
                ...$localTimes,
            ], fn (mixed $value): bool => $value !== null)
        );
    }

    private function extractRosterDate(string $value, array $monthYears, int $defaultYear): Carbon
    {
        preg_match('/^('.self::MONTH_ABBREVIATION_PATTERN.')\s+(\d{1,2})\s+(\d{2}:\d{2})$/', $value, $matches);

        $year = $this->sections->yearForMonth($matches[1], $monthYears, $defaultYear);

        return Carbon::createFromFormat('Y M j H:i', "{$year} {$matches[1]} {$matches[2]} {$matches[3]}");
    }

    /**
     * @return array{flight_number: ?string, airline_name: ?string}
     */
    private function resolveCommercialDeadhead(
        ?string $flightNumber,
        bool $isDeadhead,
        ?string $aircraft = null,
    ): array {
        if (! $isDeadhead || $flightNumber === null) {
            return [
                'flight_number' => $flightNumber,
                'airline_name' => null,
            ];
        }

        if ($aircraft !== null) {
            return [
                'flight_number' => str_starts_with($flightNumber, $this->scheduleAirlineCodes->icao().' ')
                    ? $flightNumber
                    : $this->scheduleAirlineCodes->icao().' '.$flightNumber,
                'airline_name' => null,
            ];
        }

        $condensedFlightNumber = strtoupper(str_replace(' ', '', $flightNumber));

        if (preg_match('/^([A-Z0-9]{2})(\d+)$/', $condensedFlightNumber, $matches) !== 1) {
            return [
                'flight_number' => $flightNumber,
                'airline_name' => null,
            ];
        }

        $airlineName = $this->airlineCodeLookupClient->airlineNameForIataCode($matches[1]);

        if (! is_string($airlineName) || trim($airlineName) === '') {
            return [
                'flight_number' => $flightNumber,
                'airline_name' => null,
            ];
        }

        return [
            'flight_number' => "{$matches[1]} {$matches[2]}",
            'airline_name' => trim($airlineName),
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function extractDutyRawLines(array $lines): array
    {
        foreach ($lines as $index => $line) {
            if (preg_match('/\b(?:Duty LT|Flight Info|Crew list)\b/i', $line) === 1) {
                return array_slice($lines, $index);
            }
        }

        return [];
    }

    private function calendarEvent(string $type, string $title, CarbonInterface $start, CarbonInterface $end, array $metadata = []): array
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

    private function extractFlightRoute(array $lines): ?array
    {
        foreach ($lines as $line) {
            if (preg_match('/\b([A-Z]{3})\s*-\s*([A-Z]{3})\b/', $line, $matches) === 1
                || preg_match('/\b([A-Z]{3})\s*-\s*([A-Z]{3})\s*\|\s*(?:'.CrewPosition::regexPattern().')\b/i', $line, $matches) === 1) {
                return [
                    'origin' => strtoupper($matches[1]),
                    'destination' => strtoupper($matches[2]),
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     */
    private function extractFlightPosition(array $lines): ?string
    {
        foreach ($lines as $index => $line) {
            if (preg_match(
                '/\b[A-Z]{3}\s*-\s*[A-Z]{3}\s*\|\s*('.CrewPosition::regexPattern().')\b/i',
                $line,
                $matches,
            ) === 1) {
                return strtoupper($matches[1]);
            }

            if (preg_match('/\b[A-Z]{3}\s*-\s*[A-Z]{3}\b/', $line) !== 1) {
                continue;
            }

            $position = CrewPosition::tryFrom(strtoupper(trim($lines[$index + 1] ?? '')));

            if ($position !== null) {
                return $position->value;
            }
        }

        return null;
    }

    private function extractLayover(array $lines): ?array
    {
        foreach ($lines as $line) {
            if (! preg_match('/\b([A-Z]{3})\s*-\s*(.+)$/', $line, $matches)) {
                continue;
            }

            $hotel = preg_replace('/\s+[vV]{1,2}\s*$/', '', trim($matches[2]));

            if (preg_match('/^[A-Z]{3}\b/', $hotel)) {
                continue;
            }

            return [
                'station' => $matches[1],
                'hotel' => trim($hotel, " \t\n\r\0\x0B|"),
            ];
        }

        return null;
    }

    private function extractFlightNumber(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/\b([A-Z][A-Z0-9]?\s*\d{1,4}[A-Z]?)\b/', $line, $matches)) {
                $flightNumber = preg_replace('/\s+/', ' ', trim($matches[1]));

                return preg_replace(
                    '/^'.preg_quote($this->scheduleAirlineCodes->iata(), '/').'\s+/',
                    $this->scheduleAirlineCodes->icao().' ',
                    $flightNumber,
                );
            }
        }

        return null;
    }

    private function detectAircraft(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/^(?:\d{2}[A-Z]|[A-Z]\d{2})$/', $line)) {
                return $line;
            }

            if (preg_match('/\b(?:\d{2}[A-Z]|[A-Z]\d{2})\b/', $line, $matches)) {
                return $matches[0];
            }
        }

        return null;
    }

    private function detectTailNumber(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/\bTail\s+id\s+([A-Z0-9-]{3,10})(?![A-Z0-9-])/i', $line, $matches)) {
                return strtoupper($matches[1]);
            }
        }

        foreach ($lines as $line) {
            if (preg_match('/\b(?:CNF|CONFIRMATION)\b/i', $line) === 1) {
                continue;
            }

            if (preg_match('/\b(?:N\d{1,5}[A-Z]{0,2}|[A-Z]{1,2}-?[A-Z0-9]{3,6})\b/', $line, $matches)) {
                return $matches[0];
            }
        }

        return null;
    }

    private function extractBlockTime(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(\d{1,2}:\d{2}h)\b/', $line, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }
}
