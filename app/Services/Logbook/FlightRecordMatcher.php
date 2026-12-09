<?php

namespace App\Services\Logbook;

use App\DTOs\FlightRecord;
use App\DTOs\FlightRecordComparison;
use App\Models\User;
use App\Services\PilotSchedule\AirportAliases;
use App\Services\PilotSchedule\CarrierAliases;
use Carbon\CarbonImmutable;

/**
 * Decides whether two flight records are likely the same flight, using the existing airport
 * and carrier equivalence. A flight number alone is never enough: the records must share the
 * UTC day (or overlapping actual times), agree on the route or the aircraft, and contradict
 * nothing. Different flight numbers, suffixes, routes, or schedule legs, and actual times that
 * do not overlap, mean separate flights, so same-day segments stay apart. A suffix on one side
 * only, a leading-zero difference, and airport codes the cache cannot resolve stay
 * unverified and need overlapping actual times to match.
 *
 * @phpstan-import-type Field from FlightRecordComparison
 */
class FlightRecordMatcher
{
    /** A planned departure further than this from the actual OUT is not the same leg. */
    public const MAX_SCHEDULE_SHIFT_MINUTES = 360;

    /** @var array<string, list<string>> */
    private array $airports = [];

    /** @var array<string, list<string>> */
    private array $carriers = [];

    public function __construct(
        private CarrierAliases $carrierAliases,
        private AirportAliases $airportAliases,
    ) {}

    /**
     * Loads carrier equivalence for the records about to be compared, including the pilot's
     * own airline codes.
     *
     * @param  iterable<FlightRecord>  $records
     */
    public function prepare(User $user, iterable $records): self
    {
        $codes = [];

        foreach ($records as $record) {
            $codes[] = $record->carrier;
        }

        $this->carriers = [...$this->carriers, ...$this->carrierAliases->groups($codes, $user)];

        return $this;
    }

    /**
     * Compares two records. When one is a schedule leg, its planned departure is checked
     * against the other's actual OUT instead of an overlap of actual times.
     */
    public function compare(FlightRecord $first, FlightRecord $second): FlightRecordComparison
    {
        $date = $this->date($first, $second);
        $flight = $this->flight($first, $second);
        $route = $this->route($first, $second);
        $tail = $this->plain('tail', 'Aircraft', $first->tail, $second->tail);
        $times = $first->scheduled || $second->scheduled ? $this->plannedTimes($first, $second) : $this->actualTimes($first, $second);
        $total = $this->total($first, $second);
        $fields = array_filter([$date, $flight, $route, $tail, $times, $total]);

        $overlap = self::overlaps($first, $second);
        $contradicted = ($first->kind !== null && $second->kind !== null && $first->kind !== $second->kind)
            || $flight['state'] === 'differs'
            || $route['state'] === 'differs'
            || ($first->hasInterval() && $second->hasInterval() && ! $first->scheduled && ! $second->scheduled && ! $overlap)
            || (($first->scheduled || $second->scheduled) && $times['state'] === 'differs')
            || ($first->legId !== null && $second->legId !== null && $first->legId !== $second->legId);

        $sameDay = $date['state'] === 'same' || $overlap;
        $flightAgrees = in_array($flight['state'], ['same', 'equivalent'], true);
        $routeAgrees = in_array($route['state'], ['same', 'equivalent'], true);
        $tailAgrees = $tail['state'] === 'same';
        $identityless = $flight['state'] === 'unknown' && $route['state'] === 'unknown';

        $likely = ! $contradicted && $sameDay && ($flight['state'] !== 'unverified' || $overlap) && (
            ($overlap && ($routeAgrees || $route['state'] === 'unverified' || $flightAgrees || $tailAgrees))
            || ($routeAgrees && ($flightAgrees || $tailAgrees))
            || ($route['state'] === 'unknown' && $flightAgrees && $tailAgrees)
            || ($identityless && $tail['state'] !== 'differs' && $first->totalSeconds !== null && $first->totalSeconds === $second->totalSeconds)
        );

        return new FlightRecordComparison($fields, $likely, $likely ? $this->evidence($date, $flight, $route, $tail, $overlap, $identityless) : []);
    }

    /**
     * @return Field
     */
    private function date(FlightRecord $first, FlightRecord $second): array
    {
        $same = ($first->flightDate !== null && $first->flightDate === $second->flightDate)
            || ($first->departureDate() !== null && $first->departureDate() === $second->departureDate());

        return $this->field('date', 'UTC date', $first->departureDate(), $second->departureDate(), match (true) {
            $first->departureDate() === null || $second->departureDate() === null => 'unknown',
            $same => 'same',
            default => 'differs',
        });
    }

    /**
     * @return Field
     */
    private function flight(FlightRecord $first, FlightRecord $second): array
    {
        $label = static fn (FlightRecord $record): ?string => $record->designator ?? $record->number;

        if ($first->number === null || $second->number === null) {
            return $this->field('flight', 'Flight', $label($first), $label($second), 'unknown');
        }

        $carrierAgrees = CarrierAliases::compatible($first->carrier, $second->carrier, $this->carriers);

        return $this->field('flight', 'Flight', $label($first), $label($second), match (true) {
            ltrim($first->number, '0') !== ltrim($second->number, '0') && $first->number !== $second->number => 'differs',
            ! $carrierAgrees => 'differs',
            $first->suffix !== null && $second->suffix !== null && $first->suffix !== $second->suffix => 'differs',
            $first->number !== $second->number => 'unverified',
            ($first->suffix === null) !== ($second->suffix === null) => 'unverified',
            $first->carrier === $second->carrier => 'same',
            default => 'equivalent',
        });
    }

    /**
     * @return Field
     */
    private function route(FlightRecord $first, FlightRecord $second): array
    {
        if ($first->origin === null || $first->destination === null || $second->origin === null || $second->destination === null) {
            return $this->field('route', 'Route', $first->routeLabel(), $second->routeLabel(), 'unknown');
        }

        $states = [$this->airport($first->origin, $second->origin), $this->airport($first->destination, $second->destination)];
        $state = match (true) {
            in_array('differs', $states, true) => 'differs',
            in_array('unverified', $states, true) => 'unverified',
            in_array('equivalent', $states, true) => 'equivalent',
            default => 'same',
        };

        return $this->field('route', 'Route', $first->routeLabel(), $second->routeLabel(), $state);
    }

    /**
     * @return 'same'|'equivalent'|'unverified'|'differs'
     */
    private function airport(string $first, string $second): string
    {
        if ($first === $second) {
            return 'same';
        }

        $firstAliases = $this->airports[$first] ??= $this->airportAliases->for($first);
        $secondAliases = $this->airports[$second] ??= $this->airportAliases->for($second);

        if (array_intersect($firstAliases, $secondAliases) !== []) {
            return 'equivalent';
        }

        $bothResolved = count($firstAliases) > 1 && count($secondAliases) > 1;

        return $bothResolved || strlen($first) === strlen($second) ? 'differs' : 'unverified';
    }

    /**
     * @return Field
     */
    private function actualTimes(FlightRecord $first, FlightRecord $second): array
    {
        $label = static fn (FlightRecord $record): ?string => $record->outAt === null && $record->inAt === null ? null
            : 'OUT '.($record->outAt?->format('M j H:i') ?? '—').' · IN '.($record->inAt?->format('M j H:i') ?? '—');

        return $this->field('times', 'Actual times (UTC)', $label($first), $label($second), match (true) {
            $first->outAt === null && $first->inAt === null, $second->outAt === null && $second->inAt === null => 'unknown',
            self::sameInstant($first->outAt, $second->outAt) && self::sameInstant($first->inAt, $second->inAt) => 'same',
            default => 'differs',
        });
    }

    /** Whether two actual OUT–IN intervals share any moment; touching ends do not overlap. */
    private static function overlaps(FlightRecord $first, FlightRecord $second): bool
    {
        if ($first->scheduled || $second->scheduled || ! $first->hasInterval() || ! $second->hasInterval()) {
            return false;
        }

        return $first->outAt?->lessThan($second->inAt) === true && $second->outAt?->lessThan($first->inAt) === true;
    }

    private static function sameInstant(?CarbonImmutable $first, ?CarbonImmutable $second): bool
    {
        return $first === null ? $second === null : $second !== null && $first->equalTo($second);
    }

    /**
     * @return Field
     */
    private function plannedTimes(FlightRecord $first, FlightRecord $second): array
    {
        $planned = $first->scheduled ? $first : $second;
        $actual = $first->scheduled ? $second : $first;
        $shift = $planned->outAt !== null && $actual->outAt !== null ? abs($planned->outAt->diffInMinutes($actual->outAt)) : null;

        return $this->field('times', 'Planned departure vs actual OUT (UTC)', $first->outAt?->format('M j H:i'), $second->outAt?->format('M j H:i'), match (true) {
            $shift === null => 'unknown',
            $shift > self::MAX_SCHEDULE_SHIFT_MINUTES => 'differs',
            default => 'equivalent',
        });
    }

    /**
     * @return Field|null
     */
    private function total(FlightRecord $first, FlightRecord $second): ?array
    {
        if ($first->scheduled || $second->scheduled) {
            return null;
        }

        return $this->field('total', 'Logged total', LogbookDuration::clock($first->totalSeconds) ?: null, LogbookDuration::clock($second->totalSeconds) ?: null, match (true) {
            $first->totalSeconds === null || $second->totalSeconds === null => 'unknown',
            $first->totalSeconds === $second->totalSeconds => 'same',
            default => 'differs',
        });
    }

    /**
     * @return Field
     */
    private function plain(string $key, string $label, ?string $first, ?string $second): array
    {
        return $this->field($key, $label, $first, $second, match (true) {
            $first === null || $second === null => 'unknown',
            $first === $second => 'same',
            default => 'differs',
        });
    }

    /**
     * @param  'same'|'equivalent'|'unverified'|'differs'|'unknown'  $state
     * @return Field
     */
    private function field(string $key, string $label, ?string $first, ?string $second, string $state): array
    {
        return ['key' => $key, 'label' => $label, 'state' => $state, 'first' => $first ?? '—', 'second' => $second ?? '—'];
    }

    /**
     * @param  Field  $date
     * @param  Field  $flight
     * @param  Field  $route
     * @param  Field  $tail
     * @return list<string>
     */
    private function evidence(array $date, array $flight, array $route, array $tail, bool $overlap, bool $identityless): array
    {
        return array_values(array_filter([
            $date['state'] === 'same' ? 'same UTC date' : null,
            match ($flight['state']) {
                'same' => 'same flight number',
                'equivalent' => 'same flight under the other airline code',
                default => null,
            },
            match ($route['state']) {
                'same' => 'same route',
                'equivalent' => 'same route in IATA and ICAO codes',
                default => null,
            },
            $tail['state'] === 'same' ? 'same aircraft' : null,
            $overlap ? 'actual times overlap' : null,
            $identityless ? 'same logged total with no flight or route' : null,
        ]));
    }
}
