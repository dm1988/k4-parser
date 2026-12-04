<?php

namespace App\Enums;

enum ObservationDecision: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    case Pending = 'pending';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Added',
            self::Updated => 'Updated',
            self::Unchanged => 'Unchanged',
            self::Pending => 'Needs review',
            self::Dismissed => 'Dismissed',
        };
    }
}
