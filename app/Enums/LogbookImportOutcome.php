<?php

namespace App\Enums;

/**
 * The preview outcome for one logical record of a logbook import.
 */
enum LogbookImportOutcome: string
{
    case New = 'new';
    case Duplicate = 'duplicate';
    case Changed = 'changed';
    case PossibleMatch = 'possible_match';
    case NeedsReview = 'needs_review';
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Duplicate => 'Already imported',
            self::Changed => 'Changed since import',
            self::PossibleMatch => 'Possible duplicate',
            self::NeedsReview => 'Needs review',
            self::Invalid => 'Cannot import',
        };
    }

    /** New rows are selected by default; changed and possible duplicates need an explicit choice. */
    public function isSelectable(): bool
    {
        return in_array($this, [self::New, self::Changed, self::PossibleMatch], true);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::New => 'bg-[#1B365D]/10 text-[#1B365D] dark:bg-blue-900/40 dark:text-blue-200',
            self::Duplicate => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
            self::Changed, self::PossibleMatch => 'bg-amber-50 text-amber-900 ring-1 ring-inset ring-[#C5A059]/60 dark:bg-amber-950/40 dark:text-amber-200',
            self::NeedsReview, self::Invalid => 'bg-red-50 text-red-800 ring-1 ring-inset ring-red-200 dark:bg-red-950/40 dark:text-red-200 dark:ring-red-800',
        };
    }
}
