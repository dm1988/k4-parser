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

    /** @return list<string> */
    public function values(): array
    {
        return match ($this) {
            self::Inclusion => ['include', 'exclude'],
            self::BlockBasis => ['reported_total'],
            self::DeadheadCarrier => ['passenger', 'non_passenger'],
        };
    }
}
