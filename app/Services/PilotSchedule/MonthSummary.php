<?php

namespace App\Services\PilotSchedule;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleImport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Planned totals for one month of the pilot's schedule, in whole minutes. For planning only;
 * `ScheduleCompliance` owns the duty and rest rules.
 *
 * Only scheduled entries count. A timed entry counts in full in the month it starts, like the
 * roster. An entry without usable times is counted but adds no time.
 *
 * @phpstan-type Total array{count: int, minutes: int, untimed: int}
 * @phpstan-type Layover array{minutes: int, station: ?string}
 */
final readonly class MonthSummary
{
    /**
     * @param  Total  $flight
     * @param  Total  $deadhead
     * @param  Total  $reserve
     * @param  ?int  $completedMinutes  Flight time already flown; null outside the current month.
     * @param  int  $unassignedDays  Dates inside complete roster coverage that no entry overlaps.
     * @param  int  $uncoveredDays  Dates no complete roster covers, so nothing is known about them.
     * @param  Total  $layovers
     * @param  ?Layover  $shortestLayover
     * @param  ?Layover  $longestLayover
     */
    private function __construct(
        public bool $isEmpty,
        public array $flight,
        public ?int $completedMinutes,
        public array $deadhead,
        public array $reserve,
        public int $unassignedDays,
        public int $uncoveredDays,
        public int $daysInMonth,
        public array $layovers,
        public ?array $shortestLayover,
        public ?array $longestLayover,
    ) {}

    /**
     * @param  Collection<int, PilotFlightLeg>  $legs  The month's flights and any still running when it starts.
     * @param  Collection<int, ScheduleActivity>  $activities  The month's activities and any still running when it starts.
     * @param  Collection<int, ScheduleImport>  $completeRosters  Complete roster imports that cover part of the month.
     */
    public static function build(CarbonImmutable $month, Collection $legs, Collection $activities, Collection $completeRosters, CarbonImmutable $now): self
    {
        $scheduled = $legs->toBase()->concat($activities)
            ->filter(static fn (PilotFlightLeg|ScheduleActivity $entry): bool => $entry->disposition === ScheduleDisposition::Scheduled);
        $starting = $scheduled->filter(static fn (PilotFlightLeg|ScheduleActivity $entry): bool => $entry->service_date->isSameMonth($month));
        $flown = static fn (FlightParticipation $participation): Collection => $starting
            ->filter(static fn (PilotFlightLeg|ScheduleActivity $entry): bool => $entry instanceof PilotFlightLeg && $entry->participation === $participation);
        $ofKind = static fn (ScheduleActivityKind $kind): Collection => $starting
            ->filter(static fn (PilotFlightLeg|ScheduleActivity $entry): bool => $entry instanceof ScheduleActivity && $entry->kind === $kind);

        $flights = $flown(FlightParticipation::Operating);
        $layovers = $ofKind(ScheduleActivityKind::Layover);
        $timedLayovers = $layovers->filter(static fn (ScheduleActivity $layover): bool => self::minutes($layover) !== null)
            ->map(static fn (ScheduleActivity $layover): array => ['minutes' => (int) self::minutes($layover), 'station' => $layover->station])
            ->sortBy('minutes');
        [$unassignedDays, $uncoveredDays] = self::openDays($month, $scheduled, $completeRosters);

        return new self(
            isEmpty: $scheduled->isEmpty(),
            flight: self::total($flights),
            completedMinutes: $now->utc()->isSameMonth($month)
                ? self::total($flights->filter(static fn (PilotFlightLeg $leg): bool => $leg->scheduled_arrival_at <= $now))['minutes']
                : null,
            deadhead: self::total($flown(FlightParticipation::Deadhead)),
            reserve: self::total($ofKind(ScheduleActivityKind::Reserve)),
            unassignedDays: $unassignedDays,
            uncoveredDays: $uncoveredDays,
            daysInMonth: $month->daysInMonth,
            layovers: self::total($layovers),
            shortestLayover: $timedLayovers->first(),
            longestLayover: $timedLayovers->last(),
        );
    }

    /**
     * @template TEntry of PilotFlightLeg|ScheduleActivity
     *
     * @param  Collection<int, TEntry>  $entries
     * @return Total
     */
    private static function total(Collection $entries): array
    {
        $minutes = $entries->map(self::minutes(...));

        return ['count' => $entries->count(), 'minutes' => (int) $minutes->sum(), 'untimed' => $minutes->filter(static fn (?int $value): bool => $value === null)->count()];
    }

    private static function minutes(PilotFlightLeg|ScheduleActivity $entry): ?int
    {
        $interval = self::interval($entry);

        return $interval === null ? null : intdiv($interval[1]->getTimestamp() - $interval[0]->getTimestamp(), 60);
    }

    /**
     * The planned start and end, or null when the entry is all day or has no later end.
     *
     * @return ?array{CarbonImmutable, CarbonImmutable}
     */
    private static function interval(PilotFlightLeg|ScheduleActivity $entry): ?array
    {
        [$start, $end] = $entry instanceof PilotFlightLeg
            ? [$entry->scheduled_departure_at, $entry->scheduled_arrival_at]
            : [$entry->all_day ? null : $entry->starts_at, $entry->ends_at];

        return $start === null || $end === null || $end <= $start ? null : [$start->utc(), $end->utc()];
    }

    /**
     * Unassigned dates and dates without coverage. An entry without usable times takes up only
     * its own date.
     *
     * @param  Collection<int, PilotFlightLeg|ScheduleActivity>  $entries
     * @param  Collection<int, ScheduleImport>  $completeRosters
     * @return array{int, int}
     */
    private static function openDays(CarbonImmutable $month, Collection $entries, Collection $completeRosters): array
    {
        $intervals = $entries->map(static function (PilotFlightLeg|ScheduleActivity $entry): array {
            $date = CarbonImmutable::parse($entry->service_date->toDateString(), 'UTC');

            return self::interval($entry) ?? [$date, $date->addDay()];
        });
        $unassigned = $uncovered = 0;

        for ($day = $month->startOfMonth(); $day->isSameMonth($month); $day = $day->addDay()) {
            $date = $day->toDateString();
            $nextDay = $day->addDay();

            if (! $completeRosters->contains(static fn (ScheduleImport $import): bool => $import->coverage_starts_on?->toDateString() <= $date && $import->coverage_ends_on?->toDateString() >= $date)) {
                $uncovered++;
            } elseif (! $intervals->contains(static fn (array $interval): bool => $interval[0] < $nextDay && $interval[1] > $day)) {
                $unassigned++;
            }
        }

        return [$unassigned, $uncovered];
    }
}
