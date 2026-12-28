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
 * Returns an assignment the pilot removed to the status it had before the removal, or to the
 * status its source gives it when no removal is recorded.
 */
class RestoreScheduleAssignment
{
    public function __construct(
        private ScheduleCorrections $corrections,
        private DutyLegLinker $dutyLegLinker,
    ) {}

    public function handle(User $user, PilotFlightLeg|ScheduleActivity $record, int $expectedRevision): ScheduleCorrection
    {
        return DB::transaction(function () use ($user, $record, $expectedRevision): ScheduleCorrection {
            $record = $this->corrections->lockedForChange($user, $record, $expectedRevision);

            if ($record->disposition !== ScheduleDisposition::Removed) {
                throw ValidationException::withMessages(['correction' => 'Only an assignment you removed can be restored.']);
            }

            $removal = $record->corrections()->where('action', ScheduleCorrectionAction::Removed)->first();
            $restored = ScheduleDisposition::tryFrom((string) ($removal?->changes['disposition']['from'] ?? '')) ?? $record->authority->disposition();
            $record->update(['disposition' => $restored, 'revision' => $record->revision + 1]);
            $this->dutyLegLinker->linkAround($user, [DutyLegLinker::interval($record)]);

            return $this->corrections->record($record, ScheduleCorrectionAction::Restored, [
                'disposition' => ['from' => ScheduleDisposition::Removed->value, 'to' => $restored->value],
            ]);
        });
    }
}
