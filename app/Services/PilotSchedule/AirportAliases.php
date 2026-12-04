<?php

namespace App\Services\PilotSchedule;

use App\Services\Infrastructure\AirportCodeCache;

/**
 * Equivalent airport codes from already-resolved airport data, so matching and search never
 * trigger a remote lookup. An exact source code always matches itself.
 */
class AirportAliases
{
    public function __construct(private AirportCodeCache $airportCodes) {}

    /**
     * @return list<string>
     */
    public function for(string ...$codes): array
    {
        $aliases = [];

        foreach ($codes as $code) {
            $code = strtoupper(trim($code));
            $resolution = $this->airportCodes->get($code);
            $aliases = [...$aliases, $code, $resolution?->airport?->iata, $resolution?->airport?->icao];
        }

        return array_values(array_unique(array_filter($aliases, static fn (?string $value): bool => $value !== null && $value !== '')));
    }
}
