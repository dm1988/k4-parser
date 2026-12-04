<?php

namespace App\Models;

use Database\Factories\ScheduleTripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One pilot's pairing occurrence. Repeated pairing codes are valid; the occurrence
 * reference keeps the same trip across month boundaries and revisions.
 */
#[Fillable(['user_id', 'occurrence_ref', 'pairing_code', 'source_period', 'starts_on', 'ends_on'])]
class ScheduleTrip extends Model
{
    /** @use HasFactory<ScheduleTripFactory> */
    use HasFactory;

    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return array{starts_on: 'immutable_date', ends_on: 'immutable_date'}
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PilotFlightLeg, $this> */
    public function legs(): HasMany
    {
        return $this->hasMany(PilotFlightLeg::class);
    }

    /** @return HasMany<ScheduleActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(ScheduleActivity::class);
    }
}
