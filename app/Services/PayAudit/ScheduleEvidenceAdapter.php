<?php

namespace App\Services\PayAudit;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads the pilot's active schedule legs that depart in the selection and have no current confirmed
 * logbook entry in the audit. They supply scheduled times only: a scheduled leg is never treated as
 * flown, and its actual block stays missing until the pilot confirms a logbook entry.
 *
 * @phpstan-type ScheduledLeg array{
 *     leg_id: int,
 *     leg_public_id: string,
 *     leg_revision: int,
 *     leg_sequence: ?int,
 *     designator: string,
 *     route: string,
 *     tail_number: ?string,
 *     participation: string,
 *     departure_date: string,
 *     scheduled_departure_at: string,
 *     scheduled_arrival_at: ?string,
 *     scheduled_seconds: ?int,
 *     completed: bool,
 *     pairing: ?string
 * }
 * @phpstan-type ReserveActivity array{activity_id: int, activity_revision: int, dates: list<string>}
 */
class ScheduleEvidenceAdapter
{
    /** Changes when schedule selection or duration logic changes, so saved runs name it. */
    public const VERSION = 'schedule-legs-2';

    /**
     * @param  list<int>  $loggedLegIds  Legs already represented by a confirmed logbook activity.
     * @return list<ScheduledLeg>
     */
    public function legs(User $user, PayAuditSelection $selection, array $loggedLegIds): array
    {
        $from = $selection->startsOn;
        $to = $selection->endsOn;

        return $user->pilotFlightLegs()
            ->active()
            ->whereNotIn('id', $loggedLegIds)
            ->where('scheduled_departure_at', '>=', $from->toDateTimeString())
            ->where('scheduled_departure_at', '<', $to->addDay()->toDateTimeString())
            ->with('trip')
            ->orderBy('scheduled_departure_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PilotFlightLeg $leg): array => $this->leg($leg, $selection))
            ->values()
            ->all();
    }

    /**
     * The pilot's active reserve activities that touch the selection, with every UTC Day each one
     * covers inside it. A planned reserve is not evidence that reserve was performed; the audit uses
     * these only to keep reserve days visibly incomplete.
     *
     * @return list<ReserveActivity>
     */
    public function reserveActivities(User $user, PayAuditSelection $selection): array
    {
        return $this->activities($user, $selection, ScheduleActivityKind::Reserve);
    }

    /**
     * Every UTC Day in the selection that one of the pilot's active activities of a kind touches,
     * with what the schedule calls each activity there, such as its roster title. Like reserve, a
     * planned activity is never evidence that it happened; the titles are context for the pilot.
     *
     * @return array<string, list<string>> Titles by date, in date order.
     */
    public function activityTitles(User $user, PayAuditSelection $selection, ScheduleActivityKind $kind): array
    {
        $titles = [];

        foreach ($this->activityModels($user, $selection, $kind) as $activity) {
            $title = trim((string) ($activity->details['title'] ?? '')) ?: $kind->label();

            foreach ($this->datesOf($activity, $selection) as $date) {
                $titles[$date] = array_values(array_unique([...($titles[$date] ?? []), $title]));
            }
        }

        ksort($titles);

        return $titles;
    }

    /**
     * @return list<ReserveActivity>
     */
    private function activities(User $user, PayAuditSelection $selection, ScheduleActivityKind $kind): array
    {
        return $this->activityModels($user, $selection, $kind)
            ->map(fn (ScheduleActivity $activity): array => ['activity_id' => $activity->id, 'activity_revision' => $activity->revision, 'dates' => $this->datesOf($activity, $selection)])
            ->filter(fn (array $activity): bool => $activity['dates'] !== [])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, ScheduleActivity>
     */
    private function activityModels(User $user, PayAuditSelection $selection, ScheduleActivityKind $kind): Collection
    {
        $from = $selection->startsOn;
        $to = $selection->endsOn;

        return $user->scheduleActivities()
            ->active()
            ->where('kind', $kind)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $timed) => $timed->where('starts_at', '<', $to->addDay()->toDateTimeString())
                    ->where(fn (Builder $end) => $end->whereNull('ends_at')->orWhere('ends_at', '>', $from->toDateTimeString())))
                ->orWhere(fn (Builder $allDay) => $allDay->whereNull('starts_at')->whereBetween('service_date', [$from->toDateString(), $to->toDateString()])))
            ->orderBy('id')
            ->get();
    }

    /**
     * The UTC Days of the selection an activity covers.
     *
     * @return list<string>
     */
    private function datesOf(ScheduleActivity $activity, PayAuditSelection $selection): array
    {
        $first = $activity->starts_at?->utc()->startOfDay() ?? $activity->service_date;
        $last = $activity->ends_at?->utc()->subSecond()->startOfDay() ?? $first;
        $dates = [];

        for ($date = $first->max($selection->startsOn); $date->lessThanOrEqualTo($last->min($selection->endsOn)); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /**
     * Scheduled block from the scheduled departure and arrival instants, or the source's block
     * minutes when the arrival is missing. Never derived from local clock values.
     */
    public static function scheduledSeconds(PilotFlightLeg $leg): ?int
    {
        if ($leg->scheduled_arrival_at !== null && $leg->scheduled_arrival_at->greaterThanOrEqualTo($leg->scheduled_departure_at)) {
            return (int) $leg->scheduled_departure_at->diffInSeconds($leg->scheduled_arrival_at);
        }

        return $leg->block_minutes === null ? null : $leg->block_minutes * 60;
    }

    /**
     * @return ScheduledLeg
     */
    private function leg(PilotFlightLeg $leg, PayAuditSelection $selection): array
    {
        $departure = $leg->scheduled_departure_at->utc()->toDateString();

        return [
            'leg_id' => $leg->id,
            'leg_public_id' => $leg->public_id,
            'leg_revision' => $leg->revision,
            'leg_sequence' => $leg->leg_sequence,
            'designator' => $leg->displayDesignator(),
            'route' => $leg->routeLabel(),
            'tail_number' => $leg->tail_number,
            'participation' => ($leg->participation ?? FlightParticipation::Operating)->value,
            'departure_date' => $departure,
            'scheduled_departure_at' => $leg->scheduled_departure_at->utc()->toIso8601ZuluString(),
            'scheduled_arrival_at' => $leg->scheduled_arrival_at?->utc()->toIso8601ZuluString(),
            'scheduled_seconds' => self::scheduledSeconds($leg),
            'completed' => $departure <= $selection->cutoff->toDateString(),
            'pairing' => $leg->trip?->pairing_code,
        ];
    }
}
