<?php

namespace App\Services\FlightPlan;

use App\DTOs\AirportData;
use App\DTOs\DispatcherNoteData;
use App\DTOs\FlightIdentityData;
use App\DTOs\FlightInitData;
use App\DTOs\FlightPlanData;
use App\DTOs\GeneralDeclarationData;
use App\DTOs\ReleaseAuthorizationData;
use App\DTOs\ReleaseStatusData;
use App\DTOs\RouteData;
use App\DTOs\ScheduleData;
use App\Enums\AltitudeUnit;
use App\Enums\OperationsSpecification;
use App\ValueObjects\AirportCode;
use App\ValueObjects\InitialAltitude;
use InvalidArgumentException;
use ValueError;

class FlightPlanResultSerializer
{
    private const SCHEMA_VERSION = 1;

    public function __construct(
        private readonly FlightInitFieldNormalizer $flightInitFieldNormalizer,
        private readonly FuelPlanDataBuilder $fuelPlanDataBuilder,
        private readonly EtopsDataBuilder $etopsDataBuilder,
        private readonly MaintenanceLogDataBuilder $maintenanceLogDataBuilder,
        private readonly WeatherDataBuilder $weatherDataBuilder,
        private readonly CrewMemberDataBuilder $crewMemberDataBuilder,
        private readonly WaypointDataBuilder $waypointDataBuilder,
        private readonly TakeoffLandingReportDataBuilder $takeoffLandingReportDataBuilder,
        private readonly WeightBalanceDataBuilder $weightBalanceDataBuilder,
    ) {}

    /** @return array<string, mixed> */
    public function serialize(FlightPlanData $flightPlan): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'flight_plan_data' => $flightPlan->toArray(),
        ];
    }

    /**
     * Unversioned briefs use the original field layout, including the envelope alias.
     *
     * @param  array<string, mixed>  $result
     */
    public function deserialize(array $result): ?FlightPlanData
    {
        if (array_key_exists('schema_version', $result) && $result['schema_version'] !== self::SCHEMA_VERSION) {
            return null;
        }

        $data = $result['flight_plan_data'] ?? null;
        if (! is_array($data)) {
            return null;
        }

        try {
            return $this->flightPlan($data);
        } catch (InvalidArgumentException|ValueError) {
            return null;
        }
    }

    /** @param array<string, mixed> $data */
    private function flightPlan(array $data): FlightPlanData
    {
        $identity = $this->requiredArray($data, 'identity');
        $schedule = $this->requiredArray($data, 'schedule');
        $route = $this->requiredArray($data, 'route');

        return new FlightPlanData(
            identity: new FlightIdentityData(
                flightNumber: $this->nullableString($identity['flightNumber'] ?? null),
                tripNumber: $this->nullableString($identity['tripNumber'] ?? null),
                recallNumber: $this->nullableString($identity['recallNumber'] ?? null),
                aircraftType: $this->nullableString($identity['aircraftType'] ?? null),
                tailNumber: $this->nullableString($identity['tailNumber'] ?? null),
                flightDate: FlightIdentityData::parseFlightDate($identity['flightDate'] ?? null),
                releaseRevision: $this->nullableString($identity['releaseRevision'] ?? null),
            ),
            schedule: ScheduleData::fromArray($schedule),
            route: new RouteData(
                departure: new AirportCode($this->requiredString($route, 'departure')),
                destination: new AirportCode($this->requiredString($route, 'destination')),
                alternate: $this->airportCode($route['alternate'] ?? null),
                departureAirport: $this->airport($route['departureAirport'] ?? null),
                destinationAirport: $this->airport($route['destinationAirport'] ?? null),
                alternateAirport: $this->airport($route['alternateAirport'] ?? null),
                route: $this->nullableString($route['route'] ?? null),
                departureRunway: $this->nullableString($route['departureRunway'] ?? null),
                arrivalRunway: $this->nullableString($route['arrivalRunway'] ?? null),
                departureSid: $this->nullableString($route['departureSid'] ?? null),
                arrivalStar: $this->nullableString($route['arrivalStar'] ?? null),
                distanceNauticalMiles: is_int($route['distanceNauticalMiles'] ?? null)
                    ? $route['distanceNauticalMiles']
                    : null,
            ),
            fuelPlan: $this->fuelPlanDataBuilder->fromSerialized($data['fuelPlan'] ?? null),
            releaseStatus: ReleaseStatusData::fromArray($data['releaseStatus'] ?? null),
            maintenanceLog: $this->maintenanceLogDataBuilder->fromSerialized($data['maintenanceLog'] ?? null),
            takeoffLandingReport: $this->takeoffLandingReportDataBuilder->fromSerialized(
                $data['takeoffLandingReport'] ?? $data['envelope'] ?? null,
            ),
            flightInit: $this->flightInit($data['flightInit'] ?? null),
            etops: $this->etopsDataBuilder->fromSerialized($data['etops'] ?? null),
            weather: $this->weatherDataBuilder->fromSerialized($data['weather'] ?? null),
            weightBalance: $this->weightBalanceDataBuilder->fromSerialized($data['weightBalance'] ?? null),
            generalDeclaration: $this->generalDeclaration($data['generalDeclaration'] ?? null),
            releaseAuthorization: $this->releaseAuthorization($data['releaseAuthorization'] ?? null),
            dispatcherNotes: $this->dispatcherNotes($data['dispatcherNotes'] ?? null),
            crewMembers: $this->crewMemberDataBuilder->fromSerialized($data['crewMembers'] ?? null),
            waypoints: $this->waypointDataBuilder->fromSerialized($data['waypoints'] ?? null),
        );
    }

    /** @return list<DispatcherNoteData> */
    private function dispatcherNotes(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $notes = [];

        foreach ($value as $note) {
            $noteData = DispatcherNoteData::fromArray($note);

            if ($noteData !== null) {
                $notes[] = $noteData;
            }
        }

        return $notes;
    }

    private function generalDeclaration(mixed $value): GeneralDeclarationData
    {
        return new GeneralDeclarationData(
            sectionPresent: is_array($value) && ($value['sectionPresent'] ?? false) === true,
        );
    }

    private function releaseAuthorization(mixed $value): ReleaseAuthorizationData
    {
        $operationsSpecification = is_array($value)
            ? OperationsSpecification::tryFrom($this->nullableString($value['operationsSpecification'] ?? null) ?? '')
            : null;

        return new ReleaseAuthorizationData(
            operationsSpecification: $operationsSpecification ?? OperationsSpecification::Unknown,
        );
    }

    private function airportCode(mixed $value): ?AirportCode
    {
        try {
            return is_string($value) ? new AirportCode($value) : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function flightInit(mixed $value): ?FlightInitData
    {
        if (! is_array($value) || ($value['sectionPresent'] ?? false) !== true) {
            return null;
        }

        return new FlightInitData(
            sectionPresent: true,
            acarsInitDate: $this->flightInitFieldNormalizer->acarsInitDate($value['acarsInitDate'] ?? null),
            filedInitialAltitude: $this->initialAltitude($value['filedInitialAltitude'] ?? null),
            fmsInitialAltitude: $this->initialAltitude($value['fmsInitialAltitude'] ?? null),
        );
    }

    private function initialAltitude(mixed $value): ?InitialAltitude
    {
        if (! is_array($value)
            || ! is_int($value['value'] ?? null)
            || ! is_string($value['unit'] ?? null)
            || ! is_bool($value['isFlightLevel'] ?? null)) {
            return null;
        }

        try {
            return new InitialAltitude(
                value: $value['value'],
                unit: AltitudeUnit::from($value['unit']),
                isFlightLevel: $value['isFlightLevel'],
            );
        } catch (InvalidArgumentException|ValueError) {
            return null;
        }
    }

    private function airport(mixed $value): ?AirportData
    {
        return is_array($value) ? AirportData::fromArray($value) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function requiredArray(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (! is_array($value)) {
            throw new InvalidArgumentException("Flight plan {$key} data is required.");
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    private function requiredString(array $data, string $key): string
    {
        $value = $this->nullableString($data[$key] ?? null);

        if ($value === null) {
            throw new InvalidArgumentException("Flight plan {$key} is required.");
        }

        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
