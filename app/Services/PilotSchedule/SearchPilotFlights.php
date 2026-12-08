<?php

namespace App\Services\PilotSchedule;

use App\DTOs\FlightSearchGroup;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntryRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\ValueObjects\FlightDesignator;
use App\ValueObjects\QuickFlightQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Searches the owner's durable flight records: saved schedule legs, saved releases, and the
 * current confirmed revision of logbook entries. Every filter applies to the same source
 * record, each source is scoped to the owner and its feature before matching, and records
 * linked to one leg are grouped into a single result before paging. Airport aliases come
 * only from already-resolved airport data, so a search never triggers a remote lookup.
 */
class SearchPilotFlights
{
    public const FILTERS = ['q', 'flight', 'from', 'to', 'tail', 'date_from', 'date_to'];

    public const SOURCE_SCHEDULE = 'schedule';

    public const SOURCE_DISPATCH = 'dispatch';

    public const SOURCE_LOGBOOK = 'logbook';

    /** The newest records read from each source before grouping. */
    private const SOURCE_LIMIT = 500;

    public function __construct(
        private CarrierAliases $carrierAliases,
        private AirportAliases $airportAliases,
    ) {}

    /**
     * @param  array<string, ?string>  $criteria
     */
    public function hasCriteria(array $criteria): bool
    {
        return array_filter(array_intersect_key($criteria, array_flip(self::FILTERS)), static fn (?string $value): bool => $value !== null && $value !== '') !== [];
    }

    /**
     * Sources the owner may search, in display order.
     *
     * @return list<string>
     */
    public function sources(User $user): array
    {
        return array_values(array_filter([
            $user->canUsePilotSchedule() ? self::SOURCE_SCHEDULE : null,
            $user->canSaveFlightReleases() ? self::SOURCE_DISPATCH : null,
            $user->canUsePilotLogbook() ? self::SOURCE_LOGBOOK : null,
        ]));
    }

    /**
     * @param  array<string, ?string>  $criteria
     * @return LengthAwarePaginator<int, FlightSearchGroup>
     */
    public function handle(User $user, array $criteria, ?string $source = null, int $perPage = 25): LengthAwarePaginator
    {
        $sources = array_values(array_filter($this->sources($user), static fn (string $available): bool => $source === null || $available === $source));
        $groups = [];

        if (in_array(self::SOURCE_SCHEDULE, $sources, true)) {
            $legs = $this->filter(PilotFlightLeg::query()->whereBelongsTo($user)->active(), $criteria, 'pilot_flight_legs', 'service_date')
                ->orderByDesc('service_date')->orderByDesc('scheduled_departure_at')->orderByDesc('id')
                ->limit(self::SOURCE_LIMIT)->get();

            foreach ($legs as $leg) {
                $this->group($groups, 'leg:'.$leg->id, $leg, $leg->service_date)->leg = $leg;
            }
        }

        if (in_array(self::SOURCE_DISPATCH, $sources, true)) {
            $releases = $this->filter(FlightReleaseRevision::query()->whereBelongsTo($user), $criteria, 'flight_release_revisions', 'flight_date')
                ->orderByDesc('flight_date')->orderByDesc('id')->limit(self::SOURCE_LIMIT)->get();

            foreach ($releases as $release) {
                $date = $release->flight_date ?? $release->estimated_departure_at?->startOfDay() ?? CarbonImmutable::createFromTimestamp(0);
                $this->group($groups, $release->pilot_flight_leg_id === null ? 'release:'.$release->id : 'leg:'.$release->pilot_flight_leg_id, $release, $date);
            }
        }

        if (in_array(self::SOURCE_LOGBOOK, $sources, true)) {
            $revisions = $this->filter(
                LogbookEntryRevision::query()->select('logbook_entry_revisions.*')
                    ->join('logbook_entries', 'logbook_entries.current_revision_id', '=', 'logbook_entry_revisions.id')
                    ->where('logbook_entries.user_id', $user->id),
                $criteria, 'logbook_entry_revisions', 'flight_date',
            )->with('entry')->orderByDesc('logbook_entry_revisions.flight_date')->orderByDesc('logbook_entry_revisions.id')->limit(self::SOURCE_LIMIT)->get();

            foreach ($revisions as $revision) {
                $legId = $revision->entry->pilot_flight_leg_id;
                $this->group($groups, $legId === null ? 'logbook:'.$revision->logbook_entry_id : 'leg:'.$legId, $revision, $revision->flight_date);
            }
        }

        $this->attachLegs($user, $groups);
        usort($groups, static fn (FlightSearchGroup $left, FlightSearchGroup $right): int => [$right->date->getTimestamp(), $right->key] <=> [$left->date->getTimestamp(), $left->key]);
        $page = Paginator::resolveCurrentPage();

        return (new LengthAwarePaginator(array_slice($groups, ($page - 1) * $perPage, $perPage), count($groups), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
        ]))->withQueryString();
    }

    /**
     * Applies every entered filter to one source table. Date columns are bound as
     * start-of-day instants so the comparison matches how the date cast stores them on
     * both SQLite and MySQL.
     *
     * @template TModel of PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, ?string>  $criteria
     * @return Builder<TModel>
     */
    private function filter(Builder $query, array $criteria, string $table, string $dateColumn): Builder
    {
        $flight = FlightDesignator::parse($criteria['flight'] ?? null);
        $dateFrom = filled($criteria['date_from'] ?? null) ? CarbonImmutable::parse((string) $criteria['date_from'], 'UTC')->startOfDay() : null;
        $dateTo = filled($criteria['date_to'] ?? null) ? CarbonImmutable::parse((string) $criteria['date_to'], 'UTC')->startOfDay() : $dateFrom;
        $tail = ScheduleObservationNormalizer::tail($criteria['tail'] ?? null);
        $column = static fn (string $name): string => $table.'.'.$name;
        $quick = QuickFlightQuery::parse($criteria['q'] ?? null);

        return $query
            ->when($quick?->isDate(), fn (Builder $query) => $query
                ->where($column($dateColumn), '>=', CarbonImmutable::parse((string) $quick->dateFrom, 'UTC')->startOfDay())
                ->where($column($dateColumn), '<=', CarbonImmutable::parse((string) $quick->dateTo, 'UTC')->startOfDay()))
            ->when($quick !== null && ! $quick->isDate(), fn (Builder $query) => $query->where(function (Builder $any) use ($quick, $column): void {
                if ($quick->flight !== null) {
                    $any->orWhere(fn (Builder $flight) => $this->whereFlight($flight, $quick->flight, $column));
                }

                if ($quick->airport !== null) {
                    $airports = $this->airportAliases->for($quick->airport);
                    $any->orWhereIn($column('origin'), $airports)->orWhereIn($column('destination'), $airports);
                }

                if ($quick->tail !== null) {
                    $any->orWhere($column('tail_number'), $quick->tail);
                }
            }))
            ->when($flight !== null, fn (Builder $query) => $this->whereFlight($query, $flight, $column))
            ->when(filled($criteria['from'] ?? null), fn (Builder $query) => $query->whereIn($column('origin'), $this->airportAliases->for((string) $criteria['from'])))
            ->when(filled($criteria['to'] ?? null), fn (Builder $query) => $query->whereIn($column('destination'), $this->airportAliases->for((string) $criteria['to'])))
            ->when(filled($criteria['tail'] ?? null), fn (Builder $query) => $query->where($column('tail_number'), $tail ?? ''))
            ->when($dateFrom !== null, fn (Builder $query) => $query->where($column($dateColumn), '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $query) => $query->where($column($dateColumn), '<=', $dateTo));
    }

    /**
     * The facts a record matched, for labeling each hit. Entered filters all matched; of the
     * quick term's readings, only the ones this record's own facts satisfy are listed, so a
     * single airport says whether it matched the departure or the destination.
     *
     * @param  array<string, ?string>  $criteria
     * @return list<string>
     */
    public function matchedOn(PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision $record, array $criteria): array
    {
        $quick = QuickFlightQuery::parse($criteria['q'] ?? null);
        $airports = $quick?->airport === null ? [] : $this->airportAliases->for($quick->airport);
        $flight = $quick?->flight;

        return array_values(array_unique(array_filter([
            filled($criteria['flight'] ?? null) || ($flight !== null && $record->flight_number === $flight->number && ($flight->suffix === null || $record->flight_suffix === $flight->suffix)) ? 'flight number' : null,
            filled($criteria['from'] ?? null) || in_array($record->origin, $airports, true) ? 'departure' : null,
            filled($criteria['to'] ?? null) || in_array($record->destination, $airports, true) ? 'destination' : null,
            filled($criteria['tail'] ?? null) || ($quick?->tail !== null && $record->tail_number === $quick->tail) ? 'tail' : null,
            filled($criteria['date_from'] ?? null) || $quick?->isDate() ? 'date' : null,
        ])));
    }

    /**
     * Matches the number, any entered suffix, and the carrier through its known aliases. A
     * record without a recorded carrier still matches a carrier-qualified search.
     *
     * @template TModel of PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision
     *
     * @param  Builder<TModel>  $query
     * @param  callable(string): string  $column
     * @return Builder<TModel>
     */
    private function whereFlight(Builder $query, FlightDesignator $flight, callable $column): Builder
    {
        return $query->where($column('flight_number'), $flight->number)
            ->when($flight->suffix !== null, fn (Builder $query) => $query->where($column('flight_suffix'), $flight->suffix))
            ->when($flight->carrier !== null, fn (Builder $query) => $query->where(fn (Builder $carrier) => $carrier
                ->whereIn($column('carrier'), $this->carrierAliases->groups([$flight->carrier])[$flight->carrier])
                ->orWhereNull($column('carrier'))));
    }

    /**
     * @param  array<string, FlightSearchGroup>  $groups
     */
    private function group(array &$groups, string $key, PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision $match, CarbonImmutable $date): FlightSearchGroup
    {
        if (! isset($groups[$key])) {
            return $groups[$key] = new FlightSearchGroup($key, null, [$match], $date);
        }

        $groups[$key]->add($match, $date);

        return $groups[$key];
    }

    /**
     * Loads the owned leg for groups whose leg itself did not match, so every linked result
     * opens its schedule leg.
     *
     * @param  array<string, FlightSearchGroup>  $groups
     */
    private function attachLegs(User $user, array $groups): void
    {
        $missing = [];

        foreach ($groups as $group) {
            if ($group->leg === null && str_starts_with($group->key, 'leg:')) {
                $missing[] = (int) substr($group->key, 4);
            }
        }

        if ($missing === []) {
            return;
        }

        $legs = PilotFlightLeg::query()->whereBelongsTo($user)->whereKey($missing)->get()->keyBy('id');

        foreach ($groups as $group) {
            if ($group->leg === null && str_starts_with($group->key, 'leg:')) {
                $group->leg = $legs->get((int) substr($group->key, 4));
            }
        }
    }
}
