<?php

namespace App\Services\FlightPlan;

use App\DTOs\ReleaseStatusData;
use App\Enums\ReleaseStatus;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Maps a saved brief payload to the indexed identity of a saved release. The fingerprint is
 * keyed by the application key so identical release content saves once per owner without
 * storing a reversible digest of private data. After a key rotation, the keys listed in
 * `APP_PREVIOUS_KEYS` still recognize releases saved before it.
 */
final class SavedReleaseFields
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{fingerprint: string, carrier: ?string, flight_number: ?string, flight_suffix: ?string, flight_designator: ?string, origin: ?string, destination: ?string, flight_date: ?string, estimated_departure_at: ?CarbonImmutable, estimated_arrival_at: ?CarbonImmutable, tail_number: ?string, aircraft_type: ?string, trip_number: ?string, recall_number: ?string, release_status: ReleaseStatus}
     */
    public static function fromPayload(array $payload): array
    {
        $data = is_array($payload['flight_plan_data'] ?? null) ? $payload['flight_plan_data'] : [];
        $identity = is_array($data['identity'] ?? null) ? $data['identity'] : [];
        $route = is_array($data['route'] ?? null) ? $data['route'] : [];
        $schedule = is_array($data['schedule'] ?? null) ? $data['schedule'] : [];
        $designator = FlightDesignator::parse(self::string($identity['flightNumber'] ?? null));
        $flightDate = self::string($identity['flightDate'] ?? null);

        return [
            'fingerprint' => self::fingerprints($payload)[0],
            'carrier' => $designator?->carrier,
            'flight_number' => $designator?->number,
            'flight_suffix' => $designator?->suffix,
            'flight_designator' => $designator?->display(),
            'origin' => ScheduleObservationNormalizer::airport($route['departure'] ?? null),
            'destination' => ScheduleObservationNormalizer::airport($route['destination'] ?? null),
            'flight_date' => $flightDate !== null && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $flightDate) === 1 ? $flightDate : null,
            'estimated_departure_at' => self::instant($schedule['etdUtc'] ?? null),
            'estimated_arrival_at' => self::instant($schedule['etaUtc'] ?? null),
            'tail_number' => ScheduleObservationNormalizer::tail($identity['tailNumber'] ?? null),
            'aircraft_type' => self::limited($identity['aircraftType'] ?? null, 16),
            'trip_number' => self::limited($identity['tripNumber'] ?? null, 16),
            'recall_number' => self::limited($identity['recallNumber'] ?? null, 8),
            'release_status' => ReleaseStatusData::fromArray($data['releaseStatus'] ?? null)->status,
        ];
    }

    /**
     * The release's fingerprint under the current application key, then under each previous
     * key, so a release saved before a key rotation is still found.
     *
     * @param  array<string, mixed>  $payload
     * @return non-empty-list<string>
     */
    public static function fingerprints(array $payload): array
    {
        $data = is_array($payload['flight_plan_data'] ?? null) ? $payload['flight_plan_data'] : [];
        $content = (string) json_encode(self::canonical($data));
        $previousKeys = array_values(array_filter((array) config('app.previous_keys', []), is_string(...)));

        return array_values(array_unique(array_map(
            static fn (string $key): string => hash_hmac('sha256', $content, $key),
            [(string) config('app.key'), ...$previousKeys],
        )));
    }

    /**
     * Airport codes the release itself establishes for an endpoint, such as `PANC` and `ANC`.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    public static function endpointCodes(array $payload, string $endpoint): array
    {
        $route = $payload['flight_plan_data']['route'] ?? [];
        $airport = is_array($route) ? ($route[$endpoint.'Airport'] ?? null) : null;

        return array_values(array_unique(array_filter([
            ScheduleObservationNormalizer::airport(is_array($route) ? ($route[$endpoint] ?? null) : null),
            ScheduleObservationNormalizer::airport(is_array($airport) ? ($airport['icao'] ?? null) : null),
            ScheduleObservationNormalizer::airport(is_array($airport) ? ($airport['iata'] ?? null) : null),
        ])));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }

    private static function instant(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function limited(mixed $value, int $length): ?string
    {
        $value = self::string($value);

        return $value === null ? null : mb_substr(strtoupper($value), 0, $length);
    }
}
