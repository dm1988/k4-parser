<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation;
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
    /**
     * @param  array{designator: string, origin: string, destination: string, departure: CarbonImmutable, arrival: ?CarbonImmutable, duration: ?string, participation: ?string}|null  $route
     */
    private function __construct(
        public string $title,
        public string $when,
        public string $datetime,
        public ?string $note,
        public string $href,
        public ?array $route = null,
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
        $designator = $leg->displayDesignator();
        $departure = $leg->scheduled_departure_at->utc();
        $arrival = $leg->scheduled_arrival_at?->utc();
        if ($arrival !== null && $arrival <= $departure) {
            $arrival = null;
        }
        $minutes = $arrival === null ? null : (int) $departure->diffInMinutes($arrival);

        return new self(
            title: $designator.' · '.$leg->routeLabel(),
            when: $departure->format('D, M j · H:i\Z'),
            datetime: $departure->toIso8601String(),
            note: $report !== null && $report >= $now ? 'Report '.$report->utc()->format('M j H:i').'Z' : null,
            href: $leg->scheduleUrl(),
            route: [
                'designator' => $designator,
                'origin' => $leg->origin,
                'destination' => $leg->destination,
                'departure' => $departure,
                'arrival' => $arrival,
                'duration' => $minutes === null ? null : sprintf('%02dh%02dm', intdiv($minutes, 60), $minutes % 60),
                'participation' => $leg->participation === FlightParticipation::Operating || $designator === $leg->participation->label()
                    ? null : $leg->participation->label(),
            ],
        );
    }

    private static function fromActivity(ScheduleActivity $activity): self
    {
        $description = implode(' ', array_filter([$activity->kind->label(), $activity->station]));
        $title = (string) ($activity->details['title'] ?? $description);
        $start = $activity->all_day ? null : $activity->starts_at?->utc();

        return new self(
            title: $title,
            when: $start === null
                ? $activity->service_date->format('D, M j').' · All day (UTC)'
                : $start->format('D, M j').' · '.PilotScheduleTimeline::time($activity),
            datetime: $start?->toIso8601String() ?? $activity->service_date->toDateString(),
            note: $title === $description ? null : $description,
            href: $activity->scheduleUrl(),
        );
    }
}
