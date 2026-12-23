<?php

namespace App\View\Presenters\FlightRelease;

use App\DTOs\FuelPlanData;
use App\DTOs\WaypointData;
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

    /** @return list<array{label: string, value: ?string, unit: ?string}> */
    public function fields(): array
    {
        $fuelPlan = $this->pageData?->flightPlan->fuelPlan;

        return [
            $this->field('Ramp', $fuelPlan?->ramp),
            $this->field('Taxi', $fuelPlan?->taxi),
            $this->field('Takeoff', $fuelPlan?->takeoff),
            $this->field('Trip', $fuelPlan?->trip),
            $this->field('Alternate', $fuelPlan?->alternate),
            $this->field('Release reserve', $fuelPlan?->finalReserve),
            $this->field('Estimated landing', $fuelPlan?->estimatedLanding),
        ];
    }

    /** @return list<array{identifier: string, displayLabel: string, kind: string, legDurationMinutes: ?int, cumulativeDurationMinutes: ?int, remainingFuel: ?string, remainingFuelCalculated: bool}> */
    public function waypoints(): array
    {
        return array_map(
            function (WaypointData $waypoint): array {
                $calculatedRemainingFuel = $this->calculatedRemainingFuel($waypoint);

                return [
                    'identifier' => $waypoint->identifier,
                    'displayLabel' => $waypoint->label(),
                    'kind' => $waypoint->kind->value,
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
     * @return array{fuelUnit: ?string, takeoffFuel: array{amount: float, unit: 'kg'|'lb'}|null, estimatedLandingFuel: array{amount: float, unit: 'kg'|'lb'}|null, waypoints: list<array{identifier: string, displayLabel: string, kind: string, coordinate: ?string, tbo: ?string, legDurationMinutes: ?int, cumulativeDurationMinutes: ?int, remainingFuel: array{amount: float, unit: 'kg'|'lb'}|null, calculatedRemainingFuel: array{amount: float, unit: 'kg'|'lb'}|null}>}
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

        return [
            'fuelUnit' => $fuelUnit,
            'takeoffFuel' => $this->pageData?->flightPlan->fuelPlan?->takeoff?->toArray(),
            'estimatedLandingFuel' => $this->pageData?->flightPlan->fuelPlan?->estimatedLanding?->toArray(),
            'waypoints' => array_map(
                fn (WaypointData $waypoint): array => [
                    'identifier' => $waypoint->identifier,
                    'displayLabel' => $waypoint->label(),
                    'kind' => $waypoint->kind->value,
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

    /** @return array{label: string, value: ?string, unit: ?string} */
    private function field(string $label, ?FuelQuantity $quantity): array
    {
        if ($quantity === null) {
            return ['label' => $label, 'value' => null, 'unit' => null];
        }

        return [
            'label' => $label,
            'value' => $quantity->unit === 'lb'
                ? Number::format($quantity->amount / 1000, precision: 1)
                : Number::format($quantity->amount),
            'unit' => $quantity->unit === 'lb' ? 'k lbs' : Str::upper($quantity->unit),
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
