<?php

namespace App\View\Models\Extract;

use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;
use App\Services\Schedule\Validity\DutyLimitCheck;
use Carbon\CarbonImmutable;

/**
 * @phpstan-type Interval array{range: string, measured: string}
 * @phpstan-type EventLink array{key: string, label: string, isVisible: bool}
 * @phpstan-type StripSegment array{left: float, width: float, kind: 'duty'|'measured'}
 * @phpstan-type Strip array{segments: list<StripSegment>, days: list<array{left: float, label: string}>, measuredLabel: string, marker: ?float, markerLabel: string}
 */
final readonly class ScheduleFindingViewModel
{
    /**
     * @param  list<Interval>  $intervals
     * @param  list<EventLink>  $events
     * @param  Strip|null  $strip
     */
    private function __construct(
        public string $id,
        public bool $isWarning,
        public string $icon,
        public string $title,
        public string $measure,
        public ?string $difference,
        public string $required,
        public string $citation,
        public string $explanation,
        public string $verify,
        public array $intervals,
        public array $events,
        public ?array $strip,
    ) {}

    /**
     * Findings that share a group also share one entry, so missing evidence is reported once.
     *
     * @param  non-empty-list<ScheduleFindingData>  $findings
     * @param  list<string>  $visibleEventKeys
     */
    public static function fromFindings(array $findings, int $number, array $visibleEventKeys): self
    {
        $first = $findings[0];
        $isGrouped = count($findings) > 1;
        $events = [];

        foreach ($findings as $finding) {
            foreach ($finding->events as $event) {
                $events[$event['key']] ??= [
                    'key' => $event['key'],
                    'label' => $event['title'].', '.self::time($event['start']),
                    'isVisible' => in_array($event['key'], $visibleEventKeys, true),
                ];
            }
        }

        return new self(
            id: "schedule-finding-{$number}",
            isWarning: $first->severity === ScheduleFindingSeverity::Warning,
            icon: $first->severity->icon(),
            title: self::titleFor($first),
            measure: $isGrouped ? self::groupMeasure($findings) : self::measureFor($first),
            difference: self::differenceFor($first),
            required: match (true) {
                $first->group === DutyLimitCheck::CREW_UNKNOWN_GROUP => 'Depends on the crew complement',
                $first->group === DutyLimitCheck::SECOND_CAPTAIN_GROUP => 'Two captains beyond 20 h of duty or two legs',
                $first->rule->isMinimum() => 'At least '.self::duration($first->requiredMinutes),
                default => 'At most '.self::duration($first->requiredMinutes),
            },
            citation: $first->citation,
            explanation: implode(' ', array_unique(array_map(static fn (ScheduleFindingData $finding): string => $finding->explanation, $findings))),
            verify: $first->verify,
            intervals: array_map(static fn (ScheduleFindingData $finding): array => [
                'range' => self::time($finding->start).' to '.self::time($finding->end),
                'measured' => self::duration($finding->observedMinutes),
            ], $findings),
            events: array_values($events),
            strip: $first->group === null ? self::strip($first) : null,
        );
    }

    public static function titleFor(ScheduleFindingData $finding): string
    {
        return $finding->rule->label().' '.mb_strtolower($finding->severity->label());
    }

    public static function measureFor(ScheduleFindingData $finding): string
    {
        $duration = self::duration($finding->observedMinutes);

        return match (true) {
            $finding->group === DutyLimitCheck::CREW_UNKNOWN_GROUP => "Duty of {$duration}, crew complement unknown",
            $finding->rule === ScheduleValidityRule::OneInSeven => "Longest break {$duration}",
            $finding->rule->isMinimum() => "Rest of {$duration}",
            $finding->rule === ScheduleValidityRule::ReserveLimit => "Reserve of {$duration}",
            default => "Duty of {$duration}",
        };
    }

    public static function differenceFor(ScheduleFindingData $finding): ?string
    {
        if ($finding->group !== null) {
            return null;
        }

        $difference = $finding->observedMinutes - $finding->requiredMinutes;

        return match (true) {
            ! $finding->rule->isMinimum() => $difference > 0 ? self::duration($difference).' over' : null,
            $difference < 0 => self::duration(-$difference).' short',
            $difference === 0 => 'No margin',
            default => self::duration($difference).' to spare',
        };
    }

    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $remainder = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$remainder} min",
            $remainder === 0 => "{$hours} h",
            default => "{$hours} h {$remainder} min",
        };
    }

    public static function time(string $value): string
    {
        return CarbonImmutable::parse($value)->utc()->format('M j, Hi \Z');
    }

    /** @param non-empty-list<ScheduleFindingData> $findings */
    private static function groupMeasure(array $findings): string
    {
        $count = count($findings);

        return $findings[0]->group === DutyLimitCheck::CREW_UNKNOWN_GROUP
            ? "{$count} long duties, crew complement unknown"
            : "{$count} duties to review";
    }

    /** @return Strip|null */
    private static function strip(ScheduleFindingData $finding): ?array
    {
        $from = CarbonImmutable::parse($finding->windowStart)->utc();
        $to = CarbonImmutable::parse($finding->windowEnd)->utc();
        $total = $from->diffInSeconds($to);

        if ($total <= 0) {
            return null;
        }

        $position = static fn (CarbonImmutable $time): float => round(max(0, min(100, $from->diffInSeconds($time) / $total * 100)), 3);
        $segment = static fn (CarbonImmutable $start, CarbonImmutable $end, string $kind): array => [
            'left' => $position($start),
            'width' => round($position($end) - $position($start), 3),
            'kind' => $kind,
        ];
        $start = CarbonImmutable::parse($finding->start);
        $end = CarbonImmutable::parse($finding->end);
        $limit = $start->addMinutes($finding->requiredMinutes);
        $segments = array_map(
            static fn (array $duty): array => $segment(CarbonImmutable::parse($duty['start']), CarbonImmutable::parse($duty['end']), 'duty'),
            $finding->duties,
        );
        $segments[] = $finding->rule->isMinimum() ? $segment($start, $end, 'measured') : $segment($limit, $end, 'measured');
        $days = [];

        for ($day = $from->startOfDay(); $day->lessThan($to); $day = $day->addDay()) {
            if ($day->greaterThanOrEqualTo($from)) {
                $days[] = ['left' => $position($day), 'label' => $day->format($days === [] || $day->day === 1 ? 'M j' : 'j')];
            }
        }

        return [
            'segments' => array_values(array_filter($segments, static fn (array $segment): bool => $segment['width'] > 0)),
            'days' => $days,
            'measuredLabel' => match (true) {
                $finding->rule === ScheduleValidityRule::OneInSeven => 'Longest break',
                $finding->rule->isMinimum() => 'Rest',
                default => 'Over the limit',
            },
            'marker' => $limit->greaterThan($from) && $limit->lessThan($to) ? $position($limit) : null,
            'markerLabel' => self::duration($finding->requiredMinutes).($finding->rule->isMinimum() ? ' needed' : ' limit'),
        ];
    }
}
