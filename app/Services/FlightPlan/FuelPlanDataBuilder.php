<?php

namespace App\Services\FlightPlan;

use App\DTOs\FuelPlanData;
use App\DTOs\ParsedFlightPlanData;
use App\ValueObjects\FuelQuantity;

class FuelPlanDataBuilder
{
    public function __construct(
        private readonly FuelPlanFieldNormalizer $fuelPlanFieldNormalizer,
        private readonly CalculateFmsReserveFuel $calculateFmsReserveFuel,
    ) {}

    public function fromExtracted(ParsedFlightPlanData $parsed, ?FuelQuantity $reserveAdditive): ?FuelPlanData
    {
        $fuel = $parsed->fuel;

        if (array_filter($fuel, static fn (mixed $value): bool => $value !== null) === []) {
            return null;
        }

        $alternateBurn = $this->fuelQuantity($fuel['alternate'] ?? null);
        $fmsReserve = $this->calculateFmsReserveFuel->handle($alternateBurn, $reserveAdditive);

        return new FuelPlanData(
            costIndex: $this->fuelPlanFieldNormalizer->costIndex($fuel['cost_index'] ?? null),
            ramp: $this->fuelQuantity($fuel['ramp'] ?? null),
            taxi: $this->fuelQuantity($fuel['taxi'] ?? null),
            takeoff: $this->fuelQuantity($fuel['takeoff'] ?? null),
            trip: $this->fuelQuantity($fuel['trip'] ?? null),
            contingency: $this->fuelQuantity($fuel['contingency'] ?? null),
            alternate: $alternateBurn,
            finalReserve: $this->fuelQuantity($fuel['final_reserve'] ?? null),
            estimatedLanding: $this->fuelQuantity($fuel['estimated_landing'] ?? null),
            reserveAdditive: $reserveAdditive,
            fmsReserve: $fmsReserve['quantity'],
            fmsReserveUnavailableReason: $fmsReserve['unavailableReason'],
        );
    }

    /** @param array{amount: float, unit: string}|null $fuel */
    private function fuelQuantity(?array $fuel): ?FuelQuantity
    {
        return $fuel === null ? null : new FuelQuantity($fuel['amount'], $fuel['unit']);
    }

    public function fromSerialized(mixed $data): ?FuelPlanData
    {
        if (! is_array($data)) {
            return null;
        }

        $quantities = [
            'costIndex' => $this->fuelPlanFieldNormalizer->costIndex($data['costIndex'] ?? null),
            'ramp' => FuelQuantity::fromArray($data['ramp'] ?? null),
            'taxi' => FuelQuantity::fromArray($data['taxi'] ?? null),
            'takeoff' => FuelQuantity::fromArray($data['takeoff'] ?? null),
            'trip' => FuelQuantity::fromArray($data['trip'] ?? null),
            'contingency' => FuelQuantity::fromArray($data['contingency'] ?? null),
            'alternate' => FuelQuantity::fromArray($data['alternate'] ?? null),
            'finalReserve' => FuelQuantity::fromArray($data['finalReserve'] ?? null),
            'estimatedLanding' => FuelQuantity::fromArray($data['estimatedLanding'] ?? null),
            'reserveAdditive' => FuelQuantity::fromArray($data['reserveAdditive'] ?? null),
            'fmsReserve' => FuelQuantity::fromArray($data['fmsReserve'] ?? null),
            'fmsReserveUnavailableReason' => in_array($data['fmsReserveUnavailableReason'] ?? null, [FuelPlanData::MISSING_ALTERNATE_BURN, FuelPlanData::MISSING_AIRCRAFT_ADDITIVE], true)
                ? $data['fmsReserveUnavailableReason']
                : null,
        ];

        if (array_filter($quantities, static fn (mixed $value): bool => $value !== null) === []) {
            return null;
        }

        return new FuelPlanData(...$quantities);
    }
}
