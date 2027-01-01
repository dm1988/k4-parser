<?php

namespace App\Services\Clients;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Exceptions\AirportResolutionException;
use App\Models\Airport;
use App\Services\Airports\AirportDirectory;
use App\ValueObjects\AirportCode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PDOException;

/** Resolves airport codes from the local airports table. */
class AirportLookupClient
{
    public function __construct(private readonly AirportDirectory $airports) {}

    /**
     * Look up an airport by its 3-letter IATA code.
     */
    public function lookupByIata(string $iata): ?AirportData
    {
        return $this->lookup($iata, 3, false);
    }

    /**
     * Look up an airport by its 4-letter ICAO code.
     */
    public function lookupByIcao(string $icao): ?AirportData
    {
        return $this->lookup($icao, 4, false);
    }

    public function lookupByIataOrFail(string $iata): ?AirportData
    {
        return $this->lookup($iata, 3, true);
    }

    public function lookupByIcaoOrFail(string $icao): ?AirportData
    {
        return $this->lookup($icao, 4, true);
    }

    /**
     * @param  list<string>  $icaos
     * @return array<string, AirportResolution>
     */
    public function resolveByIcaos(array $icaos): array
    {
        return $this->resolveByCodes(array_values(array_filter(
            $icaos,
            static fn (string $icao): bool => strlen(trim($icao)) === 4,
        )));
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, AirportResolution>
     */
    public function resolveByCodes(array $codes): array
    {
        $airportCodes = $this->validCodes($codes);

        try {
            return $this->resolve($airportCodes);
        } catch (PDOException $exception) {
            $this->logFailure($airportCodes, $exception);

            return array_map(
                static fn (AirportCode $code): AirportResolution => AirportResolution::unavailable($code->value),
                $airportCodes,
            );
        }
    }

    private function lookup(string $code, int $length, bool $throwOnUnavailable): ?AirportData
    {
        $airportCodes = strlen(trim($code)) === $length ? $this->validCodes([$code]) : [];

        try {
            $resolution = Arr::first($this->resolve($airportCodes));
        } catch (PDOException $exception) {
            $this->logFailure($airportCodes, $exception);

            if ($throwOnUnavailable) {
                throw AirportResolutionException::providerUnavailable($exception);
            }

            return null;
        }

        if ($throwOnUnavailable && $resolution?->isUnavailable()) {
            throw AirportResolutionException::providerUnavailable();
        }

        return $resolution?->airport;
    }

    /**
     * @param  array<string, AirportCode>  $codes
     * @return array<string, AirportResolution>
     *
     * @throws PDOException
     */
    private function resolve(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        [$iatas, $icaos] = collect($codes)->partition(static fn (AirportCode $code): bool => $code->isIata());
        $airports = $this->airports->findMany($icaos->keys()->all(), $iatas->keys()->all());
        $notImported = $airports === [] && $this->airports->isEmpty();

        if ($notImported) {
            Log::error('Airport lookup failed because the airports table is empty. Run airports:import.');
        }

        return array_map(static function (AirportCode $code) use ($airports, $notImported): AirportResolution {
            $airport = $airports[$code->value] ?? null;

            return match (true) {
                $airport !== null => AirportResolution::found($code->value, self::airportData($airport)),
                $notImported => AirportResolution::unavailable($code->value),
                default => AirportResolution::missing($code->value),
            };
        }, $codes);
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, AirportCode>
     */
    private function validCodes(array $codes): array
    {
        $airportCodes = [];

        foreach ($codes as $code) {
            try {
                $airportCode = AirportCode::from($code);
            } catch (InvalidArgumentException) {
                continue;
            }

            $airportCodes[$airportCode->value] = $airportCode;
        }

        return $airportCodes;
    }

    private static function airportData(Airport $airport): AirportData
    {
        return AirportData::fromArray([
            'icao' => $airport->code_icao,
            'iata' => $airport->code_iata,
            'name' => $airport->name,
            'city' => $airport->city,
            'state' => $airport->state,
            'country' => $airport->country,
        ]);
    }

    /** @param  array<string, AirportCode>  $codes */
    private function logFailure(array $codes, PDOException $exception): void
    {
        Log::warning('Airport lookup failed because the database is unavailable.', [
            'lookup_codes' => array_keys($codes),
            'exception' => $exception->getMessage(),
        ]);
    }
}
