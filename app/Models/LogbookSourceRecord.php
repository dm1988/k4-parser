<?php

namespace App\Models;

use Database\Factories\LogbookSourceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Associates an external logbook record key with the entry it produced, across imports.
 * The fingerprint distinguishes an unchanged replay from a changed export.
 */
#[Fillable(['user_id', 'source_format', 'source_logbook', 'external_key', 'logbook_entry_id', 'fingerprint', 'logbook_entry_revision_id'])]
class LogbookSourceRecord extends Model
{
    /** @use HasFactory<LogbookSourceRecordFactory> */
    use HasFactory;

    /** @return BelongsTo<LogbookEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }
}
