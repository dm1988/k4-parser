<?php

namespace App\Enums;

enum ScheduleDisposition: string
{
    case Proposed = 'proposed';
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';

    /** Taken off the schedule by the pilot; restorable, unlike a source's cancellation. */
    case Removed = 'removed';

    /** A second copy of a saved assignment, kept with its import history but not shown. */
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Proposed',
            self::Scheduled => 'Scheduled',
            self::Cancelled => 'Cancelled',
            self::Removed => 'Removed by you',
            self::Duplicate => 'Duplicate',
        };
    }

    /**
     * Whether the assignment is off the active schedule, by a source, by the pilot, or as a
     * copy of another assignment.
     */
    public function isOffSchedule(): bool
    {
        return in_array($this, [self::Cancelled, self::Removed, self::Duplicate], true);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Proposed => 'bg-amber-50 text-amber-900 ring-1 ring-inset ring-[#C5A059]/60 dark:bg-amber-950/40 dark:text-amber-200',
            self::Scheduled => 'bg-[#1B365D]/10 text-[#1B365D] dark:bg-blue-900/40 dark:text-blue-200',
            self::Cancelled => 'bg-slate-100 text-slate-600 line-through dark:bg-slate-800 dark:text-slate-400',
            self::Removed, self::Duplicate => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
        };
    }
}
