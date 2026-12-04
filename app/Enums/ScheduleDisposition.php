<?php

namespace App\Enums;

enum ScheduleDisposition: string
{
    case Proposed = 'proposed';
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Proposed',
            self::Scheduled => 'Scheduled',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Proposed => 'bg-amber-50 text-amber-900 ring-1 ring-inset ring-[#C5A059]/60 dark:bg-amber-950/40 dark:text-amber-200',
            self::Scheduled => 'bg-[#1B365D]/10 text-[#1B365D] dark:bg-blue-900/40 dark:text-blue-200',
            self::Cancelled => 'bg-slate-100 text-slate-600 line-through dark:bg-slate-800 dark:text-slate-400',
        };
    }
}
