<?php

namespace App\Actions\FlightPlan;

use App\Models\User;
use App\Services\Infrastructure\FlightPlanResultStore;
use App\ValueObjects\FuelQuantity;
use App\View\Models\FlightPlanPageData;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveUserRampFuel
{
    /**
     * A reasonable entry is within this ratio of the planned ramp fuel, matching the offline fuel
     * calculator's check for entries far from the release value.
     */
    private const REASONABLE_RATIO = 2;

    public function __construct(private readonly FlightPlanResultStore $resultStore) {}

    /**
     * Saves the pilot's ramp fuel for the brief, or clears it when the entry is blank.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $flightPlanKey, FlightPlanPageData $pageData, string $entry): ?FuelQuantity
    {
        $rampFuel = trim($entry) === '' ? null : $this->validatedRampFuel($pageData, $entry);

        if (! $this->resultStore->saveUserRampFuel($user, $flightPlanKey, $rampFuel === null ? null : (int) $rampFuel->amount)) {
            throw ValidationException::withMessages([
                'userRampFuelEntry' => 'This brief was replaced or cleared. Reload to continue.',
            ]);
        }

        return $rampFuel;
    }

    private function validatedRampFuel(FlightPlanPageData $pageData, string $entry): FuelQuantity
    {
        $plannedRampFuel = $pageData->flightPlan->fuelPlan?->ramp;

        if ($plannedRampFuel === null) {
            throw ValidationException::withMessages([
                'userRampFuelEntry' => 'This release has no planned ramp fuel to compare against.',
            ]);
        }

        $rampFuel = FuelQuantity::fromPilotEntry($entry, $plannedRampFuel->unit);

        if ($rampFuel === null) {
            throw ValidationException::withMessages([
                'userRampFuelEntry' => 'Enter ramp fuel as a number.',
            ]);
        }

        $rampFuel = new FuelQuantity(round($rampFuel->amount), $rampFuel->unit);
        $minimum = (int) ceil($plannedRampFuel->amount / self::REASONABLE_RATIO);
        $maximum = (int) floor($plannedRampFuel->amount * self::REASONABLE_RATIO);

        if ($rampFuel->amount < $minimum || $rampFuel->amount > $maximum) {
            throw ValidationException::withMessages([
                'userRampFuelEntry' => 'Enter ramp fuel between '.$this->formatAmount($minimum, $rampFuel->unit)
                    .' and '.$this->formatAmount($maximum, $rampFuel->unit).'.',
            ]);
        }

        return $rampFuel;
    }

    private function formatAmount(int|float $amount, string $unit): string
    {
        return Number::format($amount).' '.Str::upper($unit);
    }
}
