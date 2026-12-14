<?php

namespace App\Services\FlightPlan;

use App\DTOs\FuelPlanData;
use App\ValueObjects\FuelQuantity;

class CalculateFmsReserveFuel
{
    /** @return array{quantity: ?FuelQuantity, unavailableReason: ?string} */
    public function handle(?FuelQuantity $alternateBurn, ?FuelQuantity $reserveAdditive): array
    {
        if ($alternateBurn === null) {
            return ['quantity' => null, 'unavailableReason' => FuelPlanData::MISSING_ALTERNATE_BURN];
        }

        if ($reserveAdditive === null) {
            return ['quantity' => null, 'unavailableReason' => FuelPlanData::MISSING_AIRCRAFT_ADDITIVE];
        }

        return [
            'quantity' => FuelQuantity::pounds(
                $alternateBurn->toPounds()->amount + $reserveAdditive->toPounds()->amount,
            ),
            'unavailableReason' => null,
        ];
    }
}
