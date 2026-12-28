<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Models\PilotFlightLeg;
use Illuminate\Support\Collection;

/**
 * One search hit with the facts that matched and a link to the owning workflow.
 */
final readonly class FlightSearchResult
{
    public function __construct(
        public string $id,
        public string $designator,
        public string $route,
        public string $date,
        public string $dateBasis,
        public string $departure,
        public ?string $tail,
        public string $source,
        public string $status,
        public string $statusClasses,
        public ?string $participation,
        public string $href,
    ) {}

    /**
     * The facts every result matched, which are the filters the pilot entered.
     *
     * @param  array<string, ?string>  $criteria
     */
    public static function matchedOn(array $criteria): string
    {
        return implode(', ', array_filter([
            filled($criteria['flight'] ?? null) ? 'flight number' : null,
            filled($criteria['from'] ?? null) ? 'departure' : null,
            filled($criteria['to'] ?? null) ? 'destination' : null,
            filled($criteria['tail'] ?? null) ? 'tail' : null,
            filled($criteria['date_from'] ?? null) ? 'date' : null,
        ]));
    }

    /**
     * @param  Collection<int, PilotFlightLeg>  $legs
     * @return list<self>
     */
    public static function collection(Collection $legs): array
    {
        return $legs->map(fn (PilotFlightLeg $leg): self => new self(
            id: $leg->public_id,
            designator: $leg->displayDesignator(),
            route: $leg->routeLabel(),
            date: $leg->service_date->format('D, M j, Y'),
            dateBasis: 'Scheduled departure date · UTC',
            departure: $leg->scheduled_departure_at->utc()->format('H:i').'Z'.($leg->scheduled_arrival_at === null ? '' : ' – '.$leg->scheduled_arrival_at->utc()->format('H:i').'Z'),
            tail: $leg->tail_number,
            source: 'Schedule · '.$leg->authority->label(),
            status: $leg->disposition->label(),
            statusClasses: $leg->disposition->badgeClasses(),
            participation: $leg->participation === FlightParticipation::Operating ? null : $leg->participation->label(),
            href: route('schedule.index', ['month' => $leg->service_date->format('Y-m')]).'#leg-'.$leg->public_id,
        ))->values()->all();
    }
}
