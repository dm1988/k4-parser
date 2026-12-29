<?php

namespace App\Services\PilotSchedule;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Keeps a layover from starting before the flight into it lands. A roster dates a layover from
 * the planned arrival, so when a later source moves only the flight, the layover still starts
 * at the old arrival. A start the pilot corrected is left alone.
 */
class LayoverArrivals
{
    public function __construct(private ScheduleCorrections $corrections) {}

    /**
     * Moves the start of each layover that begins while a scheduled flight to its station,
     * departing within the span of the given intervals, is still in the air.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $intervals
     * @return int The number of layovers moved.
     */
    public function alignAround(User $user, array $intervals): int
    {
        if ($intervals === []) {
            return 0;
        }

        $legs = $user->pilotFlightLegs()->where('disposition', ScheduleDisposition::Scheduled)
            ->whereNotNull('scheduled_arrival_at')
            ->whereBetween('scheduled_departure_at', [min(array_column($intervals, 0)), max(array_column($intervals, 1))])
            ->orderBy('scheduled_departure_at')->get();

        if ($legs->isEmpty()) {
            return 0;
        }

        $layovers = $user->scheduleActivities()->where('disposition', ScheduleDisposition::Scheduled)
            ->where('kind', ScheduleActivityKind::Layover)->where('all_day', false)
            ->whereBetween('starts_at', [$legs->min('scheduled_departure_at'), $legs->max('scheduled_arrival_at')])
            ->get();
        $moved = 0;

        foreach ($layovers as $layover) {
            $leg = $layover->isCorrected('starts_at') ? null
                : $legs->first(fn (PilotFlightLeg $leg): bool => $this->startsBeforeArrival($layover, $leg));

            if ($leg !== null) {
                $this->moveStart($layover, $leg->scheduled_arrival_at);
                $moved++;
            }
        }

        return $moved;
    }

    private function startsBeforeArrival(ScheduleActivity $layover, PilotFlightLeg $leg): bool
    {
        return $layover->station === $leg->destination
            && $layover->starts_at->greaterThan($leg->scheduled_departure_at)
            && $layover->starts_at->lessThan($leg->scheduled_arrival_at)
            && $layover->ends_at?->greaterThan($leg->scheduled_arrival_at) === true;
    }

    private function moveStart(ScheduleActivity $layover, CarbonImmutable $arrival): void
    {
        $previousStart = $this->corrections->current($layover, 'starts_at');
        $layover->update([
            'starts_at' => $arrival,
            'service_date' => $arrival->utc()->toDateString(),
            'revision' => $layover->revision + 1,
        ]);
        $this->corrections->record($layover, ScheduleCorrectionAction::LayoverStartMoved, [
            'starts_at' => ['from' => $previousStart, 'to' => $this->corrections->current($layover, 'starts_at')],
        ]);
    }
}
