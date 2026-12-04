<?php

namespace App\Models;

use App\Enums\ReleaseLinkStatus;
use App\Enums\ReleaseStatus;
use Database\Factories\FlightReleaseRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A release the pilot explicitly saved to their timeline. It survives clearing or replacing
 * the active brief and keeps its own estimates and observed aircraft. A leg has at most one
 * selected revision, enforced by the unique `selected_for_leg_id`.
 */
#[Fillable(['user_id', 'pilot_flight_leg_id', 'selected_for_leg_id', 'source_flight_plan_key', 'fingerprint', 'carrier', 'flight_number', 'flight_suffix', 'flight_designator', 'origin', 'destination', 'flight_date', 'estimated_departure_at', 'estimated_arrival_at', 'tail_number', 'aircraft_id', 'aircraft_type', 'trip_number', 'recall_number', 'release_status', 'link_status', 'payload'])]
#[Hidden(['payload', 'fingerprint'])]
class FlightReleaseRevision extends Model
{
    /** @use HasFactory<FlightReleaseRevisionFactory> */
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
     *     flight_date: 'immutable_date',
     *     estimated_departure_at: 'immutable_datetime',
     *     estimated_arrival_at: 'immutable_datetime',
     *     release_status: 'App\Enums\ReleaseStatus',
     *     link_status: 'App\Enums\ReleaseLinkStatus',
     *     payload: 'encrypted:array'
     * }
     */
    protected function casts(): array
    {
        return [
            'flight_date' => 'immutable_date',
            'estimated_departure_at' => 'immutable_datetime',
            'estimated_arrival_at' => 'immutable_datetime',
            'release_status' => ReleaseStatus::class,
            'link_status' => ReleaseLinkStatus::class,
            'payload' => 'encrypted:array',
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

    /** @return BelongsTo<Aircraft, $this> */
    public function aircraft(): BelongsTo
    {
        return $this->belongsTo(Aircraft::class);
    }

    public function isSelected(): bool
    {
        return $this->selected_for_leg_id !== null;
    }

    public function displayDesignator(): string
    {
        return $this->flight_designator ?? 'Flight';
    }

    public function routeLabel(): string
    {
        return ($this->origin ?? '????').'–'.($this->destination ?? '????');
    }
}
