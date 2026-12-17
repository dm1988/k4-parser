<?php

namespace App\Services\Schedule\Validity;

use App\DTOs\ScheduleValidity\DutyActivity;
use App\DTOs\ScheduleValidity\DutyPeriod;
use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\Enums\DutyEventType;
use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;
use Carbon\CarbonImmutable;

/** Compares one duty period with the limits for its crew, deadhead order and reserve type. */
final class DutyLimitCheck
{
    public const string CREW_UNKNOWN_GROUP = 'crew_unknown';

    public const string SECOND_CAPTAIN_GROUP = 'second_captain';

    private const string CREW_VERIFY = 'Check the crew complement at departure and any extension you agreed to.';

    /**
     * @param  bool  $isCrewListReliable  False when the crew list was read from a screenshot and may be missing a name
     * @return list<ScheduleFindingData>
     */
    public function check(DutyPeriod $period, bool $isCrewListReliable = true): array
    {
        $findings = match (true) {
            $period->operatingFlights() !== [] => $this->operatingFindings($period, $isCrewListReliable),
            $period->hasFlight() => [$this->limit(
                $period, 20, 22, '§§18.C.4 and 19.D.2, PDF pp. 146 and 151',
                'This duty is all deadhead.',
                'The scheduled limit is 20 hours, or 22 hours when you are released into days off away from base. A longer duty needs your agreement.',
                'Check whether you are released into days off and whether you agreed to an extension.',
            )],
            $period->isReserveOnly() => [$this->reserveFinding($period)],
            default => [],
        };

        return array_values(array_map(
            fn (ScheduleFindingData $finding): ScheduleFindingData => $this->withSourceDoubts($finding, $period),
            array_filter($findings),
        ));
    }

    /** @return list<?ScheduleFindingData> */
    private function operatingFindings(DutyPeriod $period, bool $isCrewListReliable): array
    {
        $crew = $period->operatingCrewCount();
        $citation = '§18.C, PDF pp. 144–146';

        $operatingEnd = $period->endsWithDeadhead() ? $this->operatingEnd($period) : null;

        if ($crew === null) {
            return [match (true) {
                $period->minutes() > 26 * 60 => $this->limit($period, 24, 26, $citation, 'This duty is longer than any crew complement allows.', 'It needs your agreement or a reason that became known after duty began.', self::CREW_VERIFY),
                $operatingEnd !== null && $period->minutes() > 18 * 60 => $this->limit(
                    $period, 18, null, $citation, 'The crew complement is not in this upload.',
                    'The total limit for operating and then deadheading is 18 hours with two pilots, 20 with three and 24 with four or more.',
                    self::CREW_VERIFY, group: self::CREW_UNKNOWN_GROUP,
                ),
                default => $this->limit(
                    $period, 14, null, $citation, 'The crew complement is not in this upload.',
                    'The limit is 14 hours with two pilots, 17 with three and 24 with four or more.',
                    self::CREW_VERIFY, group: self::CREW_UNKNOWN_GROUP, operatingEnd: $operatingEnd,
                ),
            }];
        }

        if ($crew >= 4) {
            return [
                $this->limit($period, 24, 26, $citation, "The schedule lists {$crew} operating pilots.", 'Over 24 hours needs your agreement or a reason that became known after duty began.', self::CREW_VERIFY),
                $this->secondCaptainFinding($period),
            ];
        }

        [$scheduledHours, $extendedHours, $totalHours] = $crew === 3 ? [17, 19, 20] : [14, 16, 18];
        $crewLabel = $crew === 3 ? 'three' : 'two';
        $doubt = $isCrewListReliable ? null : 'The crew list came from a screenshot and may be missing a name.';
        $total = $operatingEnd === null ? null : $this->limit(
            $period, $totalHours, $totalHours, $citation, "With {$crewLabel} pilots, operating and then deadheading is limited to {$totalHours} hours in total.", null, self::CREW_VERIFY, $doubt,
        );
        $operating = $this->limit(
            $period, $scheduledHours, $extendedHours, $citation, "The schedule lists {$crewLabel} operating pilots.",
            "Between {$scheduledHours} and {$extendedHours} hours needs your agreement, and you can request one extra hour of rest for each hour or part hour of extension.",
            self::CREW_VERIFY, $doubt, operatingEnd: $operatingEnd,
        );

        return [$operating?->severity === ScheduleFindingSeverity::Warning ? $operating : ($total ?? $operating)];
    }

    private function operatingEnd(DutyPeriod $period): CarbonImmutable
    {
        $flights = $period->operatingFlights();

        return $flights[array_key_last($flights)]->onDutyUntil()->min($flights[array_key_last($flights)]->end->addMinutes(30));
    }

    private function secondCaptainFinding(DutyPeriod $period): ?ScheduleFindingData
    {
        $flights = $period->operatingFlights();
        $captains = array_map(static fn (DutyActivity $flight): int => $flight->captainCount ?? 0, $flights);

        if (min($captains) >= 2 || ($period->minutes() <= 20 * 60 && count($flights) <= 2)) {
            return null;
        }

        return $this->finding(
            $period, ScheduleFindingSeverity::Caution, ScheduleValidityRule::DutyLimit, $period->start, $period->end, 20 * 60,
            'Two captains are required when operating duty exceeds 20 hours or the assignment has more than two legs. The crew list does not show two.',
            'Check that two captains are on board.', '§18.C.3.b(i)–(ii), PDF p. 145', group: self::SECOND_CAPTAIN_GROUP,
        );
    }

    private function reserveFinding(DutyPeriod $period): ?ScheduleFindingData
    {
        $types = $period->reserveTypes();
        $isLongCall = array_all($types, static fn (DutyEventType $type): bool => in_array($type, [DutyEventType::ReserveR3, DutyEventType::ReserveR4], true));
        $hours = $isLongCall ? 16 : 12;
        $label = implode(' and ', array_map(static fn (DutyEventType $type): string => $type->label(), $types));

        return $this->limit(
            $period, $hours, $hours, '§25.A–E, PDF pp. 195–200', "{$label} is limited to {$hours} consecutive hours.", null,
            'Check when you were released or given another assignment.', rule: ScheduleValidityRule::ReserveLimit,
        );
    }

    /** A known duty above the extended limit is a conflict. Above the scheduled limit it depends on facts outside the schedule. */
    private function limit(
        DutyPeriod $period,
        int $scheduledHours,
        ?int $extendedHours,
        string $citation,
        string $context,
        ?string $condition,
        string $verify,
        ?string $doubt = null,
        ?string $group = null,
        ScheduleValidityRule $rule = ScheduleValidityRule::DutyLimit,
        ?CarbonImmutable $operatingEnd = null,
    ): ?ScheduleFindingData {
        $knownMinutes = DutyPeriod::minutesBetween($period->knownStart, $operatingEnd ?? $period->knownEnd);
        $isConflict = $extendedHours !== null && $knownMinutes > $extendedHours * 60;
        $start = $isConflict ? $period->knownStart : $period->start;
        $end = $operatingEnd ?? ($isConflict ? $period->knownEnd : $period->end);

        if (DutyPeriod::minutesBetween($start, $end) <= $scheduledHours * 60) {
            return null;
        }

        $isEstimated = ! $isConflict && DutyPeriod::minutesBetween($period->knownStart, $operatingEnd ?? $period->knownEnd) <= $scheduledHours * 60;
        $finding = $this->finding(
            $period, $isConflict ? ScheduleFindingSeverity::Warning : ScheduleFindingSeverity::Caution, $rule, $start, $end, $scheduledHours * 60,
            implode(' ', array_filter([$context, $condition, $isEstimated ? 'A report or release time is estimated.' : null])), $verify, $citation, $group,
        );

        return $isConflict && $doubt !== null ? $finding->asCaution($doubt) : $finding;
    }

    private function finding(
        DutyPeriod $period,
        ScheduleFindingSeverity $severity,
        ScheduleValidityRule $rule,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $requiredMinutes,
        string $explanation,
        string $verify,
        string $citation,
        ?string $group = null,
    ): ScheduleFindingData {
        return new ScheduleFindingData(
            severity: $severity,
            rule: $rule,
            start: $start->toIso8601String(),
            end: $end->toIso8601String(),
            observedMinutes: DutyPeriod::minutesBetween($start, $end),
            requiredMinutes: $requiredMinutes,
            explanation: $explanation,
            verify: $verify,
            citation: $citation,
            events: $period->eventReferences(),
            duties: [['start' => $start->toIso8601String(), 'end' => $end->toIso8601String()]],
            windowStart: $start->toIso8601String(),
            windowEnd: $end->max($start->addMinutes($requiredMinutes))->toIso8601String(),
            group: $group,
        );
    }

    private function withSourceDoubts(ScheduleFindingData $finding, DutyPeriod $period): ScheduleFindingData
    {
        return match (true) {
            $finding->severity !== ScheduleFindingSeverity::Warning => $finding,
            $period->hasConflictingSources() => $finding->asCaution('Your uploaded files disagree on these times.'),
            $period->isGroupingInferred => $finding->asCaution('The schedule shows no rest between these legs, so they were read as one duty period.'),
            default => $finding,
        };
    }
}
