<?php

namespace App\Services\FlightPlan;

use App\DTOs\Weather\AirportWeatherData;
use App\DTOs\Weather\WeatherData;
use App\ValueObjects\AirportCode;
use InvalidArgumentException;

class WeatherDataBuilder
{
    /** @param array<string, mixed> $source */
    public function fromExtracted(array $source): ?WeatherData
    {
        return $this->build($source);
    }

    public function fromSerialized(mixed $source): ?WeatherData
    {
        return is_array($source) ? $this->build($source) : null;
    }

    /** @param array<string, mixed> $source */
    private function build(array $source): ?WeatherData
    {
        $weather = new WeatherData(
            departure: $this->airportWeather($source['departure'] ?? null),
            destination: $this->airportWeather($source['destination'] ?? null),
            alternate: $this->airportWeather($source['alternate'] ?? null),
            raim: $this->nullableString($source['raim'] ?? null),
        );

        return $weather->hasReports() || $weather->raim !== null ? $weather : null;
    }

    private function airportWeather(mixed $source): ?AirportWeatherData
    {
        if (! is_array($source) || ! is_string($source['airport'] ?? null)) {
            return null;
        }

        try {
            return new AirportWeatherData(
                airport: new AirportCode($source['airport']),
                metars: $this->withoutTruncatedRepeats($this->strings($source['metars'] ?? null)),
                tafs: $this->withoutTruncatedRepeats($this->strings($source['tafs'] ?? null)),
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Drops repeated reports: a copy the release lists again without its trailing remarks, and a
     * METAR and SPECI with the same station, time and conditions. The version with remarks is kept,
     * otherwise the first one listed.
     *
     * @param  list<string>  $reports
     * @return list<string>
     */
    private function withoutTruncatedRepeats(array $reports): array
    {
        $bodies = array_map(
            static fn (string $report): string => (string) preg_replace('/^(?:METAR|SPECI)\s+/', '', $report),
            $reports,
        );

        return array_values(array_filter(
            $reports,
            static function (int $index) use ($bodies): bool {
                foreach ($bodies as $otherIndex => $other) {
                    $isLongerCopy = str_starts_with($other, $bodies[$index].' ') || str_starts_with($other, $bodies[$index]."\n");

                    if ($isLongerCopy || ($other === $bodies[$index] && $otherIndex < $index)) {
                        return false;
                    }
                }

                return true;
            },
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /** @return list<string> */
    private function strings(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $value): ?string => $this->nullableString($value),
            $values,
        )));
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value !== '' ? $value : null;
    }
}
