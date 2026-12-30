<?php

namespace App\Enums;

/**
 * Evidence that brought an assignment into a pilot's schedule. Roster evidence carries
 * the most authority, a verified award supersedes a selected line.
 */
enum ScheduleSourceKind: string
{
    case BidLine = 'bid_line';
    case VerifiedAward = 'verified_award';
    case Roster = 'roster';

    public function authorityRank(): int
    {
        return match ($this) {
            self::BidLine => 1,
            self::VerifiedAward => 2,
            self::Roster => 3,
        };
    }

    public function outranks(self $other): bool
    {
        return $this->authorityRank() > $other->authorityRank();
    }

    public function disposition(): ScheduleDisposition
    {
        return $this === self::Roster ? ScheduleDisposition::Scheduled : ScheduleDisposition::Proposed;
    }

    public function label(): string
    {
        return match ($this) {
            self::BidLine => 'Selected bid line',
            self::VerifiedAward => 'Verified award',
            self::Roster => 'Roster',
        };
    }
}
