<?php

namespace App\View\Models;

use App\DTOs\ScheduleObservationData;
use App\Enums\FlightParticipation;
use App\Enums\PayAuditSelectionMode;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Models\LogbookEntry;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use App\Services\PilotSchedule\ScheduleCorrections;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A month of the pilot's saved schedule grouped by UTC date, ordered by planned start with
 * the stable public ID as tie-breaker. Each entry shows its status, its source, how the
 * current plan differs from the original bid or award baseline, which values the pilot
 * corrected, and the history of those corrections.
 *
 * A flight's status names the assignment and, where the pilot logs it, the logbook entry:
 * "Scheduled · Not logged", "Scheduled · Draft entry", "Flown · Confirmed entry". A flight
 * becomes Flown only through a confirmed entry. Its one logbook action follows that status;
 * a proposed or cancelled flight that has ended offers a review before it can be logged.
 *
 * @phpstan-type HistoryItem array{when: string, summary: string, reason: ?string}
 * @phpstan-type Entry array{id: string, anchor: string, reference: string, revision: int, kind: string, time: string, title: string, subtitle: ?string, status: string, statusClasses: string, source: string, badges: list<string>, baseline: ?string, statusNote: ?string, cancelled: bool, removed: bool, corrected: list<string>, history: list<HistoryItem>, downloadHref: string, links: list<array{label: string, href: string}>}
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
    public static function build(CarbonImmutable $month, Collection $legs, Collection $activities, ScheduleCorrections $corrections, CarbonImmutable $asOf, bool $canLog = false, bool $canOpenReleases = false, bool $canAudit = false): self
    {
        $entries = [
            ...$legs->map(fn (PilotFlightLeg $leg): array => ['sort' => [$leg->scheduled_departure_at->getTimestamp(), $leg->public_id], 'date' => $leg->service_date->toDateString(), 'entry' => self::legEntry($leg, $corrections, $asOf, $canLog, $canOpenReleases)])->all(),
            ...$activities->map(fn (ScheduleActivity $activity): array => ['sort' => [($activity->starts_at ?? $activity->service_date->startOfDay())->getTimestamp(), $activity->public_id], 'date' => $activity->service_date->toDateString(), 'entry' => self::activityEntry($activity, $corrections, $asOf, $canAudit)])->all(),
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
    private static function legEntry(PilotFlightLeg $leg, ScheduleCorrections $corrections, CarbonImmutable $asOf, bool $canLog, bool $canOpenReleases): array
    {
        $entry = $canLog && $leg->relationLoaded('logbookEntry') ? $leg->logbookEntry : null;
        $release = $canOpenReleases && $leg->relationLoaded('selectedRelease') ? $leg->selectedRelease : null;
        $status = self::legStatus($leg, $entry, $canLog, $asOf);

        $baseline = $leg->baselineObservation === null ? null : ScheduleObservationData::fromArray($leg->baselineObservation->occurrence_key, $leg->baselineObservation->payload);
        $baselineNote = null;

        if ($baseline?->startsAt !== null && $leg->baseline_observation_id !== $leg->current_observation_id && ! $baseline->startsAt->equalTo($leg->scheduled_departure_at)) {
            $baselineNote = 'Originally '.$baseline->startsAt->utc()->format('M j H:i').'Z'.($baseline->origin !== $leg->origin || $baseline->destination !== $leg->destination ? ' · '.$baseline->origin.'–'.$baseline->destination : '');
        }

        return [
            'id' => $leg->public_id,
            'anchor' => 'leg-'.$leg->public_id,
            'reference' => 'leg:'.$leg->public_id,
            'revision' => $leg->revision,
            'kind' => 'flight',
            'time' => $leg->scheduled_departure_at->utc()->format('H:i').'Z'.($leg->scheduled_arrival_at === null ? '' : ' – '.$leg->scheduled_arrival_at->utc()->format(
                $leg->scheduled_arrival_at->utc()->isSameDay($leg->scheduled_departure_at->utc()) ? 'H:i' : 'M j H:i').'Z'),
            'title' => $leg->displayDesignator().' · '.$leg->routeLabel(),
            'subtitle' => $leg->trip?->pairing_code === null ? null : 'Trip '.$leg->trip->pairing_code,
            'status' => $status['label'],
            'statusClasses' => $status['classes'],
            'source' => $leg->authority->label(),
            'badges' => array_values(array_filter([
                $leg->participation === FlightParticipation::Operating ? null : $leg->participation->label(),
                $leg->tail_number === null ? null : 'Tail '.$leg->tail_number,
            ])),
            'baseline' => $baselineNote,
            'statusNote' => $status['note'],
            'cancelled' => $leg->disposition->isOffSchedule(),
            'removed' => $leg->disposition === ScheduleDisposition::Removed,
            'corrected' => self::correctedNotes($leg, $corrections),
            'history' => self::history($leg, $corrections),
            'downloadHref' => route('schedule.calendar.event', ['eventId' => $leg->public_id]),
            'links' => array_values(array_filter([
                $leg->relationLoaded('duty') && $leg->duty !== null ? ['label' => 'Duty '.self::dutyTimes($leg->duty), 'href' => $leg->duty->scheduleUrl()] : null,
                $release === null ? null : ['label' => 'Release'.($release->recall_number === null ? '' : ' · recall '.$release->recall_number), 'href' => route('flight-release.saved.index', ['release' => $release->public_id])],
                $canLog ? self::logbookAction($leg, $entry, $asOf) : null,
            ])),
        ];
    }

    /**
     * The flight's assignment status, joined with its logbook status where the pilot logs it.
     *
     * @return array{label: string, classes: string, note: ?string}
     */
    private static function legStatus(PilotFlightLeg $leg, ?LogbookEntry $entry, bool $canLog, CarbonImmutable $asOf): array
    {
        $assignment = self::assignmentLabel($leg->disposition);
        $classes = $leg->disposition->badgeClasses();

        if (! $canLog || (! $leg->isLoggable() && $entry === null)) {
            return ['label' => $assignment, 'classes' => $classes, 'note' => null];
        }

        $logbook = match (true) {
            $entry === null => null,
            ! $entry->isConfirmed() => 'Draft entry',
            $entry->hasDraft() => 'Amendment in progress',
            default => 'Confirmed entry',
        };

        if ($leg->disposition === ScheduleDisposition::Scheduled) {
            return $entry?->isConfirmed() === true
                ? ['label' => 'Flown · '.$logbook, 'classes' => 'bg-[#1B365D] text-white dark:bg-blue-800 dark:text-white', 'note' => null]
                : ['label' => 'Scheduled · '.($logbook ?? ($leg->hasEndedBy($asOf) ? 'Not logged' : 'Upcoming')), 'classes' => $classes, 'note' => null];
        }

        return [
            'label' => $assignment.($logbook === null ? '' : ' · '.$logbook),
            'classes' => $classes,
            'note' => $entry?->isConfirmed() === true ? 'Your logbook records this flight, but your schedule shows it as '.lcfirst($assignment).'.' : null,
        ];
    }

    private static function assignmentLabel(ScheduleDisposition $disposition): string
    {
        return $disposition === ScheduleDisposition::Proposed ? 'Proposed bid assignment' : $disposition->label();
    }

    /**
     * The one logbook action a flight offers: open its entry, log a flight that has ended, or
     * review a proposed or cancelled flight before logging it as flown.
     *
     * @return array{label: string, href: string}|null
     */
    private static function logbookAction(PilotFlightLeg $leg, ?LogbookEntry $entry, CarbonImmutable $asOf): ?array
    {
        if ($entry !== null) {
            return ['label' => match (true) {
                ! $entry->isConfirmed() => 'Continue entry',
                $entry->hasDraft() => 'Continue amendment',
                default => 'View logbook entry',
            }, 'href' => route('logbook.entries.show', $entry->public_id)];
        }

        if (! $leg->isLoggable() || $leg->disposition === ScheduleDisposition::Removed || ! $leg->hasEndedBy($asOf)) {
            return null;
        }

        $href = route('logbook.entries.create', ['leg' => $leg->public_id]);

        return match (true) {
            $leg->disposition !== ScheduleDisposition::Scheduled => ['label' => 'Record as flown…', 'href' => $href],
            $leg->participation === FlightParticipation::Deadhead => ['label' => 'Log positioning', 'href' => $href],
            default => ['label' => 'Log flight', 'href' => $href],
        };
    }

    /**
     * The pay audit statement a past reserve, day off, or training day can record. Planned
     * reserve is not performed reserve, so the pilot states what happened.
     *
     * @return array{label: string, href: string}|null
     */
    private static function dayAction(ScheduleActivity $activity, CarbonImmutable $asOf, bool $canAudit): ?array
    {
        $label = match ($activity->kind) {
            ScheduleActivityKind::Reserve => 'Record reserve performed',
            ScheduleActivityKind::Off => 'Confirm day off',
            ScheduleActivityKind::Training => 'Record training day',
            default => null,
        };

        if (! $canAudit || $label === null || $activity->disposition->isOffSchedule() || $activity->service_date->greaterThan($asOf->startOfDay())) {
            return null;
        }

        $date = $activity->service_date->toDateString();

        return ['label' => $label, 'href' => route('audits.pay', ['mode' => PayAuditSelectionMode::ExactDates->value, 'from' => $date, 'to' => $date])];
    }

    /**
     * @return Entry
     */
    private static function activityEntry(ScheduleActivity $activity, ScheduleCorrections $corrections, CarbonImmutable $asOf, bool $canAudit): array
    {
        $time = $activity->all_day || $activity->starts_at === null ? 'All day'
            : $activity->starts_at->utc()->format('H:i').'Z'.($activity->ends_at === null ? '' : ' – '.$activity->ends_at->utc()->format(
                $activity->ends_at->utc()->isSameDay($activity->starts_at->utc()) ? 'H:i' : 'M j H:i').'Z');

        return [
            'id' => $activity->public_id,
            'anchor' => 'activity-'.$activity->public_id,
            'reference' => 'activity:'.$activity->public_id,
            'revision' => $activity->revision,
            'kind' => 'activity',
            'time' => $time,
            'title' => (string) ($activity->details['title'] ?? $activity->kind->label()),
            'subtitle' => implode(' · ', array_filter([$activity->kind->label(), $activity->station, $activity->trip?->pairing_code === null ? null : 'Trip '.$activity->trip->pairing_code])),
            'status' => self::assignmentLabel($activity->disposition),
            'statusClasses' => $activity->disposition->badgeClasses(),
            'source' => $activity->authority->label(),
            'badges' => [],
            'baseline' => null,
            'statusNote' => null,
            'cancelled' => $activity->disposition->isOffSchedule(),
            'removed' => $activity->disposition === ScheduleDisposition::Removed,
            'corrected' => self::correctedNotes($activity, $corrections),
            'history' => self::history($activity, $corrections),
            'downloadHref' => route('schedule.calendar.event', ['eventId' => $activity->public_id]),
            'links' => array_values(array_filter([
                ...(! $activity->relationLoaded('legs') ? [] : $activity->legs
                    ->map(fn (PilotFlightLeg $leg): array => ['label' => $leg->displayDesignator().' · '.$leg->routeLabel(), 'href' => $leg->scheduleUrl()])
                    ->all()),
                self::dayAction($activity, $asOf, $canAudit),
            ])),
        ];
    }

    /**
     * One note per corrected field, naming the value the import had saved.
     *
     * @return list<string>
     */
    private static function correctedNotes(PilotFlightLeg|ScheduleActivity $record, ScheduleCorrections $corrections): array
    {
        return array_map(
            static fn (string $field, ?string $imported): string => $corrections->label($field).' corrected · imported '.$corrections->display($field, $imported),
            array_keys($record->corrected_fields ?? []),
            $record->corrected_fields ?? [],
        );
    }

    /**
     * @return list<HistoryItem>
     */
    private static function history(PilotFlightLeg|ScheduleActivity $record, ScheduleCorrections $corrections): array
    {
        if (! $record->relationLoaded('corrections')) {
            return [];
        }

        return $record->corrections->map(static function (ScheduleCorrection $correction) use ($corrections): array {
            $fields = collect($correction->changes)->except('disposition')
                ->map(static fn (array $change, string $field): string => $corrections->label($field).' '.$corrections->display($field, $change['from'] ?? null).' → '.$corrections->display($field, $change['to'] ?? null))
                ->implode('; ');

            return [
                'when' => ($correction->created_at?->utc()->format('M j H:i') ?? '').'Z',
                'summary' => match ($correction->action) {
                    ScheduleCorrectionAction::Corrected => $correction->action->label().' '.$fields,
                    ScheduleCorrectionAction::ImportAccepted => $correction->action->label().($fields === '' ? '' : ': '.$fields),
                    default => $correction->action->label(),
                },
                'reason' => $correction->reason,
            ];
        })->values()->all();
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
