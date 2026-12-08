<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The owner's scheduled flights in a period that have ended by a moment but have no confirmed
 * logbook entry: those with no entry and those still in draft. A flight that has not ended,
 * a proposed or cancelled assignment, and a ground transfer never count as missing actuals.
 */
class FlightsNeedingLogbookEntries
{
    /**
     * @param  CarbonImmutable  $from  First UTC service date of the period.
     * @param  CarbonImmutable  $until  Last UTC service date of the period.
     * @return Collection<int, PilotFlightLeg>
     */
    public function for(User $user, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $asOf): Collection
    {
        return $user->pilotFlightLegs()->with('logbookEntry')
            ->where('disposition', ScheduleDisposition::Scheduled)
            ->whereIn('participation', [FlightParticipation::Operating, FlightParticipation::Deadhead])
            ->whereBetween('service_date', [$from->startOfDay(), $until->startOfDay()])
            ->where(fn (Builder $ended) => $ended
                ->where('scheduled_arrival_at', '<=', $asOf)
                ->orWhere(fn (Builder $noArrival) => $noArrival->whereNull('scheduled_arrival_at')->where('scheduled_departure_at', '<=', $asOf)))
            ->whereDoesntHave('logbookEntry', fn (Builder $entry) => $entry->whereNotNull('current_revision_id'))
            ->orderBy('scheduled_departure_at')->orderBy('public_id')
            ->get();
    }
}
