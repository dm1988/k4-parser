<?php

namespace App\DTOs;

use App\Enums\ReleaseLinkStatus;
use App\Models\PilotFlightLeg;
use Illuminate\Support\Collection;

/**
 * The outcome of matching a saved release to the owner's legs: one leg when the identity is
 * established, otherwise the candidates that need the pilot's review.
 */
final readonly class ReleaseLegMatch
{
    /**
     * @param  Collection<int, PilotFlightLeg>  $candidates
     */
    public function __construct(
        public ReleaseLinkStatus $status,
        public ?PilotFlightLeg $leg,
        public Collection $candidates,
        public ?string $reason = null,
    ) {}
}
