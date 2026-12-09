<?php

namespace App\Models;

use App\Enums\LogbookDuplicateDecision;
use Database\Factories\LogbookDuplicateReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One append-only decision about a possible duplicate pair. For `duplicate` and `restored`,
 * `logbook_entry_id` is the entry marked or restored and `other_entry_id` the entry kept;
 * for `separate`, the pair is stored with the lower entry ID first.
 */
#[Fillable(['user_id', 'logbook_entry_id', 'other_entry_id', 'decision', 'logbook_entry_revision_id', 'other_revision_id', 'moved_leg_id'])]
class LogbookDuplicateReview extends Model
{
    /** @use HasFactory<LogbookDuplicateReviewFactory> */
    use HasFactory;

    /**
     * @return array{decision: 'App\Enums\LogbookDuplicateDecision'}
     */
    protected function casts(): array
    {
        return [
            'decision' => LogbookDuplicateDecision::class,
        ];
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

    /** @return BelongsTo<LogbookEntry, $this> */
    public function otherEntry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'other_entry_id');
    }
}
