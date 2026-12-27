<?php

namespace App\Models;

use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use Database\Factories\ScheduleExtractionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One schedule uploaded by the iPhone app, from acceptance until its retention window ends.
 *
 * @property ScheduleExtractionStatus $status
 * @property ScheduleExtractionError|null $error_code
 * @property list<string> $event_types
 * @property list<string>|null $input_paths
 * @property Carbon $expires_at
 */
#[Fillable(['uuid', 'user_id', 'idempotency_key', 'payload_fingerprint', 'status', 'event_types', 'input_paths', 'events_path', 'event_count', 'error_code', 'error_file_position', 'attempt_token', 'started_at', 'finished_at', 'expires_at'])]
#[Hidden(['idempotency_key', 'payload_fingerprint', 'input_paths', 'events_path', 'attempt_token'])]
class ScheduleExtraction extends Model
{
    /** @use HasFactory<ScheduleExtractionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ScheduleExtractionStatus::class,
            'error_code' => ScheduleExtractionError::class,
            'event_types' => 'array',
            'input_paths' => 'array',
            'event_count' => 'integer',
            'error_file_position' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function unexpired(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }
}
