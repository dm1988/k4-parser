<?php

namespace App\Models;

use App\Enums\LogbookEntryKind;
use App\Enums\LogbookEntrySource;
use Database\Factories\LogbookEntryRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable confirmed snapshot of a logbook entry. Durations are whole seconds; unknown
 * values stay null so they remain distinct from a recorded zero or `false`.
 */
#[Fillable(['logbook_entry_id', 'number', 'previous_revision_id', 'source', 'confirmed_at', 'amendment_reason', 'kind', 'flight_date', 'carrier', 'flight_number', 'flight_suffix', 'flight_designator', 'origin', 'destination', 'tail_number', 'aircraft_id', 'aircraft_type', 'time_basis', 'out_at', 'off_at', 'on_at', 'in_at', 'total_seconds', 'air_seconds', 'pic_seconds', 'sic_seconds', 'night_seconds', 'cross_country_seconds', 'actual_instrument_seconds', 'simulated_instrument_seconds', 'dual_received_seconds', 'dual_given_seconds', 'pilot_flying', 'day_takeoffs', 'night_takeoffs', 'day_landings', 'night_landings', 'holds', 'approaches', 'remarks', 'source_evidence'])]
#[Hidden(['amendment_reason', 'remarks', 'source_evidence'])]
class LogbookEntryRevision extends Model
{
    /** @use HasFactory<LogbookEntryRevisionFactory> */
    use HasFactory;

    /** Duration columns in display order with their labels. */
    public const DURATIONS = [
        'total_seconds' => 'Total',
        'air_seconds' => 'Air',
        'pic_seconds' => 'PIC',
        'sic_seconds' => 'SIC',
        'night_seconds' => 'Night',
        'cross_country_seconds' => 'Cross-country',
        'actual_instrument_seconds' => 'Actual instrument',
        'simulated_instrument_seconds' => 'Simulated instrument',
        'dual_received_seconds' => 'Dual received',
        'dual_given_seconds' => 'Dual given',
    ];

    /** Whole-number counts with their labels. */
    public const COUNTS = [
        'day_takeoffs' => 'Day takeoffs',
        'night_takeoffs' => 'Night takeoffs',
        'day_landings' => 'Day landings',
        'night_landings' => 'Night landings',
        'holds' => 'Holds',
    ];

    /**
     * @return array{
     *     number: 'integer',
     *     source: 'App\Enums\LogbookEntrySource',
     *     confirmed_at: 'immutable_datetime',
     *     amendment_reason: 'encrypted',
     *     kind: 'App\Enums\LogbookEntryKind',
     *     flight_date: 'immutable_date',
     *     out_at: 'immutable_datetime',
     *     off_at: 'immutable_datetime',
     *     on_at: 'immutable_datetime',
     *     in_at: 'immutable_datetime',
     *     total_seconds: 'integer',
     *     air_seconds: 'integer',
     *     pic_seconds: 'integer',
     *     sic_seconds: 'integer',
     *     night_seconds: 'integer',
     *     cross_country_seconds: 'integer',
     *     actual_instrument_seconds: 'integer',
     *     simulated_instrument_seconds: 'integer',
     *     dual_received_seconds: 'integer',
     *     dual_given_seconds: 'integer',
     *     day_takeoffs: 'integer',
     *     night_takeoffs: 'integer',
     *     day_landings: 'integer',
     *     night_landings: 'integer',
     *     holds: 'integer',
     *     pilot_flying: 'boolean',
     *     approaches: 'array',
     *     remarks: 'encrypted',
     *     source_evidence: 'encrypted:array'
     * }
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'source' => LogbookEntrySource::class,
            'confirmed_at' => 'immutable_datetime',
            'amendment_reason' => 'encrypted',
            'kind' => LogbookEntryKind::class,
            'flight_date' => 'immutable_date',
            'out_at' => 'immutable_datetime',
            'off_at' => 'immutable_datetime',
            'on_at' => 'immutable_datetime',
            'in_at' => 'immutable_datetime',
            'total_seconds' => 'integer',
            'air_seconds' => 'integer',
            'pic_seconds' => 'integer',
            'sic_seconds' => 'integer',
            'night_seconds' => 'integer',
            'cross_country_seconds' => 'integer',
            'actual_instrument_seconds' => 'integer',
            'simulated_instrument_seconds' => 'integer',
            'dual_received_seconds' => 'integer',
            'dual_given_seconds' => 'integer',
            'day_takeoffs' => 'integer',
            'night_takeoffs' => 'integer',
            'day_landings' => 'integer',
            'night_landings' => 'integer',
            'holds' => 'integer',
            'pilot_flying' => 'boolean',
            'approaches' => 'array',
            'remarks' => 'encrypted',
            'source_evidence' => 'encrypted:array',
        ];
    }

    /** @return BelongsTo<LogbookEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    /** @return BelongsTo<LogbookEntryRevision, $this> */
    public function previousRevision(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_revision_id');
    }

    /** @return BelongsTo<Aircraft, $this> */
    public function aircraft(): BelongsTo
    {
        return $this->belongsTo(Aircraft::class);
    }

    /**
     * Block time from actual OUT to IN, when both are known.
     */
    public function blockSeconds(): ?int
    {
        return $this->out_at !== null && $this->in_at !== null ? (int) $this->out_at->diffInSeconds($this->in_at) : null;
    }

    public function displayDesignator(): ?string
    {
        return $this->flight_designator;
    }

    public function routeLabel(): ?string
    {
        return $this->origin === null && $this->destination === null ? null : ($this->origin ?? '—').'–'.($this->destination ?? '—');
    }
}
