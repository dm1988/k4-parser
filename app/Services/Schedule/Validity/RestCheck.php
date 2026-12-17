<?php

namespace App\Services\Schedule\Validity;

use App\DTOs\ScheduleValidity\DutyPeriod;
use App\DTOs\ScheduleValidity\DutyTimeline;
use App\DTOs\ScheduleValidity\ScheduleFindingData;
use App\Enums\DutyEventType;
use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;

/**
 * Compares the break between two duty periods with every rest rule that applies to it.
 *
 * @phpstan-type Requirement array{rule: ScheduleValidityRule, minutes: int, citation: string, explanation: string, uncertainty: ?string}
 */
final class RestCheck
{
    /** Rest can start up to 45 minutes after hotel check-in, which schedules do not show (§18.D.1). */
    private const int CHECK_IN_MINUTES = 45;

    private const int PRE_DUTY_MINUTES = 10 * 60;

    private const int AUGMENTED_REST_MINUTES = 18 * 60;

    /** Overlapping rules produce one finding: a supported conflict first, then the longest requirement. */
    public function check(DutyPeriod $previous, DutyPeriod $next, DutyTimeline $timeline): ?ScheduleFindingData
    {
        $findings = array_values(array_filter(array_map(
            fn (array $requirement): ?ScheduleFindingData => $this->finding($previous, $next, $requirement),
            $this->requirements($previous, $next, $timeline),
        )));

        usort($findings, static fn (ScheduleFindingData $left, ScheduleFindingData $right): int => [
            $left->severity === ScheduleFindingSeverity::Warning ? 0 : 1, -$left->requiredMinutes,
        ] <=> [$right->severity === ScheduleFindingSeverity::Warning ? 0 : 1, -$right->requiredMinutes]);

        return $findings[0] ?? null;
    }

    /** True only when every located segment of the pairing is in the contiguous 48 states or DC. */
    public function isDomesticPairing(DutyPeriod $previous, DutyPeriod $next, DutyTimeline $timeline): ?bool
    {
        if ($timeline->isDomestic([...$previous->stations(), ...$next->stations()]) === false) {
            return false;
        }

        $tripIds = array_intersect($previous->tripIds(), $next->tripIds());
        $isPairingKnown = $timeline->isSingleTrip || $tripIds !== [];
        $pairing = $timeline->isSingleTrip || $tripIds === []
            ? $timeline->periods
            : array_filter($timeline->periods, static fn (DutyPeriod $period): bool => array_intersect($period->tripIds(), $tripIds) !== []);
        $isDomestic = $timeline->isDomestic(array_merge(...array_map(static fn (DutyPeriod $period): array => $period->stations(), array_values($pairing))));

        return $isPairingKnown || $isDomestic === true ? $isDomestic : null;
    }

    /** @return list<Requirement> */
    private function requirements(DutyPeriod $previous, DutyPeriod $next, DutyTimeline $timeline): array
    {
        $requirements = [];

        if ($previous->hasFlight()) {
            $requirements = $this->flightRest($previous, $this->isDomesticPairing($previous, $next, $timeline));
        } elseif ($previous->isReserveOnly()) {
            $requirements[] = $this->reserveRest($previous, $next, $timeline);
        }

        if ($next->activities[0]->dutyType !== DutyEventType::ReserveR4) {
            $requirements[] = [
                'rule' => ScheduleValidityRule::PreDutyRest,
                'minutes' => self::PRE_DUTY_MINUTES,
                'citation' => '§18.E.1.b, PDF p. 147',
                'explanation' => 'Other duty falls inside the 10 hours before this report.',
                'uncertainty' => $previous->isReserveOnly() && $next->isReserveOnly()
                    ? 'Section 25 allows a shorter rest after reserve, and the agreement does not say which rule controls between reserve assignments.'
                    : null,
            ];
        }

        return $requirements;
    }

    /** @return list<Requirement> */
    private function flightRest(DutyPeriod $previous, ?bool $isDomesticPairing): array
    {
        if ($isDomesticPairing === true) {
            return [];
        }

        $minutes = $this->internationalRestMinutes($previous->minutes());
        $uncertainty = match (true) {
            $isDomesticPairing === null => 'This limit applies to pairings with an international segment, which this upload does not confirm.',
            $minutes !== $this->internationalRestMinutes($previous->knownMinutes()) => 'The length of the duty before it is partly estimated.',
            default => null,
        };
        $requirements = [[
            'rule' => ScheduleValidityRule::MinimumRest,
            'minutes' => $minutes,
            'citation' => '§§17.L.1.a and 18.D, PDF pp. 137–138 and 146–147',
            'explanation' => 'The break is shorter than the rest required after the duty before it.',
            'uncertainty' => $uncertainty,
        ]];

        if ($minutes < self::AUGMENTED_REST_MINUTES && ($previous->operatingCrewCount() ?? 0) >= 4) {
            $requirements[] = [
                'rule' => ScheduleValidityRule::MinimumRest,
                'minutes' => self::AUGMENTED_REST_MINUTES,
                'citation' => '§§18.C.3.b and 18.D.2.d, PDF pp. 145–147',
                'explanation' => 'Two clauses disagree for crews of four or more.',
                'uncertainty' => 'Section 18.C.3 sets 18 hours of rest for these crews, while 18.D.2 requires 18 hours only after more than 24 hours of duty.',
            ];
        }

        return $requirements;
    }

    private function internationalRestMinutes(int $dutyMinutes): int
    {
        return match (true) {
            $dutyMinutes <= 18 * 60 => 11 * 60,
            $dutyMinutes <= 20 * 60 => 13 * 60,
            $dutyMinutes <= 24 * 60 => 14 * 60,
            default => 18 * 60,
        };
    }

    /** @return Requirement */
    private function reserveRest(DutyPeriod $previous, DutyPeriod $next, DutyTimeline $timeline): array
    {
        $types = $previous->reserveTypes();
        $longCall = array_intersect(array_column($types, 'value'), [DutyEventType::ReserveR3->value, DutyEventType::ReserveR4->value]);
        $label = implode(' and ', array_map(static fn (DutyEventType $type): string => $type->label(), $types));

        if ($longCall !== [] && $next->startsWithOperatingFlight()) {
            return [
                'rule' => ScheduleValidityRule::ReserveRest,
                'minutes' => 12 * 60,
                'citation' => in_array(DutyEventType::ReserveR4, $types, true) ? '§25.D.4.b, PDF p. 199' : '§25.C.4.b, PDF p. 198',
                'explanation' => "A flight assignment after {$label} requires 12 hours of rest before report.",
                'uncertainty' => null,
            ];
        }

        $isDomestic = $timeline->isDomestic($previous->stations());
        $isHomeReserve = $types === [DutyEventType::ReserveR4];

        return [
            'rule' => ScheduleValidityRule::ReserveRest,
            'minutes' => $isHomeReserve || $isDomestic === true ? 8 * 60 : 11 * 60,
            'citation' => '§25.A–D, PDF pp. 195–199',
            'explanation' => "The break is shorter than the rest required after {$label}.",
            'uncertainty' => ! $isHomeReserve && $isDomestic === null
                ? 'The reserve location could not be confirmed. Domestic reserve requires 8 hours and international reserve requires 11.'
                : null,
        ];
    }

    /** @param Requirement $requirement */
    private function finding(DutyPeriod $previous, DutyPeriod $next, array $requirement): ?ScheduleFindingData
    {
        $longestPossible = max(0, DutyPeriod::minutesBetween($previous->knownEnd, $next->knownStart));
        $likely = max(0, DutyPeriod::minutesBetween($previous->end, $next->start));
        $hasMinimumRestClock = $requirement['rule'] === ScheduleValidityRule::MinimumRest;

        if ($likely >= $requirement['minutes'] + ($hasMinimumRestClock ? self::CHECK_IN_MINUTES : 0)) {
            return null;
        }

        $isKnownShort = $longestPossible < $requirement['minutes'];
        $caution = match (true) {
            $requirement['uncertainty'] !== null => $requirement['uncertainty'],
            $previous->hasConflictingSources() || $next->hasConflictingSources() => 'Your uploaded files disagree on these times.',
            ! $next->hasRestEvidenceBefore => 'The schedule shows no release, layover or report between these duties, so they may be one duty period.',
            $isKnownShort => null,
            $likely < $requirement['minutes'] => 'A report or release time is estimated.',
            default => 'Rest starts up to 45 minutes after hotel check-in, and never before a room is assigned.',
        };
        $isWithinCheckInMargin = $likely >= $requirement['minutes'];
        $start = $isKnownShort ? $previous->knownEnd : $previous->end;
        $end = $isKnownShort ? $next->knownStart : $next->start;

        return new ScheduleFindingData(
            severity: $caution === null ? ScheduleFindingSeverity::Warning : ScheduleFindingSeverity::Caution,
            rule: $requirement['rule'],
            start: $start->toIso8601String(),
            end: $end->max($start)->toIso8601String(),
            observedMinutes: $isKnownShort ? $longestPossible : $likely,
            requiredMinutes: $requirement['minutes'],
            explanation: trim(($isWithinCheckInMargin ? 'The scheduled break leaves little margin above the minimum.' : $requirement['explanation']).' '.$caution),
            verify: match ($requirement['rule']) {
                ScheduleValidityRule::MinimumRest => 'Check your hotel check-in and room assignment times, and when you received the next assignment.',
                ScheduleValidityRule::ReserveRest => 'Check when you were released from reserve and the required report time.',
                default => 'Check the required report time, and any change you acknowledged with Crew Resources.',
            },
            citation: $requirement['citation'],
            events: [...$previous->eventReferences(), ...$next->eventReferences()],
            duties: [
                ['start' => $previous->knownStart->toIso8601String(), 'end' => $previous->knownEnd->toIso8601String()],
                ['start' => $next->knownStart->toIso8601String(), 'end' => $next->knownEnd->toIso8601String()],
            ],
            windowStart: $previous->knownStart->toIso8601String(),
            windowEnd: $next->knownEnd->toIso8601String(),
        );
    }
}
