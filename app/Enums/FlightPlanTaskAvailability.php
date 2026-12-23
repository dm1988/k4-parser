<?php

namespace App\Enums;

enum FlightPlanTaskAvailability: string
{
    case Available = 'available';
    case NotPresent = 'not_present';
    case NotSupported = 'not_supported';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::NotPresent => 'Not present',
            self::NotSupported => 'Not supported',
        };
    }

    public function tone(): TaskTone
    {
        return match ($this) {
            self::Available => TaskTone::Neutral,
            self::NotPresent => TaskTone::Danger,
            self::NotSupported => TaskTone::Warning,
        };
    }

    public function badgeColor(): string
    {
        return $this->tone()->badgeColor();
    }

    public function dotColor(): string
    {
        return $this->tone()->dotColor();
    }
}
