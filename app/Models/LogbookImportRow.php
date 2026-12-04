<?php

namespace App\Models;

use App\Enums\LogbookImportOutcome;
use Database\Factories\LogbookImportRowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One logical record of an import with its normalized evidence, preview outcome, and the
 * entry and revision it produced once applied.
 */
#[Fillable(['logbook_import_id', 'record_number', 'external_key', 'fingerprint', 'outcome', 'reasons', 'normalized', 'logbook_entry_id', 'applied_revision_id', 'applied_outcome', 'applied_at'])]
#[Hidden(['normalized'])]
class LogbookImportRow extends Model
{
    /** @use HasFactory<LogbookImportRowFactory> */
    use HasFactory;

    /**
     * @return array{
     *     record_number: 'integer',
     *     outcome: 'App\Enums\LogbookImportOutcome',
     *     reasons: 'array',
     *     normalized: 'encrypted:array',
     *     applied_at: 'immutable_datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'record_number' => 'integer',
            'outcome' => LogbookImportOutcome::class,
            'reasons' => 'array',
            'normalized' => 'encrypted:array',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<LogbookImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(LogbookImport::class, 'logbook_import_id');
    }

    /** @return BelongsTo<LogbookEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }
}
