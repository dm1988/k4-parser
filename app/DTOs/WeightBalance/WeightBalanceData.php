<?php

namespace App\DTOs\WeightBalance;

use App\Enums\WeightBalanceSourceStatus;
use App\ValueObjects\WeightQuantity;
use JsonSerializable;

final readonly class WeightBalanceData implements JsonSerializable
{
    public function __construct(
        public WeightBalanceFieldData $basicOperatingWeight,
        public WeightBalanceFieldData $plannedPayload,
        public WeightBalanceFieldData $plannedTakeoffFuel,
        public WeightBalanceFieldData $plannedZeroFuelWeight,
        public WeightBalanceFieldData $plannedRampWeight,
        public WeightBalanceFieldData $plannedTakeoffGrossWeight,
        public WeightBalanceFieldData $plannedEstimatedLandingWeight,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function toArray(): array
    {
        return [
            'basicOperatingWeight' => $this->basicOperatingWeight->toArray(),
            'plannedPayload' => $this->plannedPayload->toArray(),
            'plannedTakeoffFuel' => $this->plannedTakeoffFuel->toArray(),
            'plannedZeroFuelWeight' => $this->plannedZeroFuelWeight->toArray(),
            'plannedRampWeight' => $this->plannedRampWeight->toArray(),
            'plannedTakeoffGrossWeight' => $this->plannedTakeoffGrossWeight->toArray(),
            'plannedEstimatedLandingWeight' => $this->plannedEstimatedLandingWeight->toArray(),
        ];
    }

    /**
     * The same figures with extra fuel on board from engine start, such as a pilot's ramp fuel above
     * the planned amount. The extra fuel is carried to landing; zero-fuel weight does not change.
     * A negative amount removes fuel. Only confirmed figures in the given unit change.
     */
    public function withAdditionalFuel(int $amount, string $unit): self
    {
        return new self(
            basicOperatingWeight: $this->basicOperatingWeight,
            plannedPayload: $this->plannedPayload,
            plannedTakeoffFuel: $this->adjustedField($this->plannedTakeoffFuel, $amount, $unit),
            plannedZeroFuelWeight: $this->plannedZeroFuelWeight,
            plannedRampWeight: $this->adjustedField($this->plannedRampWeight, $amount, $unit),
            plannedTakeoffGrossWeight: $this->adjustedField($this->plannedTakeoffGrossWeight, $amount, $unit),
            plannedEstimatedLandingWeight: $this->adjustedField($this->plannedEstimatedLandingWeight, $amount, $unit),
        );
    }

    private function adjustedField(WeightBalanceFieldData $field, int $amount, string $unit): WeightBalanceFieldData
    {
        $plannedValue = $field->plannedValue;

        if ($plannedValue === null || $plannedValue->unit !== $unit || $plannedValue->amount + $amount < 0) {
            return $field;
        }

        return new WeightBalanceFieldData(
            plannedValue: new WeightQuantity($plannedValue->amount + $amount, $unit),
            sourceStatus: $field->sourceStatus,
            permittedLimit: $field->permittedLimit,
            limitStatus: $field->limitStatus,
            derived: $field->derived,
        );
    }

    public function hasSourceData(): bool
    {
        foreach ($this->fields() as $field) {
            if ($field->sourceStatus !== WeightBalanceSourceStatus::NotPresent) {
                return true;
            }
        }

        return false;
    }

    /** @return list<WeightBalanceFieldData> */
    private function fields(): array
    {
        return [
            $this->basicOperatingWeight,
            $this->plannedPayload,
            $this->plannedTakeoffFuel,
            $this->plannedZeroFuelWeight,
            $this->plannedRampWeight,
            $this->plannedTakeoffGrossWeight,
            $this->plannedEstimatedLandingWeight,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
