<?php

namespace App\Services\PilotSchedule;

use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Infrastructure\AirportCodeCache;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Searches the owner's saved schedule legs. Every filter applies to the same leg. Airport
 * aliases come only from already-resolved airport data, so a search never triggers a remote
 * lookup; an exact source code always matches.
 */
class SearchPilotFlights
{
    public const FILTERS = ['flight', 'from', 'to', 'tail', 'date_from', 'date_to'];

    public function __construct(
        private CarrierAliases $carrierAliases,
        private AirportCodeCache $airportCodes,
    ) {}

    /**
     * @param  array<string, ?string>  $criteria
     */
    public function hasCriteria(array $criteria): bool
    {
        return array_filter(array_intersect_key($criteria, array_flip(self::FILTERS)), static fn (?string $value): bool => $value !== null && $value !== '') !== [];
    }

    /**
     * Date columns are bound as start-of-day instants so the comparison matches how the
     * date cast stores them on both SQLite and MySQL.
     *
     * @param  array<string, ?string>  $criteria
     * @return LengthAwarePaginator<int, PilotFlightLeg>
     */
    public function handle(User $user, array $criteria, int $perPage = 25): LengthAwarePaginator
    {
        $flight = FlightDesignator::parse($criteria['flight'] ?? null);
        $dateFrom = filled($criteria['date_from'] ?? null) ? CarbonImmutable::parse((string) $criteria['date_from'], 'UTC')->startOfDay() : null;
        $dateTo = filled($criteria['date_to'] ?? null) ? CarbonImmutable::parse((string) $criteria['date_to'], 'UTC')->startOfDay() : $dateFrom;
        $tail = ScheduleObservationNormalizer::tail($criteria['tail'] ?? null);

        return $user->pilotFlightLegs()->active()->with('trip')
            ->when($flight !== null, function (Builder $query) use ($flight): void {
                $query->where('flight_number', $flight->number)
                    ->when($flight->suffix !== null, fn (Builder $query) => $query->where('flight_suffix', $flight->suffix))
                    ->when($flight->carrier !== null, fn (Builder $query) => $query->where(fn (Builder $carrier) => $carrier
                        ->whereIn('carrier', $this->carrierAliases->groups([$flight->carrier])[$flight->carrier])
                        ->orWhereNull('carrier')));
            })
            ->when(filled($criteria['from'] ?? null), fn (Builder $query) => $query->whereIn('origin', $this->airportAliases((string) $criteria['from'])))
            ->when(filled($criteria['to'] ?? null), fn (Builder $query) => $query->whereIn('destination', $this->airportAliases((string) $criteria['to'])))
            ->when(filled($criteria['tail'] ?? null), fn (Builder $query) => $query->where('tail_number', $tail ?? ''))
            ->when($dateFrom !== null, fn (Builder $query) => $query->where('service_date', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $query) => $query->where('service_date', '<=', $dateTo))
            ->orderByDesc('service_date')
            ->orderByDesc('scheduled_departure_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return list<string>
     */
    public function airportAliases(string $code): array
    {
        $code = strtoupper(trim($code));
        $resolution = $this->airportCodes->get($code);

        return array_values(array_unique(array_filter([
            $code,
            $resolution?->airport?->iata,
            $resolution?->airport?->icao,
        ], static fn (?string $value): bool => $value !== null && $value !== '')));
    }
}
