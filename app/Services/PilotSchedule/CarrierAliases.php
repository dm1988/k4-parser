<?php

namespace App\Services\PilotSchedule;

use App\Models\Airline;

/**
 * IATA/ICAO carrier equivalence from the airline registry, such as `K4` and `CKS`. A code
 * without a registry entry only matches itself.
 */
class CarrierAliases
{
    /**
     * @param  iterable<?string>  $codes
     * @return array<string, list<string>>
     */
    public function groups(iterable $codes): array
    {
        $codes = collect($codes)->filter()->map(static fn (string $code): string => strtoupper($code))->unique()->values();
        $groups = $codes->mapWithKeys(static fn (string $code): array => [$code => [$code]])->all();

        if ($codes->isEmpty()) {
            return $groups;
        }

        $airlines = Airline::query()->where(fn ($query) => $query->whereIn('iata_code', $codes)->orWhereIn('icao_code', $codes))->get(['iata_code', 'icao_code']);

        foreach ($airlines as $airline) {
            $aliases = array_values(array_filter([strtoupper((string) $airline->iata_code), strtoupper((string) $airline->icao_code)]));

            foreach ($aliases as $alias) {
                if (isset($groups[$alias])) {
                    $groups[$alias] = array_values(array_unique([...$groups[$alias], ...$aliases]));
                }
            }
        }

        return $groups;
    }
}
