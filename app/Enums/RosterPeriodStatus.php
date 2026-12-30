<?php

namespace App\Enums;

/**
 * How clearly a roster document states the period it covers.
 */
enum RosterPeriodStatus: string
{
    case Stated = 'stated';
    case Missing = 'missing';
    case Conflicting = 'conflicting';
    case Unclear = 'unclear';
}
