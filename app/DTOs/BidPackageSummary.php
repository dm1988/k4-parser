<?php

namespace App\DTOs;

/**
 * The identifying details of a bid package that the K4 Bids page shows and links to.
 */
final readonly class BidPackageSummary
{
    public function __construct(
        public int $id,
        public string $period,
        public string $fleet,
        public string $sourceRevision,
        public bool $isArchived,
    ) {}
}
