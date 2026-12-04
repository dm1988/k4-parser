<?php

namespace App\Services\PilotSchedule;

use App\Enums\ReleaseLinkStatus;
use App\Enums\ReleaseStatus;
use App\Models\FlightReleaseRevision;
use App\Models\PilotFlightLeg;
use App\Models\User;

/**
 * Links saved releases to legs and chooses the selected revision for a leg. Callers run these
 * methods inside a transaction. A newly linked revision becomes selected only when the leg
 * has none or the source evidence shows it supersedes the selected one; an older or
 * ambiguously ordered revision never replaces it silently.
 */
class ReleaseLinker
{
    public function __construct(private ReleaseLegMatcher $matcher) {}

    public function autoLink(User $user, FlightReleaseRevision $release): FlightReleaseRevision
    {
        $match = $this->matcher->match($user, $release);

        if ($match->leg !== null) {
            return $this->link($release, $match->leg);
        }

        $release->forceFill(['link_status' => $match->status])->save();

        return $release;
    }

    public function link(FlightReleaseRevision $release, PilotFlightLeg $leg): FlightReleaseRevision
    {
        abort_unless($release->user_id === $leg->user_id, 404);

        if ($release->pilot_flight_leg_id !== $leg->id) {
            $release->forceFill(['selected_for_leg_id' => null])->save();
        }

        $release->forceFill(['pilot_flight_leg_id' => $leg->id, 'link_status' => ReleaseLinkStatus::Linked])->save();
        $selected = FlightReleaseRevision::query()->where('selected_for_leg_id', $leg->id)->first();

        if ($selected === null || ($selected->isNot($release) && self::supersedes($release, $selected) === true)) {
            $this->select($release);
        }

        return $release;
    }

    public function select(FlightReleaseRevision $release): void
    {
        abort_if($release->pilot_flight_leg_id === null, 422);

        FlightReleaseRevision::query()->where('selected_for_leg_id', $release->pilot_flight_leg_id)
            ->whereKeyNot($release->getKey())->update(['selected_for_leg_id' => null]);
        $release->forceFill(['selected_for_leg_id' => $release->pilot_flight_leg_id])->save();
    }

    public function unlink(FlightReleaseRevision $release): void
    {
        $release->forceFill(['pilot_flight_leg_id' => null, 'selected_for_leg_id' => null, 'link_status' => ReleaseLinkStatus::Unmatched])->save();
    }

    /**
     * True when the candidate is a later recall of the same trip, or the same recall no
     * longer marked preliminary; false when it is an earlier recall; null when the source
     * evidence cannot order them.
     */
    public static function supersedes(FlightReleaseRevision $candidate, FlightReleaseRevision $selected): ?bool
    {
        if ($candidate->trip_number === null || $candidate->trip_number !== $selected->trip_number
            || ! ctype_digit((string) $candidate->recall_number) || ! ctype_digit((string) $selected->recall_number)) {
            return null;
        }

        $order = (int) $candidate->recall_number <=> (int) $selected->recall_number;

        if ($order !== 0) {
            return $order > 0;
        }

        return $selected->release_status === ReleaseStatus::Preliminary && $candidate->release_status === ReleaseStatus::NotMarkedPreliminary ? true : null;
    }
}
