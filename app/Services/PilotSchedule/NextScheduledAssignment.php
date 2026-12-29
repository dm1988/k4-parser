<?php

namespace App\Services\PilotSchedule;

use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The next saved assignment the pilot reports for. Proposed, cancelled, and removed assignments
 * and time free from duty are excluded. A duty period with saved flights is shown as its first
 * upcoming flight with the report time.
 */
final readonly class NextScheduledAssignment
{
    private function __construct(
        public string $title,
        public string $when,
        public string $datetime,
        public ?string $note,
        public string $href,
    ) {}

    public static function for(User $user, CarbonImmutable $now): ?self
    {
        $leg = $user->pilotFlightLegs()->with('duty')->where('disposition', ScheduleDisposition::Scheduled)
            ->where('scheduled_departure_at', '>=', $now)->orderBy('scheduled_departure_at')->orderBy('id')->first();
        $activity = $user->scheduleActivities()->where('disposition', ScheduleDisposition::Scheduled)
            ->whereNotIn('kind', array_filter(ScheduleActivityKind::cases(), static fn (ScheduleActivityKind $kind): bool => $kind->isRest()))
            ->whereDoesntHave('legs', fn ($legs) => $legs->where('disposition', ScheduleDisposition::Scheduled))
            ->where(fn ($query) => $query->where('starts_at', '>=', $now)
                ->orWhere(fn ($allDay) => $allDay->whereNull('starts_at')->where('service_date', '>=', $now->startOfDay())))
            ->orderByRaw('coalesce(starts_at, service_date)')->orderBy('id')->first();

        if ($leg !== null && ($activity === null || $leg->scheduled_departure_at <= ($activity->starts_at ?? $activity->service_date))) {
            return self::fromLeg($leg, $now);
        }

        return $activity === null ? null : self::fromActivity($activity);
    }

    private static function fromLeg(PilotFlightLeg $leg, CarbonImmutable $now): self
    {
        $report = $leg->duty?->disposition === ScheduleDisposition::Scheduled ? $leg->duty->starts_at : null;

        return new self(
            title: $leg->displayDesignator().' · '.$leg->routeLabel(),
            when: $leg->scheduled_departure_at->utc()->format('D, M j · H:i').'Z',
            datetime: $leg->scheduled_departure_at->utc()->toIso8601String(),
            note: $report !== null && $report >= $now ? 'Report '.$report->utc()->format('M j H:i').'Z' : null,
            href: $leg->scheduleUrl(),
        );
    }

    private static function fromActivity(ScheduleActivity $activity): self
    {
        return new self(
            title: (string) ($activity->details['title'] ?? implode(' ', array_filter([$activity->kind->label(), $activity->station]))),
            when: $activity->starts_at === null ? $activity->service_date->format('D, M j').' · All day (UTC)' : $activity->starts_at->utc()->format('D, M j · H:i').'Z',
            datetime: $activity->starts_at?->utc()->toIso8601String() ?? $activity->service_date->toDateString(),
            note: $activity->kind->label(),
            href: $activity->scheduleUrl(),
        );
    }
}
