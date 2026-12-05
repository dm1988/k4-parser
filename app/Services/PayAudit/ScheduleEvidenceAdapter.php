<?php

namespace App\Services\PayAudit;

use App\Enums\FlightParticipation;
use App\Models\PilotFlightLeg;
use App\Models\User;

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
 */
class ScheduleEvidenceAdapter
{
    /** Changes when schedule selection or duration logic changes, so saved runs name it. */
    public const VERSION = 'schedule-legs-1';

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
