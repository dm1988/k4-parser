<?php

namespace App\Enums;

/**
 * What a logbook entry records. Flight and simulator time are totalled separately, and
 * positioning and ground entries stay in their own categories.
 */
enum LogbookEntryKind: string
{
    case Flight = 'flight';
    case Simulator = 'simulator';
    case Positioning = 'positioning';
    case Ground = 'ground';

    public function label(): string
    {
        return match ($this) {
            self::Flight => 'Flight',
            self::Simulator => 'Simulator',
            self::Positioning => 'Positioning',
            self::Ground => 'Ground',
        };
    }

    public function isAirborne(): bool
    {
        return $this === self::Flight || $this === self::Positioning;
    }
}
