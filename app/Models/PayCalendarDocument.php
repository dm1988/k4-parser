<?php

namespace App\Models;

use Database\Factories\PayCalendarDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One uploaded payroll calendar PDF. Uploads start unpublished; publishing a replacement keeps
 * the earlier file and its digest so saved runs can name the version they used.
 */
#[Fillable(['pay_calendar_id', 'disk', 'path', 'original_name', 'sha256', 'size_bytes', 'uploaded_by', 'published_at', 'published_by', 'publication_reason'])]
#[Hidden(['disk', 'path'])]
class PayCalendarDocument extends Model
{
    /** @use HasFactory<PayCalendarDocumentFactory> */
    use HasFactory;

    /**
     * @return array{size_bytes: 'integer', published_at: 'immutable_datetime'}
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PayCalendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(PayCalendar::class, 'pay_calendar_id');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function shortDigest(): string
    {
        return substr($this->sha256, 0, 12);
    }
}
