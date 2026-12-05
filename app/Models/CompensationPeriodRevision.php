<?php

namespace App\Models;

use App\Enums\CompensationContext;
use Database\Factories\CompensationPeriodRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable published version of a compensation month: the exact inclusive bounds and date
 * basis pilots select, with the admin who published it and the reason for any correction.
 */
#[Fillable(['compensation_period_id', 'revision', 'context', 'label', 'starts_on', 'ends_on', 'date_basis', 'reason', 'published_by', 'published_at'])]
class CompensationPeriodRevision extends Model
{
    /** @use HasFactory<CompensationPeriodRevisionFactory> */
    use HasFactory;

    /**
     * @return array{revision: 'integer', context: 'App\Enums\CompensationContext', starts_on: 'immutable_date', ends_on: 'immutable_date', published_at: 'immutable_datetime'}
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'context' => CompensationContext::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CompensationPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(CompensationPeriod::class, 'compensation_period_id');
    }

    /**
     * Only the newest revision of each period, which is what pilots select.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereIn('id', self::query()->selectRaw('max(id)')->groupBy('compensation_period_id'));
    }

    public function contains(string $date): bool
    {
        return $date >= $this->starts_on->toDateString() && $date <= $this->ends_on->toDateString();
    }
}
