<?php

namespace App\DTOs;

use App\Models\FlightReleaseRevision;
use App\Models\LogbookEntryRevision;
use App\Models\PilotFlightLeg;
use Carbon\CarbonImmutable;

/**
 * One search result: a proven leg with every record linked to it that matched, or an
 * unlinked release or logbook entry on its own.
 */
final class FlightSearchGroup
{
    /**
     * @param  list<PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision>  $matches
     */
    public function __construct(
        public readonly string $key,
        public ?PilotFlightLeg $leg,
        public array $matches,
        public CarbonImmutable $date,
    ) {}

    public function add(PilotFlightLeg|FlightReleaseRevision|LogbookEntryRevision $match, CarbonImmutable $date): void
    {
        $this->matches[] = $match;

        if ($date->greaterThan($this->date)) {
            $this->date = $date;
        }
    }
}
