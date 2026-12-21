<?php

namespace App\DTOs;

use App\Enums\BidWindowState;
use Carbon\CarbonImmutable;

final readonly class BidWindow
{
    /**
     * @param  CarbonImmutable  $closesAt  The latest contractual close, which Kalitta may precede.
     * @param  ?BidWindowState  $portalState  The status Kalitta listed at the last check.
     */
    public function __construct(
        public BidWindowState $state,
        public CarbonImmutable $closesAt,
        public ?BidWindowState $portalState = null,
        public ?CarbonImmutable $checkedAt = null,
    ) {}

    public function confirmedByPortal(): bool
    {
        return $this->portalState === $this->state;
    }
}
