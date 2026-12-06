<?php

namespace App\Enums;

/**
 * Facts a pilot asserts inside the audit. Assertions never edit the logbook; a correction to a
 * flight fact goes through a logbook amendment instead.
 */
enum PayAuditInputType: string
{
    /** Whether a confirmed flight belongs to the audit's compensation context. */
    case Inclusion = 'inclusion';

    /** That a revision's reported total is its actual payable block, when OUT/IN are missing. */
    case BlockBasis = 'block_basis';

    /** Whether a deadhead segment was on a passenger or a non-passenger carrier (CBA §5.H.1). */
    case DeadheadCarrier = 'deadhead_carrier';

    /** Whether a UTC Day was a Scheduled Duty Free Day Off (CBA §2, §5.D.2, §5.L). */
    case DayStatus = 'day_status';

    /** Whether a UTC Day was a company-assigned, unpaid one-in-seven (CBA §5.D.6, §18.G.3). */
    case OneInSeven = 'one_in_seven';

    /** @return list<string> */
    public function values(): array
    {
        return match ($this) {
            self::Inclusion => ['include', 'exclude'],
            self::BlockBasis => ['reported_total'],
            self::DeadheadCarrier => ['passenger', 'non_passenger'],
            self::DayStatus => ['day_off', 'work_day'],
            self::OneInSeven => ['assigned', 'not_assigned'],
        };
    }
}
