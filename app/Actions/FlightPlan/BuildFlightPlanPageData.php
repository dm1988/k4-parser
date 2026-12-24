<?php

namespace App\Actions\FlightPlan;

use App\Services\FlightPlan\FlightPlanResultSerializer;
use App\ValueObjects\FuelQuantity;
use App\View\Models\FlightPlanPageData;

class BuildFlightPlanPageData
{
    public function __construct(private readonly FlightPlanResultSerializer $serializer) {}

    /**
     * @param  array<string, mixed>|null  $result
     * @param  int|null  $userRampFuel  The pilot's ramp fuel, in the release's ramp fuel unit.
     */
    public function handle(?array $result, ?int $userRampFuel = null): ?FlightPlanPageData
    {
        $flightPlan = $result === null ? null : $this->serializer->deserialize($result);

        if ($flightPlan === null) {
            return null;
        }

        $plannedRampFuel = $flightPlan->fuelPlan?->ramp;

        return new FlightPlanPageData(
            flightPlan: $flightPlan,
            userRampFuel: $userRampFuel === null || $plannedRampFuel === null
                ? null
                : new FuelQuantity($userRampFuel, $plannedRampFuel->unit),
        );
    }
}
