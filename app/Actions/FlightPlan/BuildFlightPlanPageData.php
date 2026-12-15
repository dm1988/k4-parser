<?php

namespace App\Actions\FlightPlan;

use App\Services\FlightPlan\FlightPlanResultSerializer;
use App\View\Models\FlightPlanPageData;

class BuildFlightPlanPageData
{
    public function __construct(private readonly FlightPlanResultSerializer $serializer) {}

    /** @param array<string, mixed>|null $result */
    public function handle(?array $result): ?FlightPlanPageData
    {
        $flightPlan = $result === null ? null : $this->serializer->deserialize($result);

        return $flightPlan === null ? null : new FlightPlanPageData(flightPlan: $flightPlan);
    }
}
