<?php

namespace App\Enums;

/** The state of a schedule extraction, as the iPhone app sees it. */
enum ScheduleExtractionStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Pending, self::Processing];
    }
}
