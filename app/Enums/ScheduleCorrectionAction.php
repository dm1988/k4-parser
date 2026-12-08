<?php

namespace App\Enums;

/**
 * What one entry in an assignment's correction history did.
 */
enum ScheduleCorrectionAction: string
{
    case Corrected = 'corrected';
    case Removed = 'removed';
    case Restored = 'restored';
    case ImportAccepted = 'import_accepted';

    public function label(): string
    {
        return match ($this) {
            self::Corrected => 'You corrected',
            self::Removed => 'You removed it from your schedule',
            self::Restored => 'You restored it to your schedule',
            self::ImportAccepted => 'You applied an import over your changes',
        };
    }
}
