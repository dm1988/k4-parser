<?php

namespace App\Services\Schedule;

use App\DTOs\AirportResolution;
use App\Services\Clients\AirportLookupClient;
use App\Services\Infrastructure\AirportCodeCache;
use App\ValueObjects\AirportCode;
use InvalidArgumentException;
use Throwable;

final class AirportResolver
{
    public function __construct(
        private readonly AirportLookupClient $client,
        private readonly AirportCodeCache $cache,
    ) {}

    /**
     * @param  iterable<string>  $codes
     * @return array<string, AirportResolution>
     */
    public function resolveMany(iterable $codes, bool $allowRemote = true): array
    {
        $validCodes = collect($codes)
            ->map(static function (string $code): ?AirportCode {
                try {
                    return AirportCode::from($code);
                } catch (InvalidArgumentException) {
                    return null;
                }
            })
            ->filter()
            ->unique(static fn (AirportCode $code): string => $code->value);

        $cached = [];
        $uncached = [];

        foreach ($validCodes as $airportCode) {
            $code = $airportCode->value;
            $cached[$code] = $this->cache->get($code);

            if ($cached[$code] === null) {
                $uncached[] = $code;
            }
        }

        if (! $allowRemote) {
            return array_filter($cached);
        }

        $lookups = [];
        if ($uncached !== []) {
            try {
                $lookups = $this->client->resolveByCodes($uncached);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $resolved = [];
        foreach ($cached as $code => $resolution) {
            if ($resolution === null) {
                $resolution = $lookups[$code] ?? AirportResolution::unavailable($code);
                $this->cache->put($resolution);
            }

            $resolved[$code] = $resolution;
        }

        return $resolved;
    }
}
