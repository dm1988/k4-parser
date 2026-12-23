<?php

namespace App\View\Presenters\FlightRelease;

use App\DTOs\Weather\AirportWeatherData;
use App\View\Models\FlightPlanPageData;

final readonly class WeatherPresenter
{
    public function __construct(private ?FlightPlanPageData $pageData) {}

    /** @return list<array{role: string, airport: ?string, metars: list<string>, tafs: list<string>, earlierTafs: list<string>}> */
    public function airportGroups(): array
    {
        $weather = $this->pageData?->flightPlan->weather;
        $route = $this->pageData?->flightPlan->route;

        return [
            $this->airportGroup('Departure', $weather?->departure, $route?->departure->value),
            $this->airportGroup('Destination', $weather?->destination, $route?->destination->value),
            $this->airportGroup('Alternate', $weather?->alternate, $route?->alternate?->value),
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

    /** @return array{role: string, airport: ?string, metars: list<string>, tafs: list<string>, earlierTafs: list<string>} */
    private function airportGroup(string $role, ?AirportWeatherData $weather, ?string $routeAirport): array
    {
        [$latestTafs, $earlierTafs] = $this->splitByIssueTime($weather->tafs ?? []);

        return [
            'role' => $role,
            'airport' => $weather?->airport->value ?? $routeAirport,
            'metars' => $weather->metars ?? [],
            'tafs' => $latestTafs,
            'earlierTafs' => $earlierTafs,
        ];
    }

    /**
     * Separates the most recently issued TAFs from earlier issues. Every report stays current
     * when any issue time cannot be read, so nothing is set aside on a guess.
     *
     * @param  list<string>  $tafs
     * @return array{0: list<string>, 1: list<string>}
     */
    private function splitByIssueTime(array $tafs): array
    {
        $issueTimes = [];

        foreach ($tafs as $taf) {
            $matches = [];

            if (preg_match('/^TAF(?:\h+(?:AMD|COR))?\h+[A-Z]{4}\h+(?<day>\d{2})(?<hour>\d{2})(?<minute>\d{2})Z\b/', $taf, $matches) !== 1) {
                return [$tafs, []];
            }

            $issueTimes[] = [(int) $matches['day'], ((int) $matches['hour'] * 60) + (int) $matches['minute']];
        }

        if (count($tafs) < 2) {
            return [$tafs, []];
        }

        $latestDay = max(array_column($issueTimes, 0));
        $minutes = array_map(
            static fn (array $issueTime): int => (($issueTime[0] < $latestDay - 15 ? $issueTime[0] + 31 : $issueTime[0]) * 1440) + $issueTime[1],
            $issueTimes,
        );
        $latest = max($minutes);
        $latestTafs = [];
        $earlierTafs = [];

        foreach ($tafs as $index => $taf) {
            if ($minutes[$index] === $latest) {
                $latestTafs[] = $taf;
            } else {
                $earlierTafs[] = $taf;
            }
        }

        return [$latestTafs, $earlierTafs];
    }
}
