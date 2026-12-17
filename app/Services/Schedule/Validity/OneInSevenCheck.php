<?php

namespace App\Services\Schedule\Validity;

use App\DTOs\ScheduleValidity\DutyActivity;
use App\DTOs\ScheduleValidity\DutyPeriod;
use App\DTOs\ScheduleValidity\DutyTimeline;
use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;
use Carbon\CarbonImmutable;

/**
 * Looks for 24 continuous hours free of all duty in every seven consecutive UTC days.
 *
 * @phpstan-type Span array{start: CarbonImmutable, end: CarbonImmutable}
 * @phpstan-type Window array{start: CarbonImmutable, end: CarbonImmutable, break: Span, minutes: int, severity: ScheduleFindingSeverity}
 */
final class OneInSevenCheck
{
    public const int WINDOW_DAYS = 7;

    private const int REQUIRED_MINUTES = 24 * 60;

    private const string CITATION = '§18.G.3, PDF p. 149';

    /** @return list<ScheduleFindingData> */
    public function check(DutyTimeline $timeline): array
    {
        return [...$this->windowFindings($timeline->periods), ...$this->assignedRestFindings($timeline)];
    }

    /**
     * Consecutive failing windows share one finding that shows the window with the shortest break.
     *
     * @param  list<DutyPeriod>  $periods
     * @return list<ScheduleFindingData>
     */
    private function windowFindings(array $periods): array
    {
        if ($periods === []) {
            return [];
        }

        $findings = [];
        $run = [];
        $lastWindowStart = $periods[array_key_last($periods)]->knownEnd->subMicrosecond()->startOfDay()->subDays(self::WINDOW_DAYS - 1);

        for ($start = $periods[0]->knownStart->startOfDay(); $start->lessThanOrEqualTo($lastWindowStart); $start = $start->addDay()) {
            $window = $this->failingWindow($periods, $start);

            if ($window !== null) {
                $run[] = $window;
            } elseif ($run !== []) {
                $findings[] = $this->windowFinding($periods, $run);
                $run = [];
            }
        }

        return $run === [] ? $findings : [...$findings, $this->windowFinding($periods, $run)];
    }

    /**
     * @param  list<DutyPeriod>  $periods
     * @return Window|null
     */
    private function failingWindow(array $periods, CarbonImmutable $start): ?array
    {
        $end = $start->addDays(self::WINDOW_DAYS);
        $knownBreak = $this->longestBreak($start, $end, array_map(static fn (DutyPeriod $period): array => ['start' => $period->knownStart, 'end' => $period->knownEnd], $periods));
        $minutes = DutyPeriod::minutesBetween($knownBreak['start'], $knownBreak['end']);

        if ($minutes < self::REQUIRED_MINUTES) {
            return ['start' => $start, 'end' => $end, 'break' => $knownBreak, 'minutes' => $minutes, 'severity' => ScheduleFindingSeverity::Warning];
        }

        $likelyBreak = $this->longestBreak($start, $end, array_map(static fn (DutyPeriod $period): array => ['start' => $period->start, 'end' => $period->end], $periods));
        $minutes = DutyPeriod::minutesBetween($likelyBreak['start'], $likelyBreak['end']);

        return $minutes < self::REQUIRED_MINUTES
            ? ['start' => $start, 'end' => $end, 'break' => $likelyBreak, 'minutes' => $minutes, 'severity' => ScheduleFindingSeverity::Caution]
            : null;
    }

    /**
     * @param  list<Span>  $duties  In start order
     * @return Span
     */
    private function longestBreak(CarbonImmutable $start, CarbonImmutable $end, array $duties): array
    {
        $longest = ['start' => $start, 'end' => $start];
        $freeFrom = $start;

        foreach ([...$duties, ['start' => $end, 'end' => $end]] as $duty) {
            $freeUntil = $duty['start']->min($end);

            if ($freeFrom->diffInSeconds($freeUntil) > $longest['start']->diffInSeconds($longest['end'])) {
                $longest = ['start' => $freeFrom, 'end' => $freeUntil];
            }

            $freeFrom = $freeFrom->max($duty['end']);
        }

        return $longest;
    }

    /**
     * @param  list<DutyPeriod>  $periods
     * @param  non-empty-list<Window>  $run
     */
    private function windowFinding(array $periods, array $run): ScheduleFindingData
    {
        $worst = array_reduce($run, static fn (array $worst, array $window): array => [$window['severity'] === ScheduleFindingSeverity::Warning ? 0 : 1, $window['minutes']]
            < [$worst['severity'] === ScheduleFindingSeverity::Warning ? 0 : 1, $worst['minutes']] ? $window : $worst, $run[0]);
        $inWindow = array_values(array_filter($periods, static fn (DutyPeriod $period): bool => $period->knownStart->lessThan($worst['end']) && $period->knownEnd->greaterThan($worst['start'])));
        $beside = array_filter($inWindow, static fn (DutyPeriod $period): bool => $period->end->equalTo($worst['break']['start'])
            || $period->knownEnd->equalTo($worst['break']['start']) || $period->start->equalTo($worst['break']['end']) || $period->knownStart->equalTo($worst['break']['end']));
        $explanation = 'The scheduled duties leave no 24-hour break in this seven-day UTC window'
            .(count($run) > 1 ? ' or in '.(count($run) - 1).' neighboring '.(count($run) === 2 ? 'window' : 'windows').'.' : '.');
        $finding = new ScheduleFindingData(
            severity: $worst['severity'],
            rule: ScheduleValidityRule::OneInSeven,
            start: $worst['break']['start']->toIso8601String(),
            end: $worst['break']['end']->toIso8601String(),
            observedMinutes: $worst['minutes'],
            requiredMinutes: self::REQUIRED_MINUTES,
            explanation: $worst['severity'] === ScheduleFindingSeverity::Caution ? $explanation.' Some report or release times are estimated.' : $explanation,
            verify: 'Check the actual release and report times around the longest break, and whether a one-in-seven was assigned or moved before it began.',
            citation: self::CITATION,
            events: array_merge([], ...array_map(static fn (DutyPeriod $period): array => $period->eventReferences(), array_values($beside))),
            duties: array_map(static fn (DutyPeriod $period): array => ['start' => $period->knownStart->toIso8601String(), 'end' => $period->knownEnd->toIso8601String()], $inWindow),
            windowStart: $worst['start']->toIso8601String(),
            windowEnd: $worst['end']->toIso8601String(),
        );

        $isUncertain = array_any($inWindow, static fn (DutyPeriod $period): bool => $period->hasConflictingSources() || $period->isGroupingInferred);

        return $isUncertain && $finding->severity === ScheduleFindingSeverity::Warning
            ? $finding->asCaution('Some duties in this window have conflicting or unclear times.')
            : $finding;
    }

    /** @return list<ScheduleFindingData> */
    private function assignedRestFindings(DutyTimeline $timeline): array
    {
        $findings = [];

        foreach ($timeline->oneInSevenRests as $rest) {
            $overlapping = array_values(array_filter(
                $timeline->periods,
                static fn (DutyPeriod $period): bool => $period->knownStart->lessThan($rest->end) && $period->knownEnd->greaterThan($rest->start),
            ));
            $free = $this->longestBreak($rest->start, $rest->end, array_map(static fn (DutyPeriod $period): array => ['start' => $period->knownStart, 'end' => $period->knownEnd], $overlapping));
            $minutes = DutyPeriod::minutesBetween($free['start'], $free['end']);

            if ($minutes >= self::REQUIRED_MINUTES) {
                continue;
            }

            $finding = new ScheduleFindingData(
                severity: ScheduleFindingSeverity::Warning,
                rule: ScheduleValidityRule::OneInSeven,
                start: $free['start']->toIso8601String(),
                end: $free['end']->toIso8601String(),
                observedMinutes: $minutes,
                requiredMinutes: self::REQUIRED_MINUTES,
                explanation: $overlapping === []
                    ? 'The period labeled 1IN7 is shorter than 24 hours.'
                    : 'Scheduled duty overlaps the period labeled 1IN7.',
                verify: 'Check whether the one-in-seven was moved before it began. It cannot be assigned retroactively.',
                citation: self::CITATION,
                events: array_merge(
                    [$this->reference($rest)],
                    ...array_map(static fn (DutyPeriod $period): array => $period->eventReferences(), $overlapping),
                ),
                duties: array_map(static fn (DutyPeriod $period): array => ['start' => $period->knownStart->toIso8601String(), 'end' => $period->knownEnd->toIso8601String()], $overlapping),
                windowStart: $rest->start->toIso8601String(),
                windowEnd: $rest->end->max($rest->start->addMinutes(self::REQUIRED_MINUTES))->toIso8601String(),
            );
            $hasConflict = $rest->hasConflictingSources || array_any($overlapping, static fn (DutyPeriod $period): bool => $period->hasConflictingSources());
            $findings[] = $hasConflict ? $finding->asCaution('Your uploaded files disagree on these times.') : $finding;
        }

        return $findings;
    }

    /** @return array{key: string, title: string, start: string} */
    private function reference(DutyActivity $activity): array
    {
        return ['key' => $activity->key, 'title' => $activity->title, 'start' => $activity->start->toIso8601String()];
    }
}
