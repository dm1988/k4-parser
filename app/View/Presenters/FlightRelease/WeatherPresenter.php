<?php

namespace App\View\Presenters\FlightRelease;

use App\DTOs\Weather\AirportWeatherData;
use App\Services\FlightPlan\TafTimeMatcher;
use App\View\Models\FlightPlanPageData;
use Carbon\CarbonImmutable;

/**
 * @phpstan-type TafSegment array{text: string, emphasis: ?string, kind: ?string, label: ?string}
 * @phpstan-type TafReport array{segments: list<TafSegment>}
 * @phpstan-type AirportGroup array{role: string, airport: ?string, referenceLabel: string, nextChangeLabel: ?string, metars: list<string>, tafs: list<TafReport>, earlierTafs: list<TafReport>, earlierTafsInEffect: bool, tafNotice: ?string}
 */
final readonly class WeatherPresenter
{
    public function __construct(
        private ?FlightPlanPageData $pageData,
        private ?SchedulePresenter $schedulePresenter = null,
        private TafTimeMatcher $tafTimeMatcher = new TafTimeMatcher,
    ) {}

    /** @return list<AirportGroup> */
    public function airportGroups(): array
    {
        $weather = $this->pageData?->flightPlan->weather;
        $route = $this->pageData?->flightPlan->route;
        $departureTime = $this->schedulePresenter?->departureUtc();
        $arrivalTime = $this->schedulePresenter?->arrivalUtc();

        return [
            $this->airportGroup('Departure', $weather?->departure, $route?->departure->value, $departureTime,
                $departureTime === null ? 'Departure time not listed' : 'Departure '.$this->timeLabel($departureTime)),
            $this->airportGroup('Destination', $weather?->destination, $route?->destination->value, $arrivalTime,
                $arrivalTime === null ? 'Arrival time not listed' : 'Arrival '.$this->timeLabel($arrivalTime)),
            $this->airportGroup('Alternate', $weather?->alternate, $route?->alternate?->value, $arrivalTime,
                $arrivalTime === null ? 'Alternate, arrival time not listed' : 'Alternate, based on arrival '.$this->timeLabel($arrivalTime)),
        ];
    }

    public function raim(): ?string
    {
        return $this->pageData?->flightPlan->weather?->raim;
    }

    /**
     * The RAIM result with its validity window as the release states it, such as "Passed, valid 1000Z–1220Z".
     */
    public function raimSummary(): ?string
    {
        $matches = [];

        if (preg_match('/^PASSED\b.*\bVALID FROM (?<from>\d{4}Z) TO (?<to>\d{4}Z)$/', $this->raim() ?? '', $matches) !== 1) {
            return null;
        }

        return "Passed, valid {$matches['from']}–{$matches['to']}";
    }

    public function hasAirportReports(): bool
    {
        return $this->pageData?->flightPlan->weather?->hasReports() ?? false;
    }

    /** @return AirportGroup */
    private function airportGroup(string $role, ?AirportWeatherData $weather, ?string $routeAirport, ?CarbonImmutable $time, string $referenceLabel): array
    {
        $tafs = $weather->tafs ?? [];
        $match = $this->tafTimeMatcher->match($tafs, $time, $this->pageData?->flightPlan->identity->flightDate);
        $reports = array_map(
            fn (array $segments): array => ['segments' => $this->labelledSegments($segments, $time)],
            $match['segments'],
        );
        [$latestIndexes, $earlierIndexes] = $this->splitByIssueTime($tafs);

        return [
            'role' => $role,
            'airport' => $weather?->airport->value ?? $routeAirport,
            'referenceLabel' => $referenceLabel,
            'nextChangeLabel' => $match['nextChangeAt'] === null ? null : 'Next change '.$this->timeLabel($match['nextChangeAt']),
            'metars' => $weather->metars ?? [],
            'tafs' => array_map(fn (int $index): array => $reports[$index], $latestIndexes),
            'earlierTafs' => array_map(fn (int $index): array => $reports[$index], $earlierIndexes),
            'earlierTafsInEffect' => in_array($match['matchedIndex'], $earlierIndexes, true),
            'tafNotice' => $time === null || $tafs === [] || $match['matchedIndex'] !== null
                ? null
                : ($match['hasUnreadable'] ? 'No readable TAF covers ' : 'No TAF covers ').$this->timeLabel($time),
        ];
    }

    /**
     * @param  list<array{text: string, emphasis: ?string, kind: ?string}>  $segments
     * @return list<TafSegment>
     */
    private function labelledSegments(array $segments, ?CarbonImmutable $time): array
    {
        $timeLabel = $time === null ? '' : $this->timeLabel($time);

        return array_map(static fn (array $segment): array => [
            ...$segment,
            'label' => match (true) {
                $segment['emphasis'] === TafTimeMatcher::PRIMARY => "In effect at {$timeLabel}: ",
                $segment['emphasis'] === TafTimeMatcher::SUPERSEDED && $segment['kind'] === 'opening' => "Opening conditions of the TAF in use at {$timeLabel}, since replaced: ",
                $segment['emphasis'] === TafTimeMatcher::SUPERSEDED => "Replaced by a later change before {$timeLabel}: ",
                $segment['emphasis'] === TafTimeMatcher::ALSO_APPLIES && $segment['kind'] === 'prob' => "Probability, active at {$timeLabel}: ",
                $segment['emphasis'] === TafTimeMatcher::ALSO_APPLIES => "Temporary, active at {$timeLabel}: ",
                default => null,
            },
        ], $segments);
    }

    private function timeLabel(CarbonImmutable $time): string
    {
        return $time->utc()->format('Hi').'Z';
    }

    /**
     * Separates the most recently issued TAFs from earlier issues, by index. Every report stays
     * current when any issue time cannot be read, so nothing is set aside on a guess.
     *
     * @param  list<string>  $tafs
     * @return array{0: list<int>, 1: list<int>}
     */
    private function splitByIssueTime(array $tafs): array
    {
        $allIndexes = array_keys($tafs);
        $issueTimes = [];

        foreach ($tafs as $taf) {
            $matches = [];

            if (preg_match('/^TAF(?:\h+(?:AMD|COR))?\h+[A-Z]{4}\h+(?<day>\d{2})(?<hour>\d{2})(?<minute>\d{2})Z\b/', $taf, $matches) !== 1) {
                return [$allIndexes, []];
            }

            $issueTimes[] = [(int) $matches['day'], ((int) $matches['hour'] * 60) + (int) $matches['minute']];
        }

        if (count($tafs) < 2) {
            return [$allIndexes, []];
        }

        $latestDay = max(array_column($issueTimes, 0));
        $minutes = array_map(
            static fn (array $issueTime): int => (($issueTime[0] < $latestDay - 15 ? $issueTime[0] + 31 : $issueTime[0]) * 1440) + $issueTime[1],
            $issueTimes,
        );
        $latest = max($minutes);

        return [
            array_values(array_filter($allIndexes, static fn (int $index): bool => $minutes[$index] === $latest)),
            array_values(array_filter($allIndexes, static fn (int $index): bool => $minutes[$index] !== $latest)),
        ];
    }
}
