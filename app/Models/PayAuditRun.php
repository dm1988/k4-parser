<?php

namespace App\Models;

use App\Enums\CompensationContext;
use App\Enums\PayAuditSelectionMode;
use Database\Factories\PayAuditRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable saved pay audit. The encrypted payload freezes the selection, the official period
 * revisions, the logbook revisions and assertions used, and the results, so reopening a run
 * never recomputes it from today's data. The fingerprint makes a retried save return the same run.
 */
#[Fillable(['user_id', 'context', 'selection_mode', 'period_label', 'starts_on', 'ends_on', 'actuals_cutoff', 'fingerprint', 'schema_version', 'payload', 'generated_at'])]
#[Hidden(['payload', 'fingerprint'])]
class PayAuditRun extends Model
{
    /** @use HasFactory<PayAuditRunFactory> */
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
     * @return array{context: 'App\Enums\CompensationContext', selection_mode: 'App\Enums\PayAuditSelectionMode', starts_on: 'immutable_date', ends_on: 'immutable_date', actuals_cutoff: 'immutable_date', schema_version: 'integer', payload: 'encrypted:array', generated_at: 'immutable_datetime'}
     */
    protected function casts(): array
    {
        return [
            'context' => CompensationContext::class,
            'selection_mode' => PayAuditSelectionMode::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'actuals_cutoff' => 'immutable_date',
            'schema_version' => 'integer',
            'payload' => 'encrypted:array',
            'generated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
