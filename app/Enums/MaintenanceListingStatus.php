<?php

namespace App\Enums;

/**
 * Whether the release lists maintenance items, confirms that it lists none, or has no maintenance section at all.
 */
enum MaintenanceListingStatus: string
{
    case Listed = 'listed';
    case NoneListed = 'none_listed';
    case NotPresent = 'not_present';

    public static function fromSource(bool $sectionPresent, int $itemCount): self
    {
        return match (true) {
            $itemCount > 0 => self::Listed,
            $sectionPresent => self::NoneListed,
            default => self::NotPresent,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Listed => 'Items listed',
            self::NoneListed => 'None listed',
            self::NotPresent => 'Not present',
        };
    }

    public function tone(): TaskTone
    {
        return match ($this) {
            self::Listed => TaskTone::Warning,
            self::NoneListed => TaskTone::Success,
            self::NotPresent => TaskTone::Danger,
        };
    }
}
