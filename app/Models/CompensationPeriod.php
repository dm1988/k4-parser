<?php

namespace App\Models;

use Database\Factories\CompensationPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An official compensation month. Its columns are the admin's working draft; pilots resolve only
 * the latest published revision, and earlier revisions stay on record for saved runs.
 */
#[Fillable(['pay_calendar_id', 'label', 'starts_on', 'ends_on', 'date_basis'])]
class CompensationPeriod extends Model
{
    /** @use HasFactory<CompensationPeriodFactory> */
    use HasFactory;

    /**
     * @return array{starts_on: 'immutable_date', ends_on: 'immutable_date'}
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<PayCalendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(PayCalendar::class, 'pay_calendar_id');
    }

    /** @return HasMany<CompensationPeriodRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(CompensationPeriodRevision::class);
    }

    /** @return HasOne<CompensationPeriodRevision, $this> */
    public function publishedRevision(): HasOne
    {
        return $this->hasOne(CompensationPeriodRevision::class)->latestOfMany('revision');
    }

    /**
     * Whether the draft bounds differ from the published revision, or nothing is published yet.
     */
    public function hasUnpublishedChanges(): bool
    {
        $published = $this->publishedRevision;

        return $published === null
            || $published->label !== $this->label
            || ! $published->starts_on->equalTo($this->starts_on)
            || ! $published->ends_on->equalTo($this->ends_on)
            || $published->date_basis !== $this->date_basis;
    }
}
