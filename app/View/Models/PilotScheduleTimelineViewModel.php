<?php

namespace App\View\Models;

use App\DTOs\ScheduleObservationData;
use App\Enums\FlightParticipation;
use App\Enums\ScheduleDisposition;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A month of the pilot's saved schedule grouped by UTC date, ordered by planned start with
 * the stable public ID as tie-breaker. Each entry shows its status, its source, and how
 * the current plan differs from the original bid or award baseline.
 *
 * @phpstan-type Entry array{id: string, anchor: string, kind: string, time: string, title: string, subtitle: ?string, status: string, statusClasses: string, source: string, badges: list<string>, baseline: ?string, cancelled: bool, downloadHref: string, links: list<array{label: string, href: string}>}
 */
final readonly class PilotScheduleTimelineViewModel
{
    /**
     * @param  list<array{date: string, label: string, entries: list<Entry>}>  $days
     */
    public function __construct(
        public string $monthLabel,
        public string $previousMonth,
        public string $nextMonth,
        public array $days,
        public int $entryCount,
    ) {}

    /**
     * @param  Collection<int, PilotFlightLeg>  $legs
     * @param  Collection<int, ScheduleActivity>  $activities
     */
    public static function build(CarbonImmutable $month, Collection $legs, Collection $activities, bool $canLog = false, bool $canOpenReleases = false): self
    {
        $entries = [
            ...$legs->map(fn (PilotFlightLeg $leg): array => ['sort' => [$leg->scheduled_departure_at->getTimestamp(), $leg->public_id], 'date' => $leg->service_date->toDateString(), 'entry' => self::legEntry($leg, $canLog, $canOpenReleases)])->all(),
            ...$activities->map(fn (ScheduleActivity $activity): array => ['sort' => [($activity->starts_at ?? $activity->service_date->startOfDay())->getTimestamp(), $activity->public_id], 'date' => $activity->service_date->toDateString(), 'entry' => self::activityEntry($activity)])->all(),
        ];
        usort($entries, static fn (array $left, array $right): int => $left['sort'] <=> $right['sort']);
        $days = [];

        foreach ($entries as $entry) {
            $days[$entry['date']] ??= ['date' => $entry['date'], 'label' => CarbonImmutable::parse($entry['date'], 'UTC')->format('D, M j'), 'entries' => []];
            $days[$entry['date']]['entries'][] = $entry['entry'];
        }

        ksort($days);

        return new self(
            monthLabel: $month->format('F Y'),
            previousMonth: $month->subMonthNoOverflow()->format('Y-m'),
            nextMonth: $month->addMonthNoOverflow()->format('Y-m'),
            days: array_values($days),
            entryCount: count($entries),
        );
    }

    /**
     * @return Entry
     */
    private static function legEntry(PilotFlightLeg $leg, bool $canLog, bool $canOpenReleases): array
    {
        $entry = $canLog && $leg->relationLoaded('logbookEntry') ? $leg->logbookEntry : null;
        $release = $canOpenReleases && $leg->relationLoaded('selectedRelease') ? $leg->selectedRelease : null;
        $flown = $entry?->isConfirmed() === true && $leg->participation === FlightParticipation::Operating;

        $baseline = $leg->baselineObservation === null ? null : ScheduleObservationData::fromArray($leg->baselineObservation->occurrence_key, $leg->baselineObservation->payload);
        $baselineNote = null;

        if ($baseline?->startsAt !== null && $leg->baseline_observation_id !== $leg->current_observation_id && ! $baseline->startsAt->equalTo($leg->scheduled_departure_at)) {
            $baselineNote = 'Originally '.$baseline->startsAt->utc()->format('M j H:i').'Z'.($baseline->origin !== $leg->origin || $baseline->destination !== $leg->destination ? ' · '.$baseline->origin.'–'.$baseline->destination : '');
        }

        return [
            'id' => $leg->public_id,
            'anchor' => 'leg-'.$leg->public_id,
            'kind' => 'flight',
            'time' => $leg->scheduled_departure_at->utc()->format('H:i').'Z'.($leg->scheduled_arrival_at === null ? '' : ' – '.$leg->scheduled_arrival_at->utc()->format(
                $leg->scheduled_arrival_at->utc()->isSameDay($leg->scheduled_departure_at->utc()) ? 'H:i' : 'M j H:i').'Z'),
            'title' => $leg->displayDesignator().' · '.$leg->routeLabel(),
            'subtitle' => $leg->trip?->pairing_code === null ? null : 'Trip '.$leg->trip->pairing_code,
            'status' => $leg->disposition->label(),
            'statusClasses' => $leg->disposition->badgeClasses(),
            'source' => $leg->authority->label(),
            'badges' => array_values(array_filter([
                $leg->participation === FlightParticipation::Operating ? null : $leg->participation->label(),
                $leg->tail_number === null ? null : 'Tail '.$leg->tail_number,
                $flown ? 'Flown' : null,
            ])),
            'baseline' => $baselineNote,
            'cancelled' => $leg->disposition === ScheduleDisposition::Cancelled,
            'downloadHref' => route('schedule.calendar.event', ['eventId' => $leg->public_id]),
            'links' => array_values(array_filter([
                $leg->relationLoaded('duty') && $leg->duty !== null ? ['label' => 'Duty '.self::dutyTimes($leg->duty), 'href' => $leg->duty->scheduleUrl()] : null,
                $release === null ? null : ['label' => 'Release'.($release->recall_number === null ? '' : ' · recall '.$release->recall_number), 'href' => route('flight-release.saved.index', ['release' => $release->public_id])],
                ! $canLog ? null : ($entry === null
                    ? ['label' => 'Log flight', 'href' => route('logbook.entries.create', ['leg' => $leg->public_id])]
                    : ['label' => 'Logbook · '.$entry->statusLabel(), 'href' => route('logbook.entries.show', $entry->public_id)]),
            ])),
        ];
    }

    /**
     * @return Entry
     */
    private static function activityEntry(ScheduleActivity $activity): array
    {
        $time = $activity->all_day || $activity->starts_at === null ? 'All day'
            : $activity->starts_at->utc()->format('H:i').'Z'.($activity->ends_at === null ? '' : ' – '.$activity->ends_at->utc()->format(
                $activity->ends_at->utc()->isSameDay($activity->starts_at->utc()) ? 'H:i' : 'M j H:i').'Z');

        return [
            'id' => $activity->public_id,
            'anchor' => 'activity-'.$activity->public_id,
            'kind' => 'activity',
            'time' => $time,
            'title' => (string) ($activity->details['title'] ?? $activity->kind->label()),
            'subtitle' => implode(' · ', array_filter([$activity->kind->label(), $activity->station, $activity->trip?->pairing_code === null ? null : 'Trip '.$activity->trip->pairing_code])),
            'status' => $activity->disposition->label(),
            'statusClasses' => $activity->disposition->badgeClasses(),
            'source' => $activity->authority->label(),
            'badges' => [],
            'baseline' => null,
            'cancelled' => $activity->disposition === ScheduleDisposition::Cancelled,
            'downloadHref' => route('schedule.calendar.event', ['eventId' => $activity->public_id]),
            'links' => ! $activity->relationLoaded('legs') ? [] : $activity->legs
                ->map(fn (PilotFlightLeg $leg): array => ['label' => $leg->displayDesignator().' · '.$leg->routeLabel(), 'href' => $leg->scheduleUrl()])
                ->values()->all(),
        ];
    }

    /**
     * Report and release of a duty in UTC, for the link from each of its legs.
     */
    private static function dutyTimes(ScheduleActivity $duty): string
    {
        if ($duty->starts_at === null || $duty->ends_at === null) {
            return $duty->kind->label();
        }

        $sameDay = $duty->ends_at->utc()->isSameDay($duty->starts_at->utc());

        return $duty->starts_at->utc()->format('H:i').'–'.$duty->ends_at->utc()->format($sameDay ? 'H:i' : 'M j H:i').'Z';
    }
}
