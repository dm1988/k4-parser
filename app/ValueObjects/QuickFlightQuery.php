<?php

namespace App\ValueObjects;

use App\Services\PilotSchedule\ScheduleObservationNormalizer;

/**
 * The single term typed into the header search field, read as every identifier it could
 * be. `ANC` is an airport, `255` or `K4 255-2` a flight number, `N773CK` or `C-GXYZ` a
 * tail (a registration has a digit or a hyphenated nationality prefix, so plain words are
 * not tails), and `2026-12-03` or `2026-12-01 to 2026-12-07` a date range. A search
 * matches a record when any identifier reading matches it.
 */
final readonly class QuickFlightQuery
{
    private function __construct(
        public ?FlightDesignator $flight,
        public ?string $airport,
        public ?string $tail,
        public ?string $dateFrom,
        public ?string $dateTo,
    ) {}

    public static function parse(?string $value): ?self
    {
        $term = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $value) ?? ''));

        if ($term === '') {
            return null;
        }

        if (preg_match('/\A(\d{4}-\d{2}-\d{2})(?: ?(?:\.\.|TO|–|—) ?(\d{4}-\d{2}-\d{2}))?\z/', $term, $match) === 1) {
            $from = self::date($match[1]);
            $to = isset($match[2]) ? self::date($match[2]) : $from;

            return $from === null || $to === null ? null : new self(null, null, null, min($from, $to), max($from, $to));
        }

        $airport = preg_match('/\A[A-Z]{3,4}\z/', $term) === 1 ? $term : null;
        $tail = ScheduleObservationNormalizer::tail($term);
        $tail = $tail !== null && strlen($tail) >= 4 && preg_match('/[A-Z]/', $tail) === 1 && (preg_match('/\d/', $tail) === 1 || preg_match('/\A[A-Z0-9]{1,2}-[A-Z0-9]+\z/', $term) === 1) ? $tail : null;
        $flight = FlightDesignator::parse($term);

        return $airport === null && $tail === null && $flight === null ? null : new self($flight, $airport, $tail, null, null);
    }

    public function isDate(): bool
    {
        return $this->dateFrom !== null;
    }

    private static function date(string $value): ?string
    {
        [$year, $month, $day] = array_map(intval(...), explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }
}
