<?php

namespace App\Enums;

/**
 * How a saved release relates to the pilot's schedule. A release links to a leg only when a
 * single owned leg matches its identity; otherwise it stays available for review.
 */
enum ReleaseLinkStatus: string
{
    case Linked = 'linked';
    case NeedsReview = 'needs_review';
    case Unmatched = 'unmatched';

    public function label(): string
    {
        return match ($this) {
            self::Linked => 'Linked',
            self::NeedsReview => 'Needs review',
            self::Unmatched => 'Not linked',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Linked => 'bg-[#1B365D]/10 text-[#1B365D] dark:bg-blue-900/40 dark:text-blue-200',
            self::NeedsReview => 'bg-amber-50 text-amber-900 ring-1 ring-inset ring-[#C5A059]/60 dark:bg-amber-950/40 dark:text-amber-200',
            self::Unmatched => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
        };
    }
}
