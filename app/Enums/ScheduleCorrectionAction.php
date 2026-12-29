<?php

namespace App\Enums;

/**
 * What one entry in an assignment's correction history did. The pilot makes every change
 * except those `isPilotChange()` excludes, which repair how an import was saved.
 */
enum ScheduleCorrectionAction: string
{
    case Corrected = 'corrected';
    case Removed = 'removed';
    case Restored = 'restored';
    case ImportAccepted = 'import_accepted';
    case DuplicateCombined = 'duplicate_combined';
    case RestEndRepaired = 'rest_end_repaired';

    public function isPilotChange(): bool
    {
        return $this !== self::DuplicateCombined && $this !== self::RestEndRepaired;
    }

    public function label(): string
    {
        return match ($this) {
            self::Corrected => 'You corrected',
            self::Removed => 'You removed it from your schedule',
            self::Restored => 'You restored it to your schedule',
            self::ImportAccepted => 'You applied an import over your changes',
            self::DuplicateCombined => 'Combined with a duplicate import',
            self::RestEndRepaired => 'Restored the 24-hour rest from the roster',
        };
    }
}
