<?php

namespace App\Models;

use App\Enums\ImportCompleteness;
use App\Enums\ScheduleSourceKind;
use Database\Factories\ScheduleImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One owner-scoped source accepted into the pilot schedule. The owner, source kind, and
 * deterministic source key identify a replay, so an identical retry returns this import.
 */
#[Fillable(['user_id', 'source_kind', 'source_key', 'bid_package_id', 'bid_award_report_id', 'extract_request_id', 'source_revision', 'label', 'parser_version', 'completeness', 'coverage_starts_on', 'coverage_ends_on', 'failed_source_count', 'summary', 'changes', 'received_at'])]
#[Hidden(['changes'])]
class ScheduleImport extends Model
{
    /** @use HasFactory<ScheduleImportFactory> */
    use HasFactory;

    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return array{
     *     source_kind: 'App\Enums\ScheduleSourceKind',
     *     completeness: 'App\Enums\ImportCompleteness',
     *     coverage_starts_on: 'immutable_date',
     *     coverage_ends_on: 'immutable_date',
     *     failed_source_count: 'integer',
     *     summary: 'array',
     *     changes: 'encrypted:array',
     *     received_at: 'immutable_datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'source_kind' => ScheduleSourceKind::class,
            'completeness' => ImportCompleteness::class,
            'coverage_starts_on' => 'immutable_date',
            'coverage_ends_on' => 'immutable_date',
            'failed_source_count' => 'integer',
            'summary' => 'array',
            'changes' => 'encrypted:array',
            'received_at' => 'immutable_datetime',
        ];
    }

    /**
     * The outcome counts in plain words, such as "3 updated, 1 cancelled".
     */
    public function outcome(): string
    {
        return collect($this->summary)->filter()->map(fn (int $count, string $outcome): string => $count.' '.$outcome)->implode(', ') ?: 'no changes';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<BidPackage, $this> */
    public function bidPackage(): BelongsTo
    {
        return $this->belongsTo(BidPackage::class);
    }

    /** @return BelongsTo<BidAwardReport, $this> */
    public function bidAwardReport(): BelongsTo
    {
        return $this->belongsTo(BidAwardReport::class);
    }

    /**
     * The extraction run that read a roster import's documents.
     *
     * @return BelongsTo<ExtractRequest, $this>
     */
    public function extractRequest(): BelongsTo
    {
        return $this->belongsTo(ExtractRequest::class);
    }

    /** @return HasMany<ScheduleObservation, $this> */
    public function observations(): HasMany
    {
        return $this->hasMany(ScheduleObservation::class);
    }
}
