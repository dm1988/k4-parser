<?php

namespace App\Enums;

/**
 * Whether an import is authoritative for every assignment in its coverage. Only a complete
 * import can establish that an omitted assignment was removed.
 */
enum ImportCompleteness: string
{
    case Complete = 'complete';
    case Partial = 'partial';

    public function label(): string
    {
        return match ($this) {
            self::Complete => 'Complete for its dates',
            self::Partial => 'Partial',
        };
    }
}
