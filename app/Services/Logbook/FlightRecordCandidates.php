<?php

namespace App\Services\Logbook;

use App\DTOs\FlightRecord;
use App\Enums\FlightParticipation;
use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Schedule\AirportResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Finds the pilot's existing records that an incoming flight record may duplicate or belong
 * to: counted confirmed logbook entries that are likely the same flight, and the one active
 * schedule leg without an entry that matches its flight, route, and day. A leg is suggested
 * only when exactly one qualifies; ties are left for the pilot.
 */
class FlightRecordCandidates
{
    /** @var array<int, FlightParticipation> Each loaded leg's participation, by leg ID. */
    private array $participation = [];

    public function __construct(
        private FlightRecordMatcher $matcher,
        private AirportResolver $airportResolver,
    ) {}

    /**
     * @param  array<int, FlightRecord>  $records  Keyed by the caller's record number.
     * @param  bool  $resolveAirports  Look up IATA/ICAO codes the cache lacks for pairs that
     *                                 otherwise agree. Only for previews, outside transactions.
     * @return array<int, array{entries: list<int>, leg: ?int}>
     */
    public function forRecords(User $user, array $records, bool $resolveAirports = false): array
    {
        $dates = array_values(array_filter(array_map(static fn (FlightRecord $record): ?string => $record->flightDate, $records)));

        if ($dates === []) {
            return array_map(static fn (): array => ['entries' => [], 'leg' => null], $records);
        }

        $from = CarbonImmutable::parse(min($dates))->subDay();
        $to = CarbonImmutable::parse(max($dates))->addDay();
        $entries = $this->entries($user, $from, $to);
        $legs = $this->legs($user, $from, $to);

        $entriesByDay = self::byDay($entries);
        $legsByDay = self::byDay($legs);
        $nearby = array_map(static fn (FlightRecord $record): array => [
            'entries' => self::near($record, $entriesByDay),
            'legs' => self::near($record, $legsByDay),
        ], $records);

        if ($resolveAirports) {
            $this->resolveAirports($records, $nearby);
        }

        $this->matcher->prepare($user, [...$records, ...$entries->all(), ...$legs->all()]);
        $results = [];

        foreach ($records as $number => $record) {
            $results[$number] = [
                'entries' => $nearby[$number]['entries']
                    ->filter(fn (FlightRecord $entry): bool => $entry->kind === $record->kind && $this->matcher->compare($record, $entry)->likely)
                    ->keys()->values()->all(),
                'leg' => $this->leg($record, $nearby[$number]['legs']),
            ];
        }

        return $results;
    }

    /**
     * @param  Collection<int<0, max>, FlightRecord>  $records
     * @return array<string, array<int, FlightRecord>>
     */
    private static function byDay(Collection $records): array
    {
        $byDay = [];

        foreach ($records as $id => $record) {
            $byDay[(string) $record->flightDate][$id] = $record;
        }

        return $byDay;
    }

    /**
     * Candidates dated the day before, the day of, or the day after the record, by ID.
     *
     * @param  array<string, array<int, FlightRecord>>  $byDay
     * @return Collection<int, FlightRecord>
     */
    private static function near(FlightRecord $record, array $byDay): Collection
    {
        if ($record->flightDate === null) {
            return collect();
        }

        $day = CarbonImmutable::parse($record->flightDate);
        $found = [];

        foreach ([$day->subDay(), $day, $day->addDay()] as $date) {
            $found += $byDay[$date->toDateString()] ?? [];
        }

        return collect($found);
    }

    /**
     * The one leg an airborne record belongs to: same flight under either airline code, same
     * route in either airport code, the matching participation, and a planned departure near
     * the actual OUT when it is known.
     *
     * @param  Collection<int, FlightRecord>  $legs
     */
    private function leg(FlightRecord $record, Collection $legs): ?int
    {
        if ($record->kind !== LogbookEntryKind::Flight && $record->kind !== LogbookEntryKind::Positioning) {
            return null;
        }

        $participation = $record->kind === LogbookEntryKind::Positioning ? FlightParticipation::Deadhead : FlightParticipation::Operating;
        $matches = $legs->filter(function (FlightRecord $leg, int $legId) use ($record, $participation): bool {
            $comparison = $this->matcher->compare($record, $leg);

            return ($this->participation[$legId] ?? null) === $participation
                && $comparison->likely
                && in_array($comparison->state('flight'), ['same', 'equivalent'], true)
                && in_array($comparison->state('route'), ['same', 'equivalent'], true);
        });

        return $matches->count() === 1 ? (int) $matches->keys()->first() : null;
    }

    /**
     * Counted confirmed entries in the window, by entry ID.
     *
     * @return Collection<int<0, max>, FlightRecord>
     */
    private function entries(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return LogbookEntry::query()->whereBelongsTo($user)->confirmed()->counted()
            ->whereBetween('flight_date', [$from->toDateString(), $to->toDateString()])
            ->with('currentRevision')->orderBy('id')->get()
            ->mapWithKeys(static fn (LogbookEntry $entry): array => [$entry->id => FlightRecord::fromRevision($entry->currentRevision, $entry->pilot_flight_leg_id)]);
    }

    /**
     * Active legs in the window that no logbook entry is linked to yet, by leg ID.
     *
     * @return Collection<int<0, max>, FlightRecord>
     */
    private function legs(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $legs = PilotFlightLeg::query()->whereBelongsTo($user)->active()
            ->whereBetween('service_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('id', LogbookEntry::query()->whereBelongsTo($user)->whereNotNull('pilot_flight_leg_id')->select('pilot_flight_leg_id'))
            ->orderBy('id')->get();

        $this->participation = $legs->mapWithKeys(static fn (PilotFlightLeg $leg): array => [$leg->id => $leg->participation])->all();

        return $legs->mapWithKeys(static fn (PilotFlightLeg $leg): array => [$leg->id => FlightRecord::fromLeg($leg)]);
    }

    /**
     * Resolves the airport codes of nearby pairs that share a flight number or aircraft but
     * write their route in different code systems, so the comparison can verify the route.
     *
     * @param  array<int, FlightRecord>  $records
     * @param  array<int, array{entries: Collection<int, FlightRecord>, legs: Collection<int, FlightRecord>}>  $nearby
     */
    private function resolveAirports(array $records, array $nearby): void
    {
        $codes = [];

        foreach ($records as $number => $record) {
            foreach ([...$nearby[$number]['entries']->all(), ...$nearby[$number]['legs']->all()] as $candidate) {
                $related = ($record->number !== null && $record->number === $candidate->number) || ($record->tail !== null && $record->tail === $candidate->tail);

                if (! $related) {
                    continue;
                }

                foreach ([[$record->origin, $candidate->origin], [$record->destination, $candidate->destination]] as [$first, $second]) {
                    if ($first !== null && $second !== null && strlen($first) !== strlen($second)) {
                        $codes[$first] = $first;
                        $codes[$second] = $second;
                    }
                }
            }
        }

        if ($codes !== []) {
            $this->airportResolver->resolveMany(array_values($codes));
        }
    }
}
