<?php

namespace App\Actions\PayAudit;

use App\Models\CompensationPeriod;
use App\Models\CompensationPeriodRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Publishes an admin's draft month bounds as a new immutable revision. A correction to a
 * published month needs a reason, and a month may not overlap another published month in the
 * same context. Gaps are allowed, because an intentional exception can leave one.
 */
class PublishCompensationPeriod
{
    /** The longest compensation month accepted. */
    public const MAX_DAYS = 45;

    /**
     * @throws ValidationException
     */
    public function handle(User $admin, CompensationPeriod $period, ?string $reason): CompensationPeriodRevision
    {
        Gate::forUser($admin)->authorize('update', $period);
        $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;

        return DB::transaction(function () use ($admin, $period, $reason): CompensationPeriodRevision {
            $period = CompensationPeriod::query()->with('calendar')->lockForUpdate()->findOrFail($period->id);
            $latest = $period->revisions()->orderByDesc('revision')->first();
            $starts = $period->starts_on;
            $ends = $period->ends_on;

            if ($latest !== null && ! $period->hasUnpublishedChanges()) {
                throw ValidationException::withMessages(['reason' => 'These bounds are already published.']);
            }

            if ($latest !== null && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Give a reason for correcting a published month.']);
            }

            if (! str_starts_with($period->label, $period->calendar->year.'-')) {
                throw ValidationException::withMessages(['label' => 'The month must belong to the '.$period->calendar->year.' calendar.']);
            }

            if ($ends->lessThan($starts) || $starts->diffInDays($ends) + 1 > self::MAX_DAYS) {
                throw ValidationException::withMessages(['ends_on' => 'A month must end on or after its first day and last at most '.self::MAX_DAYS.' days.']);
            }

            $overlap = CompensationPeriodRevision::query()->current()
                ->where('context', $period->calendar->context)
                ->where('compensation_period_id', '!=', $period->id)
                ->where('starts_on', '<=', $ends->toDateString())
                ->where('ends_on', '>=', $starts->toDateString())
                ->first();

            if ($overlap !== null) {
                throw ValidationException::withMessages(['starts_on' => 'These dates overlap the published '.$overlap->label.' month ('.$overlap->starts_on->toDateString().' to '.$overlap->ends_on->toDateString().').']);
            }

            return $period->revisions()->create([
                'revision' => ($latest->revision ?? 0) + 1,
                'context' => $period->calendar->context,
                'label' => $period->label,
                'starts_on' => $starts,
                'ends_on' => $ends,
                'date_basis' => $period->date_basis,
                'reason' => $reason,
                'published_by' => $admin->id,
                'published_at' => now(),
            ]);
        }, 3);
    }
}
