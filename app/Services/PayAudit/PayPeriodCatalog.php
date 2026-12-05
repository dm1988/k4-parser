<?php

namespace App\Services\PayAudit;

use App\Enums\CompensationContext;
use App\Models\CompensationPeriodRevision;
use App\Models\PayCalendarDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read access to the admin-published payroll months and calendar PDFs. Only the newest
 * published revision of each month is selectable; drafts are never visible here, and nothing
 * falls back to calendar-month bounds.
 */
class PayPeriodCatalog
{
    /**
     * Published months for the context, newest first.
     *
     * @return Collection<int, CompensationPeriodRevision>
     */
    public function months(CompensationContext $context): Collection
    {
        return CompensationPeriodRevision::query()->current()
            ->where('context', $context)
            ->orderByDesc('starts_on')
            ->get();
    }

    public function month(CompensationContext $context, string $label): ?CompensationPeriodRevision
    {
        return CompensationPeriodRevision::query()->current()
            ->where('context', $context)
            ->where('label', $label)
            ->first();
    }

    /**
     * Published months that share at least one day with the inclusive range, oldest first.
     *
     * @return Collection<int, CompensationPeriodRevision>
     */
    public function overlapping(CompensationContext $context, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return CompensationPeriodRevision::query()->current()
            ->where('context', $context)
            ->where('starts_on', '<=', $to->toDateString())
            ->where('ends_on', '>=', $from->toDateString())
            ->orderBy('starts_on')
            ->get();
    }

    /**
     * The published calendar PDF for each calendar year the range touches.
     *
     * @return Collection<int, PayCalendarDocument>
     */
    public function documents(CompensationContext $context, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return PayCalendarDocument::query()
            ->whereNotNull('published_at')
            ->whereHas('calendar', fn ($calendar) => $calendar->where('context', $context)->whereBetween('year', [$from->year, $to->year]))
            ->with('calendar')
            ->orderByDesc('published_at')->orderByDesc('id')
            ->get()
            ->unique('pay_calendar_id')
            ->sortBy(fn (PayCalendarDocument $document): int => $document->calendar->year)
            ->values();
    }
}
