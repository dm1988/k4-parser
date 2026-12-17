<?php

namespace App\Enums;

enum ScheduleFindingSeverity: string
{
    case Warning = 'warning';
    case Caution = 'caution';

    public function label(): string
    {
        return match ($this) {
            self::Warning => 'Warning',
            self::Caution => 'Caution',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Warning => 'heroicon-s-exclamation-triangle',
            self::Caution => 'heroicon-s-exclamation-circle',
        };
    }
}
