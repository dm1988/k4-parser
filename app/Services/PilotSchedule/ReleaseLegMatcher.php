<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ReleaseLegMatch;
use App\Enums\ReleaseLinkStatus;
use App\Models\FlightReleaseRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;
use App\Services\FlightPlan\SavedReleaseFields;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finds the owner's leg for a saved release. A release links automatically only when one
 * active leg has the same flight number, compatible carrier and suffix, the same direction
 * between equivalent airports, and a departure within the window of the release estimate.
 * Missing identity, ties, and large time shifts are left for review.
 */
class ReleaseLegMatcher
{
    /** A scheduled departure further than this from the release ETD needs review. */
    public const MAX_SHIFT_MINUTES = 360;

    private const SUGGESTION_LIMIT = 10;

    public function __construct(
        private CarrierAliases $carrierAliases,
        private AirportAliases $airportAliases,
    ) {}

    public function match(User $user, FlightReleaseRevision $release): ReleaseLegMatch
    {
        $anchor = $this->anchorDate($release);

        if ($release->flight_number === null || $release->origin === null || $release->destination === null || $anchor === null) {
            return new ReleaseLegMatch(ReleaseLinkStatus::Unmatched, null, collect(), 'The release is missing its flight number, route, or date.');
        }

        $candidates = $this->window($user, $anchor)
            ->where('flight_number', $release->flight_number)
            ->whereIn('origin', $this->endpoint($release, 'departure'))
            ->whereIn('destination', $this->endpoint($release, 'destination'))
            ->get()
            ->filter(fn (PilotFlightLeg $leg): bool => $this->compatibleDesignator($release, $leg))
            ->values();

        if ($candidates->isEmpty()) {
            return new ReleaseLegMatch(ReleaseLinkStatus::Unmatched, null, $candidates, 'No flight in your schedule matches this release.');
        }

        $close = $release->estimated_departure_at === null ? $candidates : $candidates->filter(
            fn (PilotFlightLeg $leg): bool => abs($leg->scheduled_departure_at->diffInMinutes($release->estimated_departure_at)) <= self::MAX_SHIFT_MINUTES,
        )->values();

        if ($close->count() === 1) {
            return new ReleaseLegMatch(ReleaseLinkStatus::Linked, $close->first(), $candidates);
        }

        return new ReleaseLegMatch(
            ReleaseLinkStatus::NeedsReview,
            null,
            $candidates,
            $close->isEmpty() ? 'The scheduled departure differs from the release estimate by more than six hours.' : 'More than one flight in your schedule matches this release.',
        );
    }

    /**
     * Owned legs a pilot can choose for a release: the same flight number or the same
     * direction between equivalent airports, around the release date.
     *
     * @return Collection<int, PilotFlightLeg>
     */
    public function suggestions(User $user, FlightReleaseRevision $release): Collection
    {
        $anchor = $this->anchorDate($release);

        if ($anchor === null) {
            return collect();
        }

        return $this->window($user, $anchor)
            ->where(function (Builder $query) use ($release): void {
                $query->when($release->flight_number !== null, fn (Builder $query) => $query->orWhere('flight_number', $release->flight_number))
                    ->when($release->origin !== null && $release->destination !== null, fn (Builder $query) => $query->orWhere(fn (Builder $route) => $route
                        ->whereIn('origin', $this->endpoint($release, 'departure'))
                        ->whereIn('destination', $this->endpoint($release, 'destination'))));
            })
            ->when($release->flight_number === null && ($release->origin === null || $release->destination === null), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->orderBy('scheduled_departure_at')
            ->orderBy('public_id')
            ->limit(self::SUGGESTION_LIMIT)
            ->get();
    }

    /**
     * @return Builder<PilotFlightLeg>
     */
    private function window(User $user, CarbonImmutable $anchor): Builder
    {
        return PilotFlightLeg::query()->whereBelongsTo($user)->active()
            ->whereBetween('service_date', [$anchor->subDay(), $anchor->addDay()]);
    }

    private function anchorDate(FlightReleaseRevision $release): ?CarbonImmutable
    {
        return $release->estimated_departure_at?->utc()->startOfDay() ?? $release->flight_date?->startOfDay();
    }

    /**
     * @return list<string>
     */
    private function endpoint(FlightReleaseRevision $release, string $endpoint): array
    {
        return $this->airportAliases->for(...SavedReleaseFields::endpointCodes($release->payload, $endpoint), ...array_filter([$endpoint === 'departure' ? $release->origin : $release->destination]));
    }

    private function compatibleDesignator(FlightReleaseRevision $release, PilotFlightLeg $leg): bool
    {
        if ($release->flight_suffix !== null && $leg->flight_suffix !== null && $release->flight_suffix !== $leg->flight_suffix) {
            return false;
        }

        if ($release->carrier === null || $leg->carrier === null) {
            return true;
        }

        return in_array($leg->carrier, $this->carrierAliases->groups([$release->carrier])[$release->carrier], true);
    }
}
