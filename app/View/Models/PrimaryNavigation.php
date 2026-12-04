<?php

namespace App\View\Models;

use App\Models\User;
use Illuminate\Http\Request;

/** @phpstan-type Destination array{key: string, label: string, compactLabel: string, icon: string, href: string, active: bool} */
final readonly class PrimaryNavigation
{
    /**
     * @param  list<Destination>  $destinations
     */
    private function __construct(
        public array $destinations,
        public ?string $searchHref,
        public bool $searchActive,
    ) {}

    public static function for(?User $user, Request $request): self
    {
        if ($user === null) {
            return new self([], null, false);
        }

        $is = static fn (string ...$patterns): bool => $request->routeIs(...$patterns);
        $destinations = [];
        $canUseSchedule = $user->canUsePilotSchedule();
        $canUseBrief = $user->canUseFlightRelease();

        if ($canUseSchedule) {
            $destinations[] = self::destination('schedule', 'Schedule', 'calendar-days', route('schedule.index'), $is('schedule.*', 'dashboard', 'parse.index'));
        } elseif ($user->canUseScheduleExtractor()) {
            $destinations[] = self::destination('schedule', 'Schedule', 'calendar-days', route('dashboard'), $is('dashboard', 'parse.index'));
        }

        if ($canUseBrief) {
            $destinations[] = self::destination('flight-brief', 'Flight Brief', 'document-text', route('flight-release.index'), $is('flight-release.*'), compactLabel: 'Brief');
        }

        if ($user->canUsePilotLogbook()) {
            $destinations[] = self::destination('logbook', 'Logbook', 'book-open', route('logbook.index'), $is('logbook.*'));
        }

        if ($user->canUseCrewBids()) {
            $destinations[] = self::destination('bids', 'Bids', 'list-bullet', route('crew-bids.index'), $is('crew-bids.*'));
        }

        if ($canUseBrief) {
            $destinations[] = self::destination('delay-reports', 'Delay Reports', 'clock', route('flight-delays.index'), $is('flight-delays.*'), compactLabel: 'Delays');
        }

        return new self(
            destinations: $destinations,
            searchHref: $canUseSchedule ? route('flights.search') : null,
            searchActive: $is('flights.search'),
        );
    }

    /** @return Destination */
    private static function destination(string $key, string $label, string $icon, string $href, bool $active, ?string $compactLabel = null): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'compactLabel' => $compactLabel ?? $label,
            'icon' => 'heroicon-o-'.$icon,
            'href' => $href,
            'active' => $active,
        ];
    }
}
