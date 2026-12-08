<?php

namespace App\Services\Logbook\LogTen;

use App\Enums\LogbookEntryKind;
use App\Services\Logbook\LogbookDuration;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\ValueObjects\FlightDesignator;
use App\ValueObjects\FlightTime;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeZone;

/**
 * Normalizes one LogTen Pro record into logbook revision facts. Clock times are interpreted
 * in the time basis the pilot confirmed for the file and rolled to the next day only when a
 * later milestone is earlier. Decimal hours become whole seconds, an explicit zero stays
 * zero, and blank stays unknown. Populated values without a field are retained as private
 * evidence and never count toward totals.
 */
class LogTenRecordNormalizer
{
    public const PARSER_VERSION = 1;

    public const OPTIONAL_HEADERS = ['flight_key', 'flight_flightNumber', 'flight_from', 'flight_to', 'flight_totalTime', 'flight_actualDepartureTime', 'flight_actualArrivalTime'];

    private const CLOCKS = [
        'flight_actualDepartureTime' => 'out_at',
        'flight_takeoffTime' => 'off_at',
        'flight_landingTime' => 'on_at',
        'flight_actualArrivalTime' => 'in_at',
    ];

    private const DURATIONS = [
        'flight_totalTime' => 'total_seconds',
        'flight_duration' => 'air_seconds',
        'flight_pic' => 'pic_seconds',
        'flight_sic' => 'sic_seconds',
        'flight_night' => 'night_seconds',
        'flight_crossCountry' => 'cross_country_seconds',
        'flight_actualInstrument' => 'actual_instrument_seconds',
        'flight_simulatedInstrument' => 'simulated_instrument_seconds',
        'flight_dualReceived' => 'dual_received_seconds',
        'flight_dualGiven' => 'dual_given_seconds',
    ];

    private const COUNTS = [
        'flight_dayTakeoffs' => 'day_takeoffs',
        'flight_nightTakeoffs' => 'night_takeoffs',
        'flight_dayLandings' => 'day_landings',
        'flight_nightLandings' => 'night_landings',
        'flight_holds' => 'holds',
    ];

    /** Columns whose values become revision fields; every other populated column is retained as evidence. */
    private const FIELD_SOURCES = ['flight_key', 'flight_flightDate', 'flight_flightNumber', 'flight_from', 'flight_to', 'aircraft_aircraftID', 'aircraftType_type', 'flight_pilotFlyingCapacity', 'flight_remarks', 'flight_simulator', 'flight_ground', 'flight_type', 'flight_legCount'];

    private const MAX_BLOCK_SECONDS = 20 * 3600;

    /**
     * @param  array<string, string>  $record
     * @return array{key: ?string, attributes: ?array<string, mixed>, evidence: array<string, mixed>, reviewReasons: list<string>, invalidReasons: list<string>, notes: list<string>}
     */
    public function normalize(array $record, string $timeBasis): array
    {
        $value = static fn (string $column): ?string => isset($record[$column]) && trim($record[$column]) !== '' ? trim($record[$column]) : null;
        $key = $value('flight_key');
        $invalid = [];
        $review = [];
        $notes = [];
        $dateText = $value('flight_flightDate');
        $date = null;

        try {
            $date = $dateText === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $dateText, $timeBasis);
        } catch (InvalidFormatException) {
            $date = null;
        }

        if ($date === null || $date->format('Y-m-d') !== $dateText) {
            $invalid[] = 'The flight date is missing or is not YYYY-MM-DD.';
        }

        $attributes = ['time_basis' => $timeBasis, 'flight_date' => $dateText];

        foreach (self::DURATIONS as $column => $field) {
            $raw = $value($column);
            $attributes[$field] = $raw === null ? null : LogbookDuration::seconds($raw);

            if ($raw !== null && $attributes[$field] === null) {
                $invalid[] = 'Field '.$column.' is not a duration.';
            }
        }

        foreach (self::COUNTS as $column => $field) {
            $raw = $value($column);
            $attributes[$field] = $raw !== null && ctype_digit($raw) ? (int) $raw : null;

            if ($raw !== null && ! ctype_digit($raw)) {
                $invalid[] = 'Field '.$column.' is not a whole number.';
            }
        }

        $designator = FlightDesignator::parse($value('flight_flightNumber'));
        $attributes += [
            'carrier' => $designator?->carrier,
            'flight_number' => $designator?->number,
            'flight_suffix' => $designator?->suffix,
            'flight_designator' => $designator?->display() ?? ($value('flight_flightNumber') === null ? null : mb_substr($value('flight_flightNumber'), 0, 16)),
            'origin' => $this->airport($value('flight_from')),
            'destination' => $this->airport($value('flight_to')),
            'tail_number' => ScheduleObservationNormalizer::tail($value('aircraft_aircraftID')),
            'aircraft_type' => $value('aircraftType_type') === null ? null : mb_substr(strtoupper((string) $value('aircraftType_type')), 0, 32),
            'pilot_flying' => $value('flight_pilotFlyingCapacity') === '1' ? true : null,
            'approaches' => $this->approaches($record),
            'remarks' => $value('flight_remarks'),
        ];

        if ($date !== null && $invalid === []) {
            [$clocks, $clockReasons] = $this->clocks($record, $date, $timeBasis);
            $attributes += $clocks;
            $review = [...$review, ...$clockReasons];
        } else {
            $attributes += array_fill_keys(array_values(self::CLOCKS), null);
        }

        $kind = $this->kind($record, $attributes);
        $attributes['kind'] = $kind?->value;

        if ($kind === LogbookEntryKind::Simulator && $attributes['total_seconds'] === null) {
            $attributes['total_seconds'] = LogbookDuration::seconds($value('flight_simulator'));
        }

        if ($kind === LogbookEntryKind::Ground && $attributes['total_seconds'] === null) {
            $attributes['total_seconds'] = LogbookDuration::seconds($value('flight_ground'));
        }

        if ($kind === null && $invalid === []) {
            $review[] = 'The record has no logged time or actual times, so its type cannot be determined.';
        }

        if (($value('flight_legCount') ?? '1') !== '1') {
            $review[] = 'The record covers more than one leg, which the logbook cannot represent yet.';
        }

        if ($attributes['total_seconds'] !== null && ($attributes['out_at'] ?? null) !== null && ($attributes['in_at'] ?? null) !== null
            && abs(CarbonImmutable::parse($attributes['out_at'])->diffInSeconds(CarbonImmutable::parse($attributes['in_at'])) - $attributes['total_seconds']) >= 60) {
            $notes[] = 'The logged total differs from OUT to IN; both are kept.';
        }

        return [
            'key' => $key === null ? null : mb_substr($key, 0, 191),
            'attributes' => $invalid === [] ? $attributes : null,
            'evidence' => [
                ...$this->evidence($record),
                ...array_filter([
                    'flight_from' => $attributes['origin'] === null ? $value('flight_from') : null,
                    'flight_to' => $attributes['destination'] === null ? $value('flight_to') : null,
                    'aircraft_aircraftID' => $attributes['tail_number'] === null ? $value('aircraft_aircraftID') : null,
                ], static fn (?string $raw): bool => $raw !== null),
            ],
            'reviewReasons' => $review,
            'invalidReasons' => $invalid,
            'notes' => $notes,
        ];
    }

    /**
     * @param  array<string, string>  $record
     * @return array{0: array<string, ?string>, 1: list<string>}
     */
    private function clocks(array $record, CarbonImmutable $date, string $timeBasis): array
    {
        $clocks = [];
        $reasons = [];
        $previous = null;

        foreach (self::CLOCKS as $column => $field) {
            $raw = trim($record[$column] ?? '');
            $clocks[$field] = null;

            if ($raw === '') {
                continue;
            }

            if (preg_match('/\A([01]?\d|2[0-3]):?([0-5]\d)\z/', $raw, $match) !== 1) {
                $reasons[] = 'Field '.$column.' is not a clock time.';

                continue;
            }

            $clock = str_pad($match[1], 2, '0', STR_PAD_LEFT).':'.$match[2];
            $instant = CarbonImmutable::createFromFormat('Y-m-d H:i', $date->format('Y-m-d').' '.$clock, $timeBasis);

            while ($instant !== null && $previous !== null && $instant->lessThan($previous)) {
                $instant = $instant->addDay();
            }

            if ($instant === null || $instant->format('H:i') !== $clock) {
                $reasons[] = 'Local time '.$clock.' does not exist on '.$date->format('Y-m-d').' in '.$timeBasis.'.';

                continue;
            }

            if (count(FlightTime::localInstants($instant->format('Y-m-d\TH:i:s'), new DateTimeZone($timeBasis))) > 1) {
                $reasons[] = 'Local time '.$clock.' occurs twice on '.$instant->format('Y-m-d').' in '.$timeBasis.' because clocks go back for daylight saving, so it is ambiguous.';
            }

            $previous = $instant;
            $clocks[$field] = $instant->utc()->format('Y-m-d H:i:s');
        }

        if ($clocks['out_at'] !== null && $clocks['in_at'] !== null
            && CarbonImmutable::parse($clocks['out_at'])->diffInSeconds(CarbonImmutable::parse($clocks['in_at'])) > self::MAX_BLOCK_SECONDS) {
            $reasons[] = 'OUT to IN is longer than 20 hours after date rollover.';
        }

        return [$clocks, $reasons];
    }

    /**
     * @param  array<string, string>  $record
     * @param  array<string, mixed>  $attributes
     */
    private function kind(array $record, array $attributes): ?LogbookEntryKind
    {
        $positive = static fn (?int $seconds): bool => $seconds !== null && $seconds > 0;

        if (trim($record['flight_type'] ?? '') === '3' || strcasecmp(trim($record['aircraftType_selectedCategory'] ?? ''), 'Simulator') === 0) {
            return LogbookEntryKind::Simulator;
        }

        if ($positive($attributes['total_seconds']) || ($attributes['out_at'] ?? null) !== null || ($attributes['off_at'] ?? null) !== null) {
            return LogbookEntryKind::Flight;
        }

        if ($positive(LogbookDuration::seconds(trim($record['flight_simulator'] ?? '')))) {
            return LogbookEntryKind::Simulator;
        }

        if ($positive(LogbookDuration::seconds(trim($record['flight_ground'] ?? '')))) {
            return LogbookEntryKind::Ground;
        }

        return null;
    }

    /**
     * @param  array<string, string>  $record
     * @return list<string>|null
     */
    private function approaches(array $record): ?array
    {
        $labels = [];

        for ($index = 1; $index <= 10; $index++) {
            $label = trim($record['flight_selectedApproach'.$index] ?? '');

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return $labels === [] ? null : $labels;
    }

    /**
     * @param  array<string, string>  $record
     * @return array<string, string>
     */
    private function evidence(array $record): array
    {
        $mapped = [...self::FIELD_SOURCES, ...array_keys(self::CLOCKS), ...array_keys(self::DURATIONS), ...array_keys(self::COUNTS)];

        for ($index = 1; $index <= 10; $index++) {
            $mapped[] = 'flight_selectedApproach'.$index;
        }

        return array_filter(
            array_diff_key($record, array_flip($mapped)),
            static fn (string $value): bool => trim($value) !== '',
        );
    }

    private function airport(?string $code): ?string
    {
        $code = $code === null ? null : strtoupper($code);

        return $code !== null && preg_match('/\A[A-Z0-9]{3,4}\z/', $code) === 1 ? $code : null;
    }
}
