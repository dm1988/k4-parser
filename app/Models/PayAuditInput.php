<?php

namespace App\Models;

use App\Enums\CompensationContext;
use App\Enums\PayAuditInputType;
use Database\Factories\PayAuditInputFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pilot's private audit assertion about one confirmed logbook entry, one of their schedule legs
 * or one UTC Day. Assertions are never edited: a new one supersedes the active one and both stay on record.
 * `active_key` is set only on the active assertion, so the database keeps one per subject,
 * context, and type. A leg assertion records the leg revision it was made against.
 */
#[Fillable(['user_id', 'context', 'logbook_entry_id', 'logbook_entry_revision_id', 'pilot_flight_leg_id', 'pilot_flight_leg_revision', 'subject_date', 'duty_started_at', 'duty_ended_at', 'type', 'value', 'source', 'reason', 'active_key', 'supersedes_id', 'superseded_at'])]
#[Hidden(['source', 'reason', 'active_key'])]
class PayAuditInput extends Model
{
    /** @use HasFactory<PayAuditInputFactory> */
    use HasFactory;

    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return array{context: 'App\Enums\CompensationContext', subject_date: 'immutable_date', duty_started_at: 'immutable_datetime', duty_ended_at: 'immutable_datetime', type: 'App\Enums\PayAuditInputType', source: 'encrypted', reason: 'encrypted', superseded_at: 'immutable_datetime'}
     */
    protected function casts(): array
    {
        return [
            'context' => CompensationContext::class,
            'subject_date' => 'immutable_date',
            'duty_started_at' => 'immutable_datetime',
            'duty_ended_at' => 'immutable_datetime',
            'type' => PayAuditInputType::class,
            'source' => 'encrypted',
            'reason' => 'encrypted',
            'superseded_at' => 'immutable_datetime',
        ];
    }

    public static function activeKey(User $user, CompensationContext $context, LogbookEntry $entry, PayAuditInputType $type): string
    {
        return implode(':', [$user->id, $context->value, $entry->id, $type->value]);
    }

    public static function activeLegKey(User $user, CompensationContext $context, PilotFlightLeg $leg, PayAuditInputType $type): string
    {
        return implode(':', [$user->id, $context->value, 'leg', $leg->id, $type->value]);
    }

    public static function activeDateKey(User $user, CompensationContext $context, string $date, PayAuditInputType $type): string
    {
        return implode(':', [$user->id, $context->value, 'date', $date, $type->value]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LogbookEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    /** @return BelongsTo<PilotFlightLeg, $this> */
    public function leg(): BelongsTo
    {
        return $this->belongsTo(PilotFlightLeg::class, 'pilot_flight_leg_id');
    }

    /** @return BelongsTo<LogbookEntryRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(LogbookEntryRevision::class, 'logbook_entry_revision_id');
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNotNull('active_key');
    }
}
