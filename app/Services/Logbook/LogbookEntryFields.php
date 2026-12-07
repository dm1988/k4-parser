<?php

namespace App\Services\Logbook;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntryRevision;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Converts the logbook form to confirmed revision attributes and back. Manual clock times are
 * UTC on the flight date; a time earlier than the previous one rolls to the next UTC day.
 * Blank stays unknown, distinct from a recorded zero.
 */
final class LogbookEntryFields
{
    public const CLOCKS = ['out' => 'out_at', 'off' => 'off_at', 'on' => 'on_at', 'in' => 'in_at'];

    public const DURATIONS = [
        'total' => 'total_seconds',
        'air' => 'air_seconds',
        'pic' => 'pic_seconds',
        'sic' => 'sic_seconds',
        'night' => 'night_seconds',
        'cross_country' => 'cross_country_seconds',
        'actual_instrument' => 'actual_instrument_seconds',
        'simulated_instrument' => 'simulated_instrument_seconds',
    ];

    public const COUNTS = ['day_takeoffs', 'night_takeoffs', 'day_landings', 'night_landings', 'holds'];

    private const ACTUAL_DURATION_FIELDS = [
        'total' => ['out_at', 'in_at', 'Total', 'OUT to IN'],
        'air' => ['off_at', 'on_at', 'Air time', 'OFF to ON'],
    ];

    /** The longest OUT-to-IN span accepted before the times are rejected as implausible. */
    private const MAX_BLOCK_SECONDS = 20 * 3600;

    /**
     * @return array<string, string>
     */
    public static function blank(): array
    {
        return array_fill_keys([
            'kind', 'flight_date', 'flight', 'origin', 'destination', 'tail_number', 'aircraft_type',
            ...array_keys(self::CLOCKS), ...array_keys(self::DURATIONS), 'pilot_flying', ...self::COUNTS, 'approaches', 'remarks',
        ], '');
    }

    /**
     * @return array<string, string>
     */
    public static function fromRevision(LogbookEntryRevision $revision): array
    {
        $form = self::blank();
        $form['kind'] = $revision->kind->value;
        $form['flight_date'] = $revision->flight_date->toDateString();
        $form['flight'] = (string) $revision->flight_designator;
        $form['origin'] = (string) $revision->origin;
        $form['destination'] = (string) $revision->destination;
        $form['tail_number'] = (string) $revision->tail_number;
        $form['aircraft_type'] = (string) $revision->aircraft_type;

        foreach (self::CLOCKS as $field => $column) {
            $form[$field] = $revision->{$column}?->utc()->format('H:i') ?? '';
        }

        foreach (self::DURATIONS as $field => $column) {
            $form[$field] = LogbookDuration::clock($revision->{$column});
        }

        foreach (self::COUNTS as $field) {
            $form[$field] = $revision->{$field} === null ? '' : (string) $revision->{$field};
        }

        $form['pilot_flying'] = match ($revision->pilot_flying) {
            true => 'pf',
            false => 'pm',
            null => '',
        };
        $form['approaches'] = implode(', ', $revision->approaches ?? []);
        $form['remarks'] = (string) $revision->remarks;

        return $form;
    }

    /**
     * @param  array<string, mixed>  $form  Validated form values.
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function toAttributes(array $form): array
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $form['flight_date'], 'UTC');
        $designator = FlightDesignator::parse(self::text($form['flight'] ?? null));
        $attributes = [
            'kind' => LogbookEntryKind::from((string) $form['kind']),
            'flight_date' => $date,
            'carrier' => $designator?->carrier,
            'flight_number' => $designator?->number,
            'flight_suffix' => $designator?->suffix,
            'flight_designator' => $designator?->display(),
            'origin' => self::upper($form['origin'] ?? null),
            'destination' => self::upper($form['destination'] ?? null),
            'tail_number' => ScheduleObservationNormalizer::tail($form['tail_number'] ?? null),
            'aircraft_type' => self::upper($form['aircraft_type'] ?? null),
            'time_basis' => 'UTC',
            'pilot_flying' => match ($form['pilot_flying'] ?? '') {
                'pf' => true,
                'pm' => false,
                default => null,
            },
            'approaches' => self::approaches($form['approaches'] ?? null),
            'remarks' => self::text($form['remarks'] ?? null),
        ];

        $previous = null;

        foreach (self::CLOCKS as $field => $column) {
            $clock = self::text($form[$field] ?? null);
            $attributes[$column] = null;

            if ($clock === null || $date === null) {
                continue;
            }

            $instant = $date->setTimeFromTimeString(substr_replace(str_replace(':', '', $clock), ':', 2, 0));

            while ($previous !== null && $instant->lessThan($previous)) {
                $instant = $instant->addDay();
            }

            $attributes[$column] = $previous = $instant;
        }

        if ($attributes['out_at'] !== null && $attributes['in_at'] !== null && $attributes['out_at']->diffInSeconds($attributes['in_at']) > self::MAX_BLOCK_SECONDS) {
            throw ValidationException::withMessages(['form.in' => 'OUT to IN is longer than 20 hours. Check the times, which are UTC on the flight date.']);
        }

        foreach (self::DURATIONS as $field => $column) {
            $attributes[$column] = LogbookDuration::seconds($form[$field] ?? null);
        }

        foreach (self::COUNTS as $field) {
            $value = self::text($form[$field] ?? null);
            $attributes[$field] = $value === null ? null : (int) $value;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, int>
     */
    public static function actualDurations(array $attributes): array
    {
        $durations = [];

        foreach (self::ACTUAL_DURATION_FIELDS as $field => [$start, $end]) {
            if (($attributes[$start] ?? null) !== null && ($attributes[$end] ?? null) !== null) {
                $durations[$field] = (int) $attributes[$start]->diffInSeconds($attributes[$end]);
            }
        }

        return $durations;
    }

    /**
     * Differences between reported durations and the durations the actual times imply. Both
     * values are kept; the pilot sees the difference before confirming.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public static function discrepancies(array $attributes): array
    {
        $messages = [];
        foreach (self::actualDurations($attributes) as $field => $derived) {
            $reported = $attributes[self::DURATIONS[$field]] ?? null;

            if ($reported !== null && abs($derived - $reported) >= 60) {
                [, , $label, $span] = self::ACTUAL_DURATION_FIELDS[$field];
                $messages[] = $label.' '.LogbookDuration::clock($reported).' differs from '.$span.' '.LogbookDuration::clock($derived).'. Both values are kept.';
            }
        }

        return $messages;
    }

    /**
     * @return list<string>|null
     */
    private static function approaches(mixed $value): ?array
    {
        $labels = array_values(array_filter(array_map('trim', explode(',', (string) $value)), static fn (string $label): bool => $label !== ''));

        return $labels === [] ? null : $labels;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function upper(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : strtoupper($value);
    }
}
