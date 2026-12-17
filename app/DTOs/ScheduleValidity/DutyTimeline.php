<?php

namespace App\DTOs\ScheduleValidity;

/** Every known duty from an upload, in UTC order, before any event filter is applied. */
final readonly class DutyTimeline
{
    /**
     * @param  list<DutyPeriod>  $periods
     * @param  list<DutyActivity>  $oneInSevenRests
     * @param  array<string, bool>  $domesticStations  Stations with a resolved location, true inside the contiguous 48 states or DC
     * @param  list<string>  $unassessed
     */
    public function __construct(
        public array $periods,
        public array $oneInSevenRests,
        public array $domesticStations,
        public array $unassessed,
        public bool $isSingleTrip = false,
    ) {}

    /**
     * @param  list<string>  $stations
     * @return bool|null Null when the answer depends on a station that could not be located
     */
    public function isDomestic(array $stations): ?bool
    {
        $isComplete = $stations !== [];

        foreach ($stations as $station) {
            $isDomestic = $this->domesticStations[$station] ?? null;

            if ($isDomestic === false) {
                return false;
            }

            $isComplete = $isComplete && $isDomestic === true;
        }

        return $isComplete ? true : null;
    }
}
