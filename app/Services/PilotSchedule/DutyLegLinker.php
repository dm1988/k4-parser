<?php

namespace App\Services\PilotSchedule;

use App\Enums\ScheduleActivityKind;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Links each of the owner's flight legs to the duty period that contains it. A leg belongs to
 * a flight or general duty when its scheduled departure falls between the duty's report and
 * release and neither is off the schedule; legs and duties on different trips never link. A leg that
 * fits multiple duties uses a unique full-leg match when available. Ambiguous legs stay unlinked. The link is derived from the schedule,
 * so it is recomputed for the affected time span after each change rather than stored as a
 * pilot decision.
 */
class DutyLegLinker
{
    /** Duty kinds that contain flight legs. */
    private const DUTY_KINDS = [ScheduleActivityKind::FlightDuty, ScheduleActivityKind::Duty];

    /**
     * Recomputes the links for legs departing within the span of the given intervals, and for
     * legs already linked to a duty in that span, so a duty that moved releases its old legs.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $intervals
     * @return int The number of legs whose link changed.
     */
    public function linkAround(User $user, array $intervals): int
    {
        if ($intervals === []) {
            return 0;
        }

        $from = min(array_column($intervals, 0));
        $to = max(array_column($intervals, 1));
        $duties = $user->scheduleActivities()->active()
            ->whereIn('kind', self::DUTY_KINDS)
            ->whereNotNull('starts_at')->whereNotNull('ends_at')
            ->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)
            ->get(['id', 'schedule_trip_id', 'starts_at', 'ends_at']);
        $legs = $user->pilotFlightLegs()
            ->where(fn ($query) => $query
                ->whereBetween('scheduled_departure_at', [$from, $to])
                ->orWhereIn('schedule_activity_id', $duties->modelKeys()))
            ->get(['id', 'user_id', 'schedule_trip_id', 'schedule_activity_id', 'scheduled_departure_at', 'scheduled_arrival_at', 'disposition']);
        $changed = 0;

        foreach ($legs as $leg) {
            $dutyId = $leg->disposition->isOffSchedule() ? null : $this->containingDuty($leg, $duties)?->id;

            if ($leg->schedule_activity_id !== $dutyId) {
                $leg->update(['schedule_activity_id' => $dutyId]);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * The interval a saved assignment occupies, for spans that include records removed from
     * the schedule.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function interval(PilotFlightLeg|ScheduleActivity $record): array
    {
        if ($record instanceof PilotFlightLeg) {
            return [$record->scheduled_departure_at, $record->scheduled_arrival_at ?? $record->scheduled_departure_at];
        }

        $start = $record->starts_at ?? $record->service_date->startOfDay();

        return [$start, $record->ends_at ?? $record->service_date->endOfDay()];
    }

    /**
     * @param  Collection<int, ScheduleActivity>  $duties
     */
    private function containingDuty(PilotFlightLeg $leg, Collection $duties): ?ScheduleActivity
    {
        $departure = $leg->scheduled_departure_at;
        $candidates = $duties->filter(fn (ScheduleActivity $duty): bool => $duty->starts_at !== null && $duty->ends_at !== null
            && $departure->betweenIncluded($duty->starts_at, $duty->ends_at)
            && ($leg->schedule_trip_id === null || $duty->schedule_trip_id === null || $leg->schedule_trip_id === $duty->schedule_trip_id));

        if ($candidates->count() > 1 && $leg->schedule_trip_id !== null) {
            $candidates = $candidates->where('schedule_trip_id', $leg->schedule_trip_id);
        }

        if ($candidates->count() > 1 && $leg->scheduled_arrival_at !== null && $leg->scheduled_arrival_at->greaterThan($departure)) {
            $candidates = $candidates->filter(fn (ScheduleActivity $duty): bool => $leg->scheduled_arrival_at->lessThanOrEqualTo($duty->ends_at));
        }

        return $candidates->count() === 1 ? $candidates->first() : null;
    }
}
