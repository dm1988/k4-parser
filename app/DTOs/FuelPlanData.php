<?php

namespace App\DTOs;

use App\ValueObjects\FuelQuantity;
use JsonSerializable;

final readonly class FuelPlanData implements JsonSerializable
{
    public const MISSING_ALTERNATE_BURN = 'missing_alternate_burn';

    public const MISSING_AIRCRAFT_ADDITIVE = 'missing_aircraft_additive';

    public function __construct(
        public ?int $costIndex = null,
        public ?FuelQuantity $ramp = null,
        public ?FuelQuantity $taxi = null,
        public ?FuelQuantity $takeoff = null,
        public ?FuelQuantity $trip = null,
        public ?FuelQuantity $contingency = null,
        public ?FuelQuantity $alternate = null,
        public ?FuelQuantity $finalReserve = null,
        public ?FuelQuantity $estimatedLanding = null,
        public ?FuelQuantity $reserveAdditive = null,
        public ?FuelQuantity $fmsReserve = null,
        public ?string $fmsReserveUnavailableReason = null,
    ) {}

    /**
     * @return array<string, array{amount: float, unit: 'kg'|'lb'}|int|string|null>
     */
    public function toArray(): array
    {
        return [
            'costIndex' => $this->costIndex,
            'ramp' => $this->ramp?->toArray(),
            'taxi' => $this->taxi?->toArray(),
            'takeoff' => $this->takeoff?->toArray(),
            'trip' => $this->trip?->toArray(),
            'contingency' => $this->contingency?->toArray(),
            'alternate' => $this->alternate?->toArray(),
            'finalReserve' => $this->finalReserve?->toArray(),
            'estimatedLanding' => $this->estimatedLanding?->toArray(),
            'reserveAdditive' => $this->reserveAdditive?->toArray(),
            'fmsReserve' => $this->fmsReserve?->toArray(),
            'fmsReserveUnavailableReason' => $this->fmsReserveUnavailableReason,
        ];
    }

    /**
     * @return array<string, array{amount: float, unit: 'kg'|'lb'}|int|string|null>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
