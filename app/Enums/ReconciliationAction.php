<?php

namespace App\Enums;

enum ReconciliationAction: string
{
    case Create = 'create';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case Review = 'review';

    public function label(): string
    {
        return match ($this) {
            self::Create => 'New',
            self::Update => 'Changed',
            self::Unchanged => 'No change',
            self::Review => 'Needs review',
        };
    }
}
