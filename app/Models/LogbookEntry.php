<?php

namespace App\Models;

use App\Enums\LogbookEntryKind;
use Database\Factories\LogbookEntryFactory;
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
 * One pilot's logbook entry, optionally linked to one owned leg. Confirmed facts live in
 * immutable revisions; the draft holds unconfirmed edits, so totals and exports keep using
 * the current confirmed revision while an amendment is in progress. `version` rejects
 * writes from a stale form. An entry marked as a duplicate of another keeps its revisions
 * but is left out of totals until the pilot restores it.
 */
#[Fillable(['user_id', 'pilot_flight_leg_id', 'kind', 'flight_date', 'draft', 'version', 'current_revision_id', 'duplicate_of_entry_id'])]
#[Hidden(['draft'])]
class LogbookEntry extends Model
{
    /** @use HasFactory<LogbookEntryFactory> */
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
     *     kind: 'App\Enums\LogbookEntryKind',
     *     flight_date: 'immutable_date',
     *     draft: 'encrypted:array',
     *     version: 'integer'
     * }
     */
    protected function casts(): array
    {
        return [
            'kind' => LogbookEntryKind::class,
            'flight_date' => 'immutable_date',
            'draft' => 'encrypted:array',
            'version' => 'integer',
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

    /** @return BelongsTo<LogbookEntryRevision, $this> */
    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(LogbookEntryRevision::class, 'current_revision_id');
    }

    /** @return BelongsTo<LogbookEntry, $this> */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_entry_id');
    }

    /** @return HasMany<LogbookEntryRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(LogbookEntryRevision::class);
    }

    #[Scope]
    protected function confirmed(Builder $query): void
    {
        $query->whereNotNull('current_revision_id');
    }

    /** Entries that count: not marked as a duplicate of another entry. */
    #[Scope]
    protected function counted(Builder $query): void
    {
        $query->whereNull('duplicate_of_entry_id');
    }

    public function isConfirmed(): bool
    {
        return $this->current_revision_id !== null;
    }

    public function hasDraft(): bool
    {
        return $this->draft !== null;
    }

    public function isMarkedDuplicate(): bool
    {
        return $this->duplicate_of_entry_id !== null;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isMarkedDuplicate() => 'Duplicate · not counted',
            ! $this->isConfirmed() => 'Draft',
            $this->hasDraft() => 'Amendment in progress',
            default => 'Confirmed',
        };
    }
}
