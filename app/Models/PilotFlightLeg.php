<?php

namespace App\Models;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use Carbon\CarbonImmutable;
use Database\Factories\PilotFlightLegFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One pilot's flight assignment. The public ID and calendar UID are assigned once and
 * survive time corrections; the planned times follow the highest accepted authority.
 */
#[Fillable(['user_id', 'schedule_trip_id', 'schedule_activity_id', 'leg_sequence', 'carrier', 'flight_number', 'flight_suffix', 'flight_designator', 'origin', 'destination', 'service_date', 'scheduled_departure_at', 'scheduled_arrival_at', 'block_minutes', 'tail_number', 'aircraft_id', 'participation', 'disposition', 'authority', 'calendar_uid', 'revision', 'baseline_observation_id', 'current_observation_id', 'corrected_fields'])]
class PilotFlightLeg extends Model
{
    /** @use HasFactory<PilotFlightLegFactory> */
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
     *     leg_sequence: 'integer',
     *     service_date: 'immutable_date',
     *     scheduled_departure_at: 'immutable_datetime',
     *     scheduled_arrival_at: 'immutable_datetime',
     *     block_minutes: 'integer',
     *     participation: 'App\Enums\FlightParticipation',
     *     disposition: 'App\Enums\ScheduleDisposition',
     *     authority: 'App\Enums\ScheduleSourceKind',
     *     revision: 'integer',
     *     corrected_fields: 'array'
     * }
     */
    protected function casts(): array
    {
        return [
            'leg_sequence' => 'integer',
            'service_date' => 'immutable_date',
            'scheduled_departure_at' => 'immutable_datetime',
            'scheduled_arrival_at' => 'immutable_datetime',
            'block_minutes' => 'integer',
            'participation' => FlightParticipation::class,
            'disposition' => ScheduleDisposition::class,
            'authority' => ScheduleSourceKind::class,
            'revision' => 'integer',
            'corrected_fields' => 'array',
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

    /** @return BelongsTo<Aircraft, $this> */
    public function aircraft(): BelongsTo
    {
        return $this->belongsTo(Aircraft::class);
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
     * The pilot's corrections, removals, and restorations of this assignment, newest first.
     *
     * @return HasMany<ScheduleCorrection, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(ScheduleCorrection::class)->latest('id');
    }

    /**
     * Whether the pilot corrected the field, so a later import must not overwrite it silently.
     */
    public function isCorrected(string $field): bool
    {
        return array_key_exists($field, $this->corrected_fields ?? []);
    }

    /**
     * The duty period that contains this leg, derived from the schedule by `DutyLegLinker`.
     *
     * @return BelongsTo<ScheduleActivity, $this>
     */
    public function duty(): BelongsTo
    {
        return $this->belongsTo(ScheduleActivity::class, 'schedule_activity_id');
    }

    /** @return HasOne<LogbookEntry, $this> */
    public function logbookEntry(): HasOne
    {
        return $this->hasOne(LogbookEntry::class);
    }

    /** @return HasOne<FlightReleaseRevision, $this> */
    public function selectedRelease(): HasOne
    {
        return $this->hasOne(FlightReleaseRevision::class, 'selected_for_leg_id');
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNotIn('disposition', [ScheduleDisposition::Cancelled, ScheduleDisposition::Removed]);
    }

    /**
     * Whether the planned flight has ended by the given moment, using its planned arrival, or
     * its departure when no arrival is known. A flight that has not ended has no actuals yet.
     */
    public function hasEndedBy(CarbonImmutable $moment): bool
    {
        return ($this->scheduled_arrival_at ?? $this->scheduled_departure_at)->lessThanOrEqualTo($moment);
    }

    /**
     * Whether the leg is a flight the pilot records in the logbook: an operating flight, or a
     * deadhead as positioning. A ground transfer is not logged.
     */
    public function isLoggable(): bool
    {
        return $this->participation !== FlightParticipation::GroundTransfer;
    }

    public function routeLabel(): string
    {
        return $this->origin.'–'.$this->destination;
    }

    public function displayDesignator(): string
    {
        return $this->flight_designator ?? ($this->participation === FlightParticipation::GroundTransfer ? 'Ground transfer' : 'Flight');
    }

    /**
     * The leg's row in the Schedule agenda for its service month.
     */
    public function scheduleUrl(): string
    {
        return route('schedule.index', ['month' => $this->service_date->format('Y-m')]).'#leg-'.$this->public_id;
    }
}
