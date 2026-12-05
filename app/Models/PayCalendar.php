<?php

namespace App\Models;

use App\Enums\CompensationContext;
use Database\Factories\PayCalendarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An admin-managed annual payroll calendar for one compensation context. It holds the source
 * PDF revisions and the official compensation-period definitions; pilots only read the
 * published versions.
 */
#[Fillable(['context', 'year', 'notes'])]
class PayCalendar extends Model
{
    /** @use HasFactory<PayCalendarFactory> */
    use HasFactory;

    /**
     * @return array{context: 'App\Enums\CompensationContext', year: 'integer'}
     */
    protected function casts(): array
    {
        return [
            'context' => CompensationContext::class,
            'year' => 'integer',
        ];
    }

    /** @return HasMany<CompensationPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(CompensationPeriod::class);
    }

    /** @return HasMany<PayCalendarDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PayCalendarDocument::class);
    }

    /**
     * The most recently published source PDF. Replaced versions stay on record for saved runs.
     *
     * @return HasOne<PayCalendarDocument, $this>
     */
    public function publishedDocument(): HasOne
    {
        return $this->hasOne(PayCalendarDocument::class)->ofMany(['published_at' => 'max', 'id' => 'max'], fn ($query) => $query->whereNotNull('published_at'));
    }

    public function title(): string
    {
        return $this->context->label().' · '.$this->year;
    }
}
