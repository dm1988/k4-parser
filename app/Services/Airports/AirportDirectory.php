<?php

namespace App\Services\Airports;

use App\Models\Airport;

/** Finds airports in the local table. */
final class AirportDirectory
{
    public function findByIcao(string $code): ?Airport
    {
        $code = strtoupper(trim($code));

        return $this->findMany([$code], [])[$code] ?? null;
    }

    public function findByIata(string $code): ?Airport
    {
        $code = strtoupper(trim($code));

        return $this->findMany([], [$code])[$code] ?? null;
    }

    /**
     * Uses one query. When several airports share an IATA code, the largest type wins, then the lowest ID.
     *
     * @param  list<string>  $icaos  Uppercase, four characters
     * @param  list<string>  $iatas  Uppercase, three characters
     * @return array<string, Airport> Keyed by requested code; codes without an airport are left out
     */
    public function findMany(array $icaos, array $iatas): array
    {
        $airports = Airport::query()
            ->whereIn('code_icao', $icaos)
            ->orWhereIn('code_iata', $iatas)
            ->orderByRaw("CASE type WHEN 'large_airport' THEN 0 WHEN 'medium_airport' THEN 1 WHEN 'small_airport' THEN 2 ELSE 3 END")
            ->orderBy('id')
            ->get();

        $found = [];

        foreach ($airports as $airport) {
            if (in_array($airport->code_icao, $icaos, true)) {
                $found[$airport->code_icao] ??= $airport;
            }

            if (in_array($airport->code_iata, $iatas, true)) {
                $found[$airport->code_iata] ??= $airport;
            }
        }

        return $found;
    }

    /** An empty table means the airports were never imported, not that every airport is unknown. */
    public function isEmpty(): bool
    {
        return Airport::query()->doesntExist();
    }
}
