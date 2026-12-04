<?php

namespace App\View\Models;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The signed-in Plan → Fly → Review navigation. Each destination reuses its existing route
 * and permission check; a section with no available destination is hidden, and a section
 * opens its default destination or, failing that, its first available one. Route names
 * identify the current section and destination on bookmarked pages and drill-downs.
 *
 * @phpstan-type Destination array{key: string, label: string, href: string, active: bool, demo: bool}
 * @phpstan-type Section array{key: string, label: string, href: string, active: bool, destinations: list<Destination>}
 */
final readonly class PrimaryNavigation
{
    /**
     * @param  list<Section>  $sections
     */
    private function __construct(
        public array $sections,
        public ?string $searchHref,
        public bool $searchActive,
    ) {}

    public static function for(?User $user, Request $request): self
    {
        if ($user === null) {
            return new self([], null, false);
        }

        $is = static fn (string ...$patterns): bool => $request->routeIs(...$patterns);
        $plan = [];

        if ($user->canUseCrewBids()) {
            $plan[] = self::destination('bidding', 'Bidding', route('crew-bids.index'), $is('crew-bids.*'));
        }

        if ($user->canUsePilotSchedule()) {
            $plan[] = self::destination('schedule', 'Schedule', route('schedule.index'), $is('schedule.*', 'dashboard', 'parse.index'));
        } elseif ($user->canUseScheduleExtractor()) {
            $plan[] = self::destination('schedule', 'Schedule', route('dashboard'), $is('dashboard', 'parse.index'));
        }

        $fly = [];
        $review = [];

        if ($user->canUseFlightRelease()) {
            $fly[] = self::destination('dispatch', 'Dispatch', route('flight-release.index'), $is('flight-release.*'), demo: true);
            $review[] = self::destination('reports', 'Reports', route('flight-delays.index'), $is('flight-delays.*'));
        }

        if ($user->canUsePilotLogbook()) {
            $fly[] = self::destination('logbook', 'Logbook', route('logbook.index'), $is('logbook.*'));
        }

        $sections = array_values(array_filter([
            self::section('plan', 'Plan', $plan, default: 'schedule'),
            self::section('fly', 'Fly', $fly, default: 'dispatch'),
            self::section('review', 'Review', $review, default: 'reports'),
        ]));

        return new self(
            sections: $sections,
            searchHref: $user->canUsePilotSchedule() ? route('flights.search') : null,
            searchActive: $is('flights.search'),
        );
    }

    /**
     * @return Section|null
     */
    public function currentSection(): ?array
    {
        foreach ($this->sections as $section) {
            if ($section['active']) {
                return $section;
            }
        }

        return null;
    }

    /**
     * @return Destination
     */
    private static function destination(string $key, string $label, string $href, bool $active, bool $demo = false): array
    {
        return ['key' => $key, 'label' => $label, 'href' => $href, 'active' => $active, 'demo' => $demo];
    }

    /**
     * @param  list<Destination>  $destinations
     * @return Section|null
     */
    private static function section(string $key, string $label, array $destinations, string $default): ?array
    {
        if ($destinations === []) {
            return null;
        }

        $opens = array_values(array_filter($destinations, static fn (array $destination): bool => $destination['key'] === $default))[0] ?? $destinations[0];

        return [
            'key' => $key,
            'label' => $label,
            'href' => $opens['href'],
            'active' => in_array(true, array_column($destinations, 'active'), true),
            'destinations' => $destinations,
        ];
    }
}
