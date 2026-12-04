<?php

namespace App\Models;

use App\Enums\LogbookImportStatus;
use Database\Factories\LogbookImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One reviewed logbook file. The owner, source logbook, file digest, and time basis identify
 * a replay, so uploading the same file with the same settings reopens this import.
 */
#[Fillable(['user_id', 'source_format', 'source_logbook', 'file_digest', 'time_basis', 'parser_version', 'status', 'record_count', 'file_notes', 'summary', 'applied_at'])]
class LogbookImport extends Model
{
    /** @use HasFactory<LogbookImportFactory> */
    use HasFactory;

    use HasUlids;

    public const FORMAT_LOGTEN_TAB = 'logten_tab';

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
     *     parser_version: 'integer',
     *     status: 'App\Enums\LogbookImportStatus',
     *     record_count: 'integer',
     *     file_notes: 'array',
     *     summary: 'array',
     *     applied_at: 'immutable_datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'parser_version' => 'integer',
            'status' => LogbookImportStatus::class,
            'record_count' => 'integer',
            'file_notes' => 'array',
            'summary' => 'array',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LogbookImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(LogbookImportRow::class);
    }
}
