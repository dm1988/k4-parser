<?php

namespace App\View\Presenters\FlightRelease;

use App\DTOs\FuelPlanData;
use App\DTOs\WaypointData;
use App\DTOs\WeightBalance\WeightBalanceFieldData;
use App\ValueObjects\FuelQuantity;
use App\View\Models\FlightPlanPageData;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

final readonly class FuelPresenter
{
    public function __construct(private ?FlightPlanPageData $pageData) {}

    /** @return array{value: string, unit: string, accessibleLabel: string, taxiLabel: ?string}|null */
    public function overviewRampFuel(): ?array
    {
        $fuelPlan = $this->pageData?->flightPlan->fuelPlan;

        if ($fuelPlan?->ramp === null) {
            return null;
        }

        $rampFuel = $fuelPlan->ramp;
        $taxiFuel = $fuelPlan->taxi;

        return [
            'value' => $rampFuel->unit === 'lb'
                ? Number::format($rampFuel->amount / 1000, precision: 1)
                : Number::format($rampFuel->amount),
            'unit' => $rampFuel->unit === 'lb' ? 'k lbs' : 'kg',
            'accessibleLabel' => 'Ramp fuel: '.Number::format($rampFuel->amount).' '.($rampFuel->unit === 'lb' ? 'pounds' : 'kilograms'),
            'taxiLabel' => $taxiFuel === null ? null : ($taxiFuel->unit === 'lb'
                ? Number::format($taxiFuel->amount / 1000, precision: 1).'k lbs taxi fuel'
                : Number::format($taxiFuel->amount).' kg taxi fuel'),
        ];
    }

    /** @return array{value: string, unit: string, accessibleLabel: string, takeoffLabel: ?string}|null */
    public function userRampFuel(): ?array
    {
        $userRampFuel = $this->pageData?->userRampFuel;

        if ($userRampFuel === null) {
            return null;
        }

        $takeoffFuel = $this->userTakeoffFuel();

        return [
            'value' => $userRampFuel->unit === 'lb'
                ? Number::format($userRampFuel->amount / 1000, precision: 1)
                : Number::format($userRampFuel->amount),
            'unit' => $userRampFuel->unit === 'lb' ? 'k lbs' : 'kg',
            'accessibleLabel' => 'Your ramp fuel: '.Number::format($userRampFuel->amount).' '.($userRampFuel->unit === 'lb' ? 'pounds' : 'kilograms'),
            'takeoffLabel' => $takeoffFuel === null ? null : $this->formatFuel($takeoffFuel).' at takeoff',
        ];
    }

    /**
     * The pilot's ramp fuel as a plain number for editing, in the release's ramp fuel unit.
     */
    public function userRampFuelEntry(): string
    {
        $userRampFuel = $this->pageData?->userRampFuel;

        return $userRampFuel === null ? '' : (string) (int) $userRampFuel->amount;
    }

    public function userRampFuelUnit(): ?string
    {
        $unit = $this->pageData?->flightPlan->fuelPlan?->ramp?->unit;

        return $unit === null ? null : Str::upper($unit);
    }

    /**
     * Cautions for the pilot's ramp fuel: below the planned ramp fuel, or extra fuel that takes a
     * weight and balance figure over its structural limit.
     *
     * @return list<string>
     */
    public function userRampFuelCautions(): array
    {
        $userRampFuel = $this->pageData?->userRampFuel;
        $plannedRampFuel = $this->pageData?->flightPlan->fuelPlan?->ramp;

        if ($userRampFuel === null || $plannedRampFuel === null) {
            return [];
        }

        $cautions = [];
        $difference = $this->pageData->userRampFuelDifference() ?? 0;

        if ($difference < 0) {
            $cautions[] = 'Below planned ramp fuel by '.Number::format(abs($difference)).' '.Str::upper($userRampFuel->unit).'.';
        }

        $weightBalance = $this->pageData->weightBalance();

        if ($weightBalance === null) {
            return $cautions;
        }

        foreach ([
            'Ramp weight' => $weightBalance->plannedRampWeight,
            'Takeoff gross weight' => $weightBalance->plannedTakeoffGrossWeight,
            'Estimated landing weight' => $weightBalance->plannedEstimatedLandingWeight,
        ] as $label => $field) {
            $caution = $this->limitExceededCaution($label, $field);

            if ($caution !== null) {
                $cautions[] = $caution;
            }
        }

        return $cautions;
    }

    private function limitExceededCaution(string $label, WeightBalanceFieldData $field): ?string
    {
        $plannedValue = $field->plannedValue;
        $limit = $field->permittedLimit;

        if ($plannedValue === null || $limit === null || $plannedValue->unit !== $limit->unit
            || $plannedValue->amount <= $limit->amount) {
            return null;
        }

        $unit = Str::upper($plannedValue->unit);

        return $label.' '.Number::format($plannedValue->amount).' '.$unit
            .' exceeds the '.Number::format($limit->amount).' '.$unit
            .' limit by '.Number::format($plannedValue->amount - $limit->amount).' '.$unit.'.';
    }

    /**
     * The pilot's ramp fuel minus the release's taxi fuel.
     */
    private function userTakeoffFuel(): ?FuelQuantity
    {
        $userRampFuel = $this->pageData?->userRampFuel;
        $taxiFuel = $this->pageData?->flightPlan->fuelPlan?->taxi;

        if ($userRampFuel === null || $taxiFuel === null || $taxiFuel->unit !== $userRampFuel->unit
            || $taxiFuel->amount >= $userRampFuel->amount) {
            return null;
        }

        return new FuelQuantity($userRampFuel->amount - $taxiFuel->amount, $userRampFuel->unit);
    }

    public function alternateBurn(): ?string
    {
        return $this->formatFuel($this->pageData?->flightPlan->fuelPlan?->alternate);
    }

    public function fmsReserve(): ?string
    {
        $reserve = $this->pageData?->flightPlan->fuelPlan?->fmsReserve;

        return $reserve === null
            ? null
            : Number::format($reserve->toPounds()->amount / 1000, precision: 1).' k lbs';
    }

    public function fmsReserveEmptyText(): string
    {
        $fuelPlan = $this->pageData?->flightPlan->fuelPlan;

        if ($fuelPlan?->alternate === null) {
            return 'Alternate burn not present in this release';
        }

        return match ($fuelPlan->fmsReserveUnavailableReason) {
            FuelPlanData::MISSING_AIRCRAFT_ADDITIVE => 'Aircraft reserve additive unavailable',
            default => 'Unavailable for this saved release',
        };
    }

    /**
     * Release fuel fields. Ramp and takeoff also carry the pilot's figures, when a ramp fuel was entered.
     *
     * @return list<array{label: string, value: ?string, unit: ?string, userValue: ?string}>
     */
    public function fields(): array
    {
        $fuelPlan = $this->pageData?->flightPlan->fuelPlan;

        return [
            $this->field('Ramp', $fuelPlan?->ramp, $this->pageData?->userRampFuel),
            $this->field('Taxi', $fuelPlan?->taxi),
            $this->field('Takeoff', $fuelPlan?->takeoff, $this->userTakeoffFuel()),
            $this->field('Trip', $fuelPlan?->trip),
            $this->field('Alternate', $fuelPlan?->alternate),
            $this->field('Release reserve', $fuelPlan?->finalReserve),
            $this->field('Estimated landing', $fuelPlan?->estimatedLanding),
        ];
    }

    /** @return list<array{identifier: string, displayLabel: string, kind: string, isEtopsBoundary: bool, legDurationMinutes: ?int, cumulativeDurationMinutes: ?int, remainingFuel: ?string, remainingFuelCalculated: bool}> */
    public function waypoints(): array
    {
        return array_map(
            function (WaypointData $waypoint): array {
                $calculatedRemainingFuel = $this->calculatedRemainingFuel($waypoint);

                return [
                    'identifier' => $waypoint->identifier,
                    'displayLabel' => $waypoint->label(),
                    'kind' => $waypoint->kind->value,
                    'isEtopsBoundary' => $waypoint->kind->isEtopsBoundary(),
                    'legDurationMinutes' => $waypoint->legDurationMinutes,
                    'cumulativeDurationMinutes' => $waypoint->cumulativeDurationMinutes,
                    'remainingFuel' => $this->formatFuel($waypoint->remainingFuel ?? $calculatedRemainingFuel),
                    'remainingFuelCalculated' => $calculatedRemainingFuel !== null,
                ];
            },
            $this->pageData?->flightPlan->waypoints ?? [],
        );
    }

    /**
     * @return array{fuelUnit: ?string, takeoffFuel: array{amount: float, unit: 'kg'|'lb'}|null, startingFobPrefill: ?string, startingFobPrefillNote: ?string, estimatedLandingFuel: array{amount: float, unit: 'kg'|'lb'}|null, waypoints: list<array{identifier: string, displayLabel: string, kind: string, isEtopsBoundary: bool, coordinate: ?string, tbo: ?string, legDurationMinutes: ?int, cumulativeDurationMinutes: ?int, remainingFuel: array{amount: float, unit: 'kg'|'lb'}|null, calculatedRemainingFuel: array{amount: float, unit: 'kg'|'lb'}|null}>}
     */
    public function calculatorData(): array
    {
        $waypoints = $this->pageData?->flightPlan->waypoints ?? [];
        $fuelUnit = $this->pageData?->flightPlan->fuelPlan?->takeoff?->unit;

        if ($fuelUnit === null) {
            foreach ($waypoints as $waypoint) {
                if ($waypoint->remainingFuel !== null) {
                    $fuelUnit = $waypoint->remainingFuel->unit;

                    break;
                }
            }
        }

        $userTakeoffFuel = $fuelUnit === null || $this->userTakeoffFuel()?->unit !== $fuelUnit
            ? null
            : $this->userTakeoffFuel();

        return [
            'fuelUnit' => $fuelUnit,
            'takeoffFuel' => $this->pageData?->flightPlan->fuelPlan?->takeoff?->toArray(),
            'startingFobPrefill' => $userTakeoffFuel === null ? null : (string) (int) round($userTakeoffFuel->amount),
            'startingFobPrefillNote' => $userTakeoffFuel === null ? null : 'Prefilled from your '
                .$this->pageData?->userRampFuel?->format().' ramp fuel minus '
                .$this->pageData?->flightPlan->fuelPlan?->taxi?->format().' taxi fuel.',
            'estimatedLandingFuel' => $this->pageData?->flightPlan->fuelPlan?->estimatedLanding?->toArray(),
            'waypoints' => array_map(
                fn (WaypointData $waypoint): array => [
                    'identifier' => $waypoint->identifier,
                    'displayLabel' => $waypoint->label(),
                    'kind' => $waypoint->kind->value,
                    'isEtopsBoundary' => $waypoint->kind->isEtopsBoundary(),
                    'coordinate' => $waypoint->coordinate,
                    'tbo' => $waypoint->tbo,
                    'legDurationMinutes' => $waypoint->legDurationMinutes,
                    'cumulativeDurationMinutes' => $waypoint->cumulativeDurationMinutes,
                    'remainingFuel' => $waypoint->remainingFuel?->toArray(),
                    'calculatedRemainingFuel' => $this->calculatedRemainingFuel($waypoint)?->toArray(),
                ],
                $waypoints,
            ),
        ];
    }

    /**
     * Remaining fuel for a waypoint the release lists with planned burn (TBO) but no remaining fuel:
     * takeoff fuel minus that burn, rounded to the 100-unit precision the release uses.
     */
    private function calculatedRemainingFuel(WaypointData $waypoint): ?FuelQuantity
    {
        $takeoffFuel = $this->pageData?->flightPlan->fuelPlan?->takeoff;

        if ($waypoint->remainingFuel !== null || $takeoffFuel === null
            || $waypoint->tbo === null || preg_match('/^\d{4}$/', $waypoint->tbo) !== 1) {
            return null;
        }

        $remainingFuel = round(($takeoffFuel->amount - ((int) $waypoint->tbo * 100)) / 100) * 100;

        return $remainingFuel >= 0 ? new FuelQuantity($remainingFuel, $takeoffFuel->unit) : null;
    }

    /** @return array{label: string, value: ?string, unit: ?string, userValue: ?string} */
    private function field(string $label, ?FuelQuantity $quantity, ?FuelQuantity $userQuantity = null): array
    {
        if ($quantity === null) {
            return ['label' => $label, 'value' => null, 'unit' => null, 'userValue' => null];
        }

        return [
            'label' => $label,
            'value' => $quantity->unit === 'lb'
                ? Number::format($quantity->amount / 1000, precision: 1)
                : Number::format($quantity->amount),
            'unit' => $quantity->unit === 'lb' ? 'k lbs' : Str::upper($quantity->unit),
            'userValue' => $this->formatFuel($userQuantity),
        ];
    }

    private function formatFuel(?FuelQuantity $quantity): ?string
    {
        if ($quantity === null) {
            return null;
        }

        return $quantity->unit === 'lb'
            ? Number::format($quantity->amount / 1000, precision: 1).' k lbs'
            : Number::format($quantity->amount).' '.Str::upper($quantity->unit);
    }
}
