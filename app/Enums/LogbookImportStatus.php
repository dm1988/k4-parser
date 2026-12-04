<?php

namespace App\Enums;

enum LogbookImportStatus: string
{
    case Preview = 'preview';
    case Applied = 'applied';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::Preview => 'Ready to review',
            self::Applied => 'Applied',
            self::Discarded => 'Discarded',
        };
    }
}
