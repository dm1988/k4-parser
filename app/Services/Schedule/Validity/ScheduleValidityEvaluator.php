<?php

namespace App\Services\Schedule\Validity;

use App\DTOs\ScheduleValidity\DutyPeriod;
use App\DTOs\ScheduleValidity\DutyTimeline;
use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\DTOs\ScheduleValidity\ScheduleValidityData;
use App\Enums\ScheduleFindingSeverity;
use Illuminate\Support\Str;

/**
 * Advisory review of a merged, unfiltered schedule against Part I of the 2021 pilot agreement.
 * It reports conflicts and missing evidence. It never reports a schedule as legal.
 */
class ScheduleValidityEvaluator
{
    private const int LONGEST_REST_MINUTES = 18 * 60;

    public function __construct(
        private readonly DutyTimelineBuilder $dutyTimelineBuilder,
        private readonly OneInSevenCheck $oneInSevenCheck,
        private readonly RestCheck $restCheck,
        private readonly DutyLimitCheck $dutyLimitCheck,
    ) {}

    /** @param array<string, mixed> $parsed */
    public function evaluate(array $parsed, int $failedFileCount = 0): ScheduleValidityData
    {
        $timeline = $this->dutyTimelineBuilder->build($parsed);
        $isFromImage = in_array('image', array_column($parsed['sources'] ?? [], 'source'), true);
        $findings = $this->oneInSevenCheck->check($timeline);

        foreach ($timeline->periods as $index => $period) {
            array_push($findings, ...$this->dutyLimitCheck->check($period, ! $isFromImage));
            $rest = $index === 0 ? null : $this->restCheck->check($timeline->periods[$index - 1], $period, $timeline);

            if ($rest !== null) {
                $findings[] = $rest;
            }
        }

        usort($findings, static fn (ScheduleFindingData $left, ScheduleFindingData $right): int => [$left->severity === ScheduleFindingSeverity::Warning ? 0 : 1, $left->start]
            <=> [$right->severity === ScheduleFindingSeverity::Warning ? 0 : 1, $right->start]);

        $first = $timeline->periods[0] ?? null;
        $last = $timeline->periods[count($timeline->periods) - 1] ?? null;

        return new ScheduleValidityData(
            findings: $findings,
            gaps: $this->gaps($timeline, $failedFileCount, $isFromImage),
            dutyPeriodCount: count($timeline->periods),
            coverageStart: $first?->knownStart->toIso8601String(),
            coverageEnd: $last?->knownEnd->toIso8601String(),
        );
    }

    /** @return list<string> */
    private function gaps(DutyTimeline $timeline, int $failedFileCount, bool $isFromImage): array
    {
        $gaps = $timeline->unassessed;
        $periods = $timeline->periods;

        if ($failedFileCount > 0) {
            $gaps[] = $failedFileCount.' '.Str::plural('file', $failedFileCount).' could not be read, so duties may be missing.';
        }

        if ($periods === []) {
            return $gaps;
        }

        $firstDay = $periods[0]->knownStart->startOfDay();
        $lastDay = $periods[array_key_last($periods)]->knownEnd->subMicrosecond()->startOfDay();
        $gaps[] = $firstDay->diffInDays($lastDay) + 1 < OneInSevenCheck::WINDOW_DAYS
            ? 'One-in-seven was not checked because these duties span fewer than seven UTC days.'
            : "Duties before {$firstDay->format('M j')} and after {$lastDay->format('M j')} (UTC) are not in this upload. One-in-seven windows that cross those dates were not checked.";

        $estimated = count(array_filter($periods, static fn (DutyPeriod $period): bool => ! $period->start->equalTo($period->knownStart) || ! $period->end->equalTo($period->knownEnd)
            || $period->activities[0]->isFlight() && $period->activities[0]->report === null));

        if ($estimated > 0) {
            $gaps[] = "{$estimated} of ".count($periods).' duty periods have an estimated report or release time. Report is taken as 1 hour before departure, or 2 hours for international, and release as 30 minutes after block-in.';
        }

        if ($this->hasUncheckedDomesticRest($timeline)) {
            $gaps[] = 'Minimum rest on domestic-only pairings follows the FARs, which were not checked.';
        }

        if (count($periods) > 1) {
            $gaps[] = 'Hotel check-in and room assignment times are not in this upload, so rest is measured from the scheduled release.';
        }

        if ($isFromImage) {
            $gaps[] = 'These times were read from a screenshot. Compare them with the original before acting on a finding.';
        }

        return $gaps;
    }

    private function hasUncheckedDomesticRest(DutyTimeline $timeline): bool
    {
        foreach (array_slice($timeline->periods, 1) as $index => $next) {
            $previous = $timeline->periods[$index];

            if ($previous->hasFlight() && DutyPeriod::minutesBetween($previous->end, $next->start) < self::LONGEST_REST_MINUTES
                && $this->restCheck->isDomesticPairing($previous, $next, $timeline) === true) {
                return true;
            }
        }

        return false;
    }
}
