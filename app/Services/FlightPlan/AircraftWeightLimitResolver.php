<?php

namespace App\Services\FlightPlan;

use App\DTOs\WeightBalance\AircraftWeightLimits;
use App\Models\Aircraft;
use App\ValueObjects\FuelQuantity;
use App\ValueObjects\WeightQuantity;
use Illuminate\Support\Str;

class AircraftWeightLimitResolver
{
    public function resolve(?string $tailNumber): AircraftWeightLimits
    {
        return $this->resolveForFlightPlan($tailNumber)['weightLimits'];
    }

    /** @return array{weightLimits: AircraftWeightLimits, reserveAdditive: ?FuelQuantity} */
    public function resolveForFlightPlan(?string $tailNumber): array
    {
        if ($tailNumber === null || trim($tailNumber) === '') {
            return ['weightLimits' => new AircraftWeightLimits, 'reserveAdditive' => null];
        }

        $aircraft = Aircraft::query()
            ->byTailNumber(Str::upper(trim($tailNumber)))
            ->first([
                'max_ramp_weight',
                'max_zero_fuel_weight',
                'max_takeoff_weight',
                'max_landing_weight',
                'model',
                'reserve_fuel_additive_lb',
            ]);

        $additive = $aircraft?->reserve_fuel_additive_lb;

        return [
            'weightLimits' => new AircraftWeightLimits(
                ramp: $this->pounds($aircraft?->max_ramp_weight),
                zeroFuel: $this->pounds($aircraft?->max_zero_fuel_weight),
                takeoff: $this->pounds($aircraft?->max_takeoff_weight),
                landing: $this->pounds($aircraft?->max_landing_weight),
            ),
            'reserveAdditive' => $aircraft !== null
                && in_array($aircraft->model, ['747-400F', '777-F', '777-300ERSF'], true)
                && is_int($additive)
                    ? FuelQuantity::pounds($additive)
                    : null,
        ];
    }

    private function pounds(mixed $amount): ?WeightQuantity
    {
        return is_int($amount) && $amount > 0
            ? WeightQuantity::pounds($amount)
            : null;
    }
}
