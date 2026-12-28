<?php

namespace App\Models;

use App\Enums\ObservationDecision;
use Database\Factories\ScheduleObservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable parsed occurrence from one import, with the reviewer's decision and the
 * schedule record it was applied to. The payload keeps the original values.
 */
#[Fillable(['schedule_import_id', 'occurrence_key', 'subject', 'payload', 'decision', 'pilot_flight_leg_id', 'schedule_activity_id', 'decided_at'])]
#[Hidden(['payload'])]
class ScheduleObservation extends Model
{
    /** @use HasFactory<ScheduleObservationFactory> */
    use HasFactory;

    public const SUBJECT_LEG = 'leg';

    public const SUBJECT_ACTIVITY = 'activity';

    /**
     * @return array{
     *     payload: 'encrypted:array',
     *     decision: 'App\Enums\ObservationDecision',
     *     decided_at: 'immutable_datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'decision' => ObservationDecision::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ScheduleImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ScheduleImport::class, 'schedule_import_id');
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

    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->whereHas('import', fn (Builder $import) => $import->whereBelongsTo($user));
    }

    #[Scope]
    protected function pendingReview(Builder $query): void
    {
        $query->where('decision', ObservationDecision::Pending);
    }
}
