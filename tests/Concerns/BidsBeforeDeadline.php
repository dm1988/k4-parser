<?php

namespace Tests\Concerns;

/** Bid lists lock once a window closes, so run these tests before the factory package's 2026-10-16 21:00 UTC deadline. */
trait BidsBeforeDeadline
{
    protected function setUpBidsBeforeDeadline(): void
    {
        $this->travelTo('2026-10-13 12:00:00');
    }
}
