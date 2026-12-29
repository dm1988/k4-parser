<?php

namespace App\Actions\PilotSchedule;

use App\DTOs\ScheduleObservationData;
use App\DTOs\ScheduleRemovalScope;
use App\Enums\ObservationDecision;
use App\Models\ScheduleObservation;
use App\Models\User;
use App\Services\PilotSchedule\DutyLegLinker;
use App\Services\PilotSchedule\LayoverArrivals;
use App\Services\PilotSchedule\ReconciliationItem;
use App\Services\PilotSchedule\ScheduleReconciler;
use App\Services\PilotSchedule\ScheduleWriter;
use Illuminate\Support\Facades\DB;

/**
 * Resolves an observation that was left for review: add it as a new assignment, apply it
 * to one of the current candidates, or dismiss it. Candidates are recomputed under the
 * owner's write lock so the choice is checked against the current schedule.
 */
class ResolvePendingObservation
{
    public const DECISION_DISMISS = 'dismiss';

    public function __construct(
        private ScheduleReconciler $reconciler,
        private ScheduleWriter $writer,
        private DutyLegLinker $dutyLegLinker,
        private LayoverArrivals $layoverArrivals,
    ) {}

    public function candidates(User $user, ScheduleObservation $observation): ReconciliationItem
    {
        $import = $observation->import;
        $data = ScheduleObservationData::fromArray($observation->occurrence_key, $observation->payload);

        return $this->reconciler->plan($user, $import->source_kind, [$data], ScheduleRemovalScope::none())->items[0];
    }

    public function handle(User $user, ScheduleObservation $observation, string $decision): ObservationDecision
    {
        return DB::transaction(function () use ($user, $observation, $decision): ObservationDecision {
            if (DB::connection()->getDriverName() !== 'sqlite') {
                User::query()->whereKey($user->id)->lockForUpdate()->first();
            }

            $observation = ScheduleObservation::query()->ownedBy($user)->pendingReview()->with('import')->findOrFail($observation->id);

            if ($decision === self::DECISION_DISMISS) {
                $observation->update(['decision' => ObservationDecision::Dismissed, 'decided_at' => now()]);

                return ObservationDecision::Dismissed;
            }

            $item = $this->candidates($user, $observation);
            $outcome = $this->writer->apply($user, $observation->import, $item, $decision, $observation);
            $this->layoverArrivals->alignAround($user, [$item->observation->interval()]);
            $this->dutyLegLinker->linkAround($user, [$item->observation->interval()]);

            return $outcome;
        });
    }
}
