<?php

namespace App\Models;

use App\Enums\ScheduleCorrectionAction;
use Database\Factories\ScheduleCorrectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One append-only entry in an assignment's correction history. `changes` maps each field to
 * its value before and after, in the normalized form `ScheduleCorrectionFields` defines.
 */
#[Fillable(['user_id', 'pilot_flight_leg_id', 'schedule_activity_id', 'schedule_import_id', 'action', 'changes', 'reason', 'record_revision'])]
#[Hidden(['reason'])]
class ScheduleCorrection extends Model
{
    /** @use HasFactory<ScheduleCorrectionFactory> */
    use HasFactory;

    /**
     * @return array{
     *     action: 'App\Enums\ScheduleCorrectionAction',
     *     changes: 'array',
     *     reason: 'encrypted',
     *     record_revision: 'integer'
     * }
     */
    protected function casts(): array
    {
        return [
            'action' => ScheduleCorrectionAction::class,
            'changes' => 'array',
            'reason' => 'encrypted',
            'record_revision' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PilotFlightLeg, $this> */
    public function leg(): BelongsTo
    {
        return $this->belongsTo(PilotFlightLeg::class, 'pilot_flight_leg_id');
    }

    /** @return BelongsTo<ScheduleActivity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(ScheduleActivity::class, 'schedule_activity_id');
    }

    /** @return BelongsTo<ScheduleImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ScheduleImport::class, 'schedule_import_id');
    }
}
