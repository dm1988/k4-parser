<?php

namespace App\View\Models;

use App\DTOs\FlightSearchGroup;
use App\Enums\FlightParticipation;
use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntry;
use App\Models\LogbookEntryRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\Logbook\LogbookDuration;
use Closure;
use Illuminate\Support\Collection;

/**
 * One search result with the facts each matching source recorded and links to the owning
 * workflows. Matched details stay visible even when the linked leg shows newer facts.
 *
 * @phpstan-type Match array{source: string, label: string, date: string, dateBasis: string, time: ?string, tail: ?string, detail: ?string, href: ?string, matchedOn: string}
 * @phpstan-type Link array{label: string, href: string}
 * @phpstan-type Filter array{label: string, value: string, href: string}
 */
final readonly class FlightSearchResultViewModel
{
    public const SOURCE_LABELS = ['schedule' => 'Schedule', 'dispatch' => 'Dispatch', 'logbook' => 'Logbook'];

    /**
     * @param  list<Match>  $matches
     * @param  list<Link>  $links
     */
    public function __construct(
        public string $id,
        public string $designator,
        public string $route,
        public ?string $status,
        public ?string $statusClasses,
        public ?string $participation,
        public array $matches,
        public array $links,
    ) {}

    /**
     * The entered criteria as removable chips. Removing one keeps every other criterion, and
     * a date range is one chip.
     *
     * @param  array<string, ?string>  $criteria
     * @return list<Filter>
     */
    public static function activeFilters(array $criteria, ?string $source): array
    {
        $query = array_filter([...$criteria, 'source' => $source], filled(...));
        $without = static fn (string ...$keys): string => route('flights.search', array_diff_key($query, array_flip($keys)));
        $dates = filled($query['date_from'] ?? null) ? $query['date_from'].(filled($query['date_to'] ?? null) && $query['date_to'] !== $query['date_from'] ? ' – '.$query['date_to'] : '') : null;

        return array_values(array_filter([
            filled($query['q'] ?? null) ? ['label' => 'Search', 'value' => strtoupper((string) $query['q']), 'href' => $without('q')] : null,
            filled($query['flight'] ?? null) ? ['label' => 'Flight', 'value' => strtoupper((string) $query['flight']), 'href' => $without('flight')] : null,
            filled($query['from'] ?? null) ? ['label' => 'From', 'value' => strtoupper((string) $query['from']), 'href' => $without('from')] : null,
            filled($query['to'] ?? null) ? ['label' => 'To', 'value' => strtoupper((string) $query['to']), 'href' => $without('to')] : null,
            filled($query['tail'] ?? null) ? ['label' => 'Tail', 'value' => strtoupper((string) $query['tail']), 'href' => $without('tail')] : null,
            $dates !== null ? ['label' => 'Date', 'value' => $dates, 'href' => $without('date_from', 'date_to')] : null,
            filled($query['source'] ?? null) ? ['label' => 'Source', 'value' => self::SOURCE_LABELS[$query['source']] ?? (string) $query['source'], 'href' => $without('source')] : null,
        ]));
    }

    /**
     * @param  Collection<int, FlightSearchGroup>  $groups
     * @param  Closure(PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision): list<string>  $matchedOn
     * @return list<self>
     */
    public static function collection(User $user, Collection $groups, Closure $matchedOn): array
    {
        $legIds = $groups->map(fn (FlightSearchGroup $group): ?int => $group->leg?->id)->filter()->values()->all();
        $releases = $user->canSaveFlightReleases()
            ? FlightReleaseRevision::query()->whereBelongsTo($user)->whereIn('selected_for_leg_id', $legIds)->get()->keyBy('selected_for_leg_id')
            : collect();
        $entries = $user->canUsePilotLogbook()
            ? LogbookEntry::query()->whereBelongsTo($user)->whereIn('pilot_flight_leg_id', $legIds)->get()->keyBy('pilot_flight_leg_id')
            : collect();

        return $groups->map(function (FlightSearchGroup $group) use ($releases, $entries, $matchedOn): self {
            $leg = $group->leg;
            $headline = $leg ?? $group->matches[0];
            $links = [];

            if ($leg !== null) {
                $links[] = ['label' => 'Schedule', 'href' => $leg->scheduleUrl()];
                $release = $releases->get($leg->id);
                $entry = $entries->get($leg->id);

                if ($release instanceof FlightReleaseRevision) {
                    $links[] = ['label' => 'Release', 'href' => self::releaseHref($release)];
                }

                if ($entry instanceof LogbookEntry) {
                    $links[] = ['label' => 'Logbook', 'href' => route('logbook.entries.show', $entry->public_id)];
                }
            }

            return new self(
                id: match (true) {
                    $headline instanceof PilotFlightLeg, $headline instanceof FlightReleaseRevision => $headline->public_id,
                    default => $headline->entry->public_id,
                },
                designator: $headline instanceof PilotFlightLeg ? $headline->displayDesignator() : ($headline->flight_designator ?? ($headline instanceof LogbookEntryRevision ? $headline->kind->label() : 'Flight')),
                route: ($headline->routeLabel() ?? ''),
                status: $leg?->disposition->label(),
                statusClasses: $leg?->disposition->badgeClasses(),
                participation: $leg === null || $leg->participation === FlightParticipation::Operating ? null : $leg->participation->label(),
                matches: array_map(static fn (PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision $record): array => [
                    ...self::match($record),
                    'matchedOn' => implode(', ', $matchedOn($record)),
                ], $group->matches),
                links: $links,
            );
        })->values()->all();
    }

    /**
     * @return array{source: string, label: string, date: string, dateBasis: string, time: ?string, tail: ?string, detail: ?string, href: ?string}
     */
    private static function match(PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision $record): array
    {
        return match (true) {
            $record instanceof PilotFlightLeg => [
                'source' => 'schedule',
                'label' => 'Schedule · '.$record->authority->label(),
                'date' => $record->service_date->format('D, M j, Y'),
                'dateBasis' => 'Scheduled departure date · UTC',
                'time' => $record->scheduled_departure_at->utc()->format('H:i').'Z'.($record->scheduled_arrival_at === null ? '' : ' – '.$record->scheduled_arrival_at->utc()->format('H:i').'Z'),
                'tail' => $record->tail_number,
                'detail' => null,
                'href' => $record->scheduleUrl(),
            ],
            $record instanceof FlightReleaseRevision => [
                'source' => 'dispatch',
                'label' => 'Dispatch · Saved release',
                'date' => $record->flight_date?->format('D, M j, Y') ?? 'Date unknown',
                'dateBasis' => 'Release date',
                'time' => $record->estimated_departure_at === null ? null : 'ETD '.$record->estimated_departure_at->utc()->format('H:i').'Z',
                'tail' => $record->tail_number,
                'detail' => implode(' · ', array_filter([$record->recall_number === null ? null : 'Recall '.$record->recall_number, $record->release_status->savedLabel(), $record->isSelected() ? 'Selected' : null])),
                'href' => self::releaseHref($record),
            ],
            default => [
                'source' => 'logbook',
                'label' => 'Logbook · Confirmed',
                'date' => $record->flight_date->format('D, M j, Y'),
                'dateBasis' => 'Recorded flight date',
                'time' => $record->out_at === null ? null : 'OUT '.$record->out_at->utc()->format('H:i').'Z',
                'tail' => $record->tail_number,
                'detail' => $record->total_seconds === null ? null : 'Total '.LogbookDuration::clock($record->total_seconds),
                'href' => route('logbook.entries.show', $record->entry->public_id),
            ],
        };
    }

    private static function releaseHref(FlightReleaseRevision $release): string
    {
        return route('flight-release.saved.index', ['release' => $release->public_id]);
    }
}
