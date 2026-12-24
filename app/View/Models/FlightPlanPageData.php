<?php

namespace App\View\Models;

use App\DTOs\FlightPlanData;
use App\DTOs\WeightBalance\WeightBalanceData;
use App\Enums\EtopsApplicability;
use App\Enums\FlightPlanTask;
use App\Enums\FlightPlanTaskAvailability;
use App\ValueObjects\FuelQuantity;

final readonly class FlightPlanPageData
{
    public function __construct(
        public FlightPlanData $flightPlan,
        public ?FuelQuantity $userRampFuel = null,
    ) {}

    /**
     * The ramp fuel the pilot entered, or the release's planned ramp fuel when none was entered.
     */
    public function rampFuel(): ?FuelQuantity
    {
        return $this->userRampFuel ?? $this->flightPlan->fuelPlan?->ramp;
    }

    /**
     * The pilot's ramp fuel minus the planned ramp fuel, rounded to whole units; null when none was entered.
     */
    public function userRampFuelDifference(): ?int
    {
        $plannedRampFuel = $this->flightPlan->fuelPlan?->ramp;

        if ($this->userRampFuel === null || $plannedRampFuel === null) {
            return null;
        }

        return (int) round($this->userRampFuel->amount - $plannedRampFuel->amount);
    }

    /**
     * Release weights, carrying the pilot's extra or reduced ramp fuel when one was entered.
     */
    public function weightBalance(): ?WeightBalanceData
    {
        $weightBalance = $this->flightPlan->weightBalance;
        $difference = $this->userRampFuelDifference();

        if ($weightBalance === null || $difference === null || $difference === 0) {
            return $weightBalance;
        }

        return $weightBalance->withAdditionalFuel($difference, $this->userRampFuel->unit);
    }

    /** @return array<string, FlightPlanTaskAvailability> */
    public function taskAvailability(): array
    {
        $availability = [];

        foreach (FlightPlanTask::cases() as $task) {
            $availability[$task->value] = $this->availabilityFor($task);
        }

        return $availability;
    }

    public function availabilityFor(FlightPlanTask $task): FlightPlanTaskAvailability
    {
        return match ($task) {
            FlightPlanTask::Overview,
            FlightPlanTask::JeppPdPro,
            FlightPlanTask::MaintenanceLog,
            FlightPlanTask::Envelope,
            FlightPlanTask::DelayReporting,
            FlightPlanTask::Fms => FlightPlanTaskAvailability::Available,
            FlightPlanTask::ReviewMelCdl => $this->flightPlan->maintenanceLog?->sectionPresent === true
                || ($this->flightPlan->maintenanceLog->items ?? []) !== []
                ? FlightPlanTaskAvailability::Available
                : FlightPlanTaskAvailability::NotPresent,
            FlightPlanTask::FlightInit => $this->flightPlan->flightInit !== null || $this->flightPlan->crewMembers !== []
                ? FlightPlanTaskAvailability::Available
                : FlightPlanTaskAvailability::NotPresent,
            FlightPlanTask::SlotTimes => $this->flightPlan->schedule->slots === []
                ? FlightPlanTaskAvailability::NotPresent
                : FlightPlanTaskAvailability::Available,
            FlightPlanTask::FuelScore => $this->flightPlan->fuelPlan === null && $this->flightPlan->waypoints === []
                ? FlightPlanTaskAvailability::NotPresent
                : FlightPlanTaskAvailability::Available,
            FlightPlanTask::Etops => $this->etopsAvailability(),
            FlightPlanTask::Weather => $this->flightPlan->weather === null
                ? FlightPlanTaskAvailability::NotPresent
                : FlightPlanTaskAvailability::Available,
            FlightPlanTask::WeightAndBalance => $this->flightPlan->weightBalance?->hasSourceData() === true
                ? FlightPlanTaskAvailability::Available
                : FlightPlanTaskAvailability::NotPresent,
            FlightPlanTask::Notes => $this->flightPlan->dispatcherNotes === []
                ? FlightPlanTaskAvailability::NotPresent
                : FlightPlanTaskAvailability::Available,
        };
    }

    public function hasEtopsData(): bool
    {
        $etops = $this->flightPlan->etops;

        return $etops !== null && (
            $etops->ratingMinutes !== null
            || $etops->entryPoint !== null
            || $etops->equalTimePoints !== []
            || $etops->exitPoint !== null
        );
    }

    private function etopsAvailability(): FlightPlanTaskAvailability
    {
        if ($this->hasEtopsData()) {
            return FlightPlanTaskAvailability::Available;
        }

        if ($this->flightPlan->etops?->applicability === EtopsApplicability::ConfirmedNonEtops) {
            return FlightPlanTaskAvailability::NotPresent;
        }

        return $this->flightPlan->etops?->sectionPresent === true
            ? FlightPlanTaskAvailability::NotSupported
            : FlightPlanTaskAvailability::NotPresent;
    }
}
