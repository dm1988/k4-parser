<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleObservationData;
use App\Enums\FlightParticipation;
use App\Enums\ScheduleCorrectionAction;
use App\Enums\ScheduleDisposition;
use App\Enums\ScheduleSourceKind;
use App\Models\PilotFlightLeg;
use App\Models\ScheduleActivity;
use App\Models\ScheduleCorrection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A month of the pilot's saved schedule grouped by UTC date, ordered by planned start with
 * the stable public ID as tie-breaker. Each entry shows its status, its source, how the
 * current plan differs from the original bid or award baseline, which values the pilot
 * corrected, and the history of those corrections.
 *
 * @phpstan-type HistoryItem array{when: string, summary: string, reason: ?string}
 * @phpstan-type Entry array{id: string, anchor: string, reference: string, revision: int, kind: string, filter: string, time: string, title: string, markers: list<string>, status: string, statusClasses: string, facts: list<string>, baseline: ?string, cancelled: bool, removed: bool, corrected: list<string>, history: list<HistoryItem>, downloadHref: string, links: list<array{label: string, href: string}>}
 */
final readonly class PilotScheduleTimeline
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
    public static function build(CarbonImmutable $month, Collection $legs, Collection $activities, ScheduleCorrections $corrections): self
    {
        $entries = [
            ...$legs->map(fn (PilotFlightLeg $leg): array => ['sort' => [$leg->scheduled_departure_at->getTimestamp(), $leg->public_id], 'date' => $leg->service_date->toDateString(), 'entry' => self::legEntry($leg, $corrections)])->all(),
            ...$activities->map(fn (ScheduleActivity $activity): array => ['sort' => [($activity->starts_at ?? $activity->service_date->startOfDay())->getTimestamp(), $activity->public_id], 'date' => $activity->service_date->toDateString(), 'entry' => self::activityEntry($activity, $corrections)])->all(),
        ];
        usort($entries, static fn (array $left, array $right): int => $left['sort'] <=> $right['sort']);
        $days = [];

        foreach ($entries as $entry) {
            $days[$entry['date']] ??= ['date' => $entry['date'], 'label' => CarbonImmutable::parse($entry['date'], 'UTC')->format('l, M j'), 'entries' => []];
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
    private static function legEntry(PilotFlightLeg $leg, ScheduleCorrections $corrections): array
    {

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
            'filter' => $leg->disposition->isOffSchedule() ? 'inactive' : $leg->disposition->value,
            'time' => self::compactPeriod($leg->scheduled_departure_at, $leg->scheduled_arrival_at),
            'title' => $leg->displayDesignator().' · '.$leg->routeLabel(),
            'markers' => array_values(array_filter([
                $leg->participation === FlightParticipation::Operating ? null : $leg->participation->label(),
                $baselineNote === null ? null : 'Changed',
                ($leg->corrected_fields ?? []) === [] ? null : 'Corrected',
            ])),
            'status' => self::assignmentLabel($leg->disposition),
            'statusClasses' => $leg->disposition->badgeClasses(),
            'facts' => array_values(array_filter([
                $leg->trip?->pairing_code === null ? null : 'Trip '.$leg->trip->pairing_code,
                $leg->tail_number === null ? null : 'Tail '.$leg->tail_number,
                self::sourceLabel($leg->authority, $leg->disposition),
            ])),
            'baseline' => $baselineNote,
            'cancelled' => $leg->disposition->isOffSchedule(),
            'removed' => $leg->disposition === ScheduleDisposition::Removed,
            'corrected' => self::correctedNotes($leg, $corrections),
            'history' => self::history($leg, $corrections),
            'downloadHref' => route('schedule.calendar.event', ['eventId' => $leg->public_id]),
            'links' => $leg->relationLoaded('duty') && $leg->duty !== null
                ? [['label' => 'Duty '.self::dutyTimes($leg->duty), 'href' => $leg->duty->scheduleUrl()]]
                : [],
        ];
    }

    /**
     * The planned UTC time shown for an assignment.
     */
    public static function time(PilotFlightLeg|ScheduleActivity $record): string
    {
        if ($record instanceof PilotFlightLeg) {
            return self::period($record->scheduled_departure_at, $record->scheduled_arrival_at);
        }

        return $record->all_day || $record->starts_at === null
            ? 'All day'
            : self::period($record->starts_at, $record->ends_at, withDuration: $record->kind->isRest());
    }

    /**
     * A UTC period with the end date when it ends on another day. A period saved without a
     * later end has no known end, so it is not shown as ending when it starts.
     */
    private static function period(CarbonImmutable $start, ?CarbonImmutable $end, bool $withDuration = false): string
    {
        $time = $start->utc()->format('H:i').'Z';

        if ($end === null) {
            return $time;
        }

        if ($end <= $start) {
            return $time.' · end time not recorded';
        }

        return $time.' – '.$end->utc()->format($end->utc()->isSameDay($start->utc()) ? 'H:i' : 'M j H:i').'Z'
            .($withDuration ? ' · '.self::duration($start, $end) : '');
    }

    /**
     * The same period in the fewest characters for a collapsed roster row. Every time keeps
     * its UTC marker, and an end on another day keeps its date.
     */
    private static function compactPeriod(CarbonImmutable $start, ?CarbonImmutable $end): string
    {
        $time = $start->utc()->format('H:i').'Z';

        return match (true) {
            $end === null => $time,
            $end <= $start => $time.' · no end time',
            default => $time.'–'.$end->utc()->format($end->utc()->isSameDay($start->utc()) ? 'H:i' : 'M j H:i').'Z',
        };
    }

    private static function duration(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $minutes = (int) $start->diffInMinutes($end);

        return intdiv($minutes, 60).'h'.($minutes % 60 === 0 ? '' : ' '.($minutes % 60).'m');
    }

    /**
     * Where the assignment came from, and whether a roster has confirmed it. A verified award
     * proves the bid result, not that the assignment reached the roster.
     */
    private static function sourceLabel(ScheduleSourceKind $source, ScheduleDisposition $disposition): string
    {
        return 'Source: '.$source->label().match ($disposition) {
            ScheduleDisposition::Proposed => ', not yet confirmed by a roster',
            ScheduleDisposition::Scheduled => $source === ScheduleSourceKind::Roster ? ', confirmed' : '',
            default => '',
        };
    }

    private static function assignmentLabel(ScheduleDisposition $disposition): string
    {
        return $disposition === ScheduleDisposition::Proposed ? 'Proposed bid assignment' : $disposition->label();
    }

    /**
     * @return Entry
     */
    private static function activityEntry(ScheduleActivity $activity, ScheduleCorrections $corrections): array
    {
        return [
            'id' => $activity->public_id,
            'anchor' => 'activity-'.$activity->public_id,
            'reference' => 'activity:'.$activity->public_id,
            'revision' => $activity->revision,
            'kind' => 'activity',
            'filter' => $activity->disposition->isOffSchedule() ? 'inactive' : $activity->disposition->value,
            'time' => $activity->all_day || $activity->starts_at === null ? 'All day' : self::compactPeriod($activity->starts_at, $activity->ends_at),
            'title' => (string) ($activity->details['title'] ?? $activity->kind->label()),
            'markers' => ($activity->corrected_fields ?? []) === [] ? [] : ['Corrected'],
            'status' => self::assignmentLabel($activity->disposition),
            'statusClasses' => $activity->disposition->badgeClasses(),
            'facts' => array_values(array_filter([
                $activity->kind->label(),
                $activity->station,
                $activity->trip?->pairing_code === null ? null : 'Trip '.$activity->trip->pairing_code,
                $activity->kind->isRest() && $activity->starts_at !== null && $activity->ends_at > $activity->starts_at ? self::duration($activity->starts_at, $activity->ends_at) : null,
                self::sourceLabel($activity->authority, $activity->disposition),
            ])),
            'baseline' => null,
            'cancelled' => $activity->disposition->isOffSchedule(),
            'removed' => $activity->disposition === ScheduleDisposition::Removed,
            'corrected' => self::correctedNotes($activity, $corrections),
            'history' => self::history($activity, $corrections),
            'downloadHref' => route('schedule.calendar.event', ['eventId' => $activity->public_id]),
            'links' => $activity->legs
                ->map(fn (PilotFlightLeg $leg): array => ['label' => $leg->displayDesignator().' · '.$leg->routeLabel(), 'href' => $leg->scheduleUrl()])
                ->values()->all(),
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
            $fields = collect($correction->changes)->except(['disposition', 'duplicate'])
                ->map(static fn (array $change, string $field): string => $corrections->label($field).' '.$corrections->display($field, $change['from'] ?? null).' → '.$corrections->display($field, $change['to'] ?? null))
                ->implode('; ');

            return [
                'when' => ($correction->created_at?->utc()->format('M j H:i') ?? '').'Z',
                'summary' => match ($correction->action) {
                    ScheduleCorrectionAction::Corrected => $correction->action->label().' '.$fields,
                    ScheduleCorrectionAction::ImportAccepted, ScheduleCorrectionAction::RestEndRepaired, ScheduleCorrectionAction::LayoverStartMoved => $correction->action->label().($fields === '' ? '' : ': '.$fields),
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
