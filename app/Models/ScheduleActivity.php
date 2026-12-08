<?php

namespace App\Models;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use Database\Factories\ScheduleActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pilot's duty period, reserve, layover, training, or other non-flight assignment.
 * All-day assignments keep their date in `service_date` without invented hours.
 */
#[Fillable(['user_id', 'schedule_trip_id', 'kind', 'station', 'starts_at', 'ends_at', 'service_date', 'all_day', 'disposition', 'authority', 'calendar_uid', 'details', 'revision', 'baseline_observation_id', 'current_observation_id'])]
#[Hidden(['details'])]
class ScheduleActivity extends Model
{
    /** @use HasFactory<ScheduleActivityFactory> */
    use HasFactory;

    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return array{
     *     kind: 'App\Enums\ScheduleActivityKind',
     *     starts_at: 'immutable_datetime',
     *     ends_at: 'immutable_datetime',
     *     service_date: 'immutable_date',
     *     all_day: 'boolean',
     *     disposition: 'App\Enums\ScheduleDisposition',
     *     authority: 'App\Enums\ScheduleSourceKind',
     *     details: 'encrypted:array',
     *     revision: 'integer'
     * }
     */
    protected function casts(): array
    {
        return [
            'kind' => ScheduleActivityKind::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'service_date' => 'immutable_date',
            'all_day' => 'boolean',
            'disposition' => ScheduleDisposition::class,
            'authority' => ScheduleSourceKind::class,
            'details' => 'encrypted:array',
            'revision' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ScheduleTrip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(ScheduleTrip::class, 'schedule_trip_id');
    }

    /** @return BelongsTo<ScheduleObservation, $this> */
    public function baselineObservation(): BelongsTo
    {
        return $this->belongsTo(ScheduleObservation::class, 'baseline_observation_id');
    }

    /** @return BelongsTo<ScheduleObservation, $this> */
    public function currentObservation(): BelongsTo
    {
        return $this->belongsTo(ScheduleObservation::class, 'current_observation_id');
    }

    /**
     * The flight legs this duty period contains, ordered by departure.
     *
     * @return HasMany<PilotFlightLeg, $this>
     */
    public function legs(): HasMany
    {
        return $this->hasMany(PilotFlightLeg::class)->orderBy('scheduled_departure_at')->orderBy('public_id');
    }

    /**
     * The activity's row in the Schedule agenda for its service month.
     */
    public function scheduleUrl(): string
    {
        return route('schedule.index', ['month' => $this->service_date->format('Y-m')]).'#activity-'.$this->public_id;
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('disposition', '!=', ScheduleDisposition::Cancelled);
    }
}
