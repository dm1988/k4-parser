<?php

namespace App\Services\PilotSchedule;

use App\Models\Airline;
use App\Models\User;

/**
 * IATA/ICAO carrier equivalence from the airline registry, such as `K4` and `CKS`, and,
 * when a pilot is given, from the airline codes on their profile (or the configured
 * schedule codes when the profile leaves them blank). A code without either only matches
 * itself.
 */
class CarrierAliases
{
    /**
     * @param  iterable<?string>  $codes
     * @return array<string, list<string>>
     */
    public function groups(iterable $codes, ?User $user = null): array
    {
        $codes = collect($codes)->filter()->map(static fn (string $code): string => strtoupper($code))->unique()->values();
        $groups = $codes->mapWithKeys(static fn (string $code): array => [$code => [$code]])->all();

        if ($codes->isEmpty()) {
            return $groups;
        }

        $airlines = Airline::query()->where(fn ($query) => $query->whereIn('iata_code', $codes)->orWhereIn('icao_code', $codes))->get(['iata_code', 'icao_code'])
            ->map(static fn (Airline $airline): array => [(string) $airline->iata_code, (string) $airline->icao_code])
            ->when($user !== null, fn ($pairs) => $pairs->push(self::profilePair($user)));

        foreach ($airlines as $pair) {
            $aliases = array_values(array_filter(array_map(static fn (string $code): string => strtoupper(trim($code)), $pair)));

            foreach ($aliases as $alias) {
                if (isset($groups[$alias])) {
                    $groups[$alias] = array_values(array_unique([...$groups[$alias], ...$aliases]));
                }
            }
        }

        return $groups;
    }

    /**
     * Whether two carrier codes name the same airline. An unknown carrier on either side is
     * not a contradiction, so it counts as compatible.
     *
     * @param  array<string, list<string>>  $groups  From `groups()`, covering both codes.
     */
    public static function compatible(?string $first, ?string $second, array $groups): bool
    {
        if ($first === null || $second === null) {
            return true;
        }

        $first = strtoupper($first);
        $second = strtoupper($second);

        return $first === $second || in_array($second, $groups[$first] ?? [$first], true);
    }

    /**
     * The pilot's own airline codes, as the schedule parsers read them.
     *
     * @return array{0: string, 1: string}
     */
    private static function profilePair(User $user): array
    {
        return [
            filled($user->airline_iata_code) ? (string) $user->airline_iata_code : (string) config('schedule.airline_codes.iata'),
            filled($user->airline_icao_code) ? (string) $user->airline_icao_code : (string) config('schedule.airline_codes.icao'),
        ];
    }
}
