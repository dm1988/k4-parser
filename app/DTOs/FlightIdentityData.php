<?php

namespace App\DTOs;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use JsonSerializable;

final readonly class FlightIdentityData implements JsonSerializable
{
    public function __construct(
        public ?string $flightNumber = null,
        public ?string $tripNumber = null,
        public ?string $recallNumber = null,
        public ?string $aircraftType = null,
        public ?string $tailNumber = null,
        public ?CarbonImmutable $flightDate = null,
        public ?string $releaseRevision = null,
    ) {}

    public static function parseFlightDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');
        } catch (InvalidFormatException) {
            return null;
        }

        return $date !== null && $date->toDateString() === $value ? $date : null;
    }

    /**
     * @return array{flightNumber: string|null, tripNumber: string|null, recallNumber: string|null, aircraftType: string|null, tailNumber: string|null, flightDate: string|null, releaseRevision: string|null}
     */
    public function toArray(): array
    {
        return [
            'flightNumber' => $this->flightNumber,
            'tripNumber' => $this->tripNumber,
            'recallNumber' => $this->recallNumber,
            'aircraftType' => $this->aircraftType,
            'tailNumber' => $this->tailNumber,
            'flightDate' => $this->flightDate?->toDateString(),
            'releaseRevision' => $this->releaseRevision,
        ];
    }

    /**
     * @return array{flightNumber: string|null, tripNumber: string|null, recallNumber: string|null, aircraftType: string|null, tailNumber: string|null, flightDate: string|null, releaseRevision: string|null}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
