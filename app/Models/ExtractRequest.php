<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'request_uuid',
    'source_type',
    'parser_type',
    'status',
    'error_code',
    'extraction_duration_ms',
    'file_hash',
    'file_size_bytes',
    'uploaded_file_count',
    'failed_file_count',
    'page_count',
    'detected_event_count',
    'detected_flight_count',
    'detected_hotel_count',
    'app_version',
    'extractor_version',
])]
class ExtractRequest extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'uploaded_file_count' => 'integer',
            'failed_file_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
