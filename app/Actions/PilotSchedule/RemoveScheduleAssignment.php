<?php

namespace App\Actions\PilotSchedule;

use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use App\Models\User;
use App\Services\PilotSchedule\DutyLegLinker;
use App\Services\PilotSchedule\ScheduleCorrections;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes an assignment off the pilot's active schedule without deleting it. The record keeps
 * its observations, calendar identity, logbook entry, and audit inputs, and can be restored.
 * A later import that still lists it waits for the pilot's review instead of reinstating it.
 */
class RemoveScheduleAssignment
{
    public function __construct(
        private ScheduleCorrections $corrections,
        private DutyLegLinker $dutyLegLinker,
    ) {}

    public function handle(User $user, PilotFlightLeg|ScheduleActivity $record, int $expectedRevision, ?string $reason = null): ScheduleCorrection
    {
        return DB::transaction(function () use ($user, $record, $expectedRevision, $reason): ScheduleCorrection {
            $record = $this->corrections->lockedForChange($user, $record, $expectedRevision);

            if ($record->disposition->isOffSchedule()) {
                throw ValidationException::withMessages(['correction' => 'This assignment is already off your schedule.']);
            }

            $previous = $record->disposition;
            $record->update(['disposition' => ScheduleDisposition::Removed, 'revision' => $record->revision + 1]);
            $this->dutyLegLinker->linkAround($user, [DutyLegLinker::interval($record)]);

            return $this->corrections->record($record, ScheduleCorrectionAction::Removed, [
                'disposition' => ['from' => $previous->value, 'to' => ScheduleDisposition::Removed->value],
            ], $reason);
        });
    }
}
