<?php

namespace App\Enums;

/**
 * A pilot's decision about two logbook entries that look like the same flight.
 */
enum LogbookDuplicateDecision: string
{
    /** Both entries are real flights; stop flagging the pair. */
    case Separate = 'separate';

    /** The entry is a duplicate of the other entry, which is kept. */
    case Duplicate = 'duplicate';

    /** A duplicate was restored and counts again. */
    case Restored = 'restored';

    public function label(): string
    {
        return match ($this) {
            self::Separate => 'You marked these as separate flights',
            self::Duplicate => 'You marked this entry as a duplicate',
            self::Restored => 'You restored this entry',
        };
    }
}
