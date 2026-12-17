<?php

namespace App\Services\Schedule\Validity;

use App\DTOs\ExtractedEventDTO;
use App\DTOs\ScheduleValidity\DutyActivity;
use App\DTOs\ScheduleValidity\DutyPeriod;
use App\DTOs\ScheduleValidity\DutyTimeline;
use App\Enums\CrewPosition;
use App\Enums\DutyEventType;
use App\Enums\MetadataKey;
use App\Enums\ScheduleEventType;
use App\Services\Calendar\FlightDutyEvent;
use App\Services\Schedule\AirportResolver;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/** Groups merged schedule events into duty periods, keeping published times apart from estimates. */
final class DutyTimelineBuilder
{
    /** A longer single event is more likely a misread range than a duty. */
    private const int MAX_PLAUSIBLE_EVENT_MINUTES = 30 * 60;

    /** A shorter break cannot be a rest period, so the duty continues through it. */
    private const int MAX_CONNECTION_MINUTES = 4 * 60;

    /** Without a layover, release or report between two legs, a break under this length reads as a sit. */
    private const int MAX_UNDOCUMENTED_SIT_MINUTES = 10 * 60;

    private const int DOMESTIC_REPORT_MINUTES = 60;

    private const int INTERNATIONAL_REPORT_MINUTES = 120;

    public function __construct(
        private readonly AirportResolver $airportResolver,
        private readonly FlightDutyEvent $flightDutyEvent,
    ) {}

    /** @param array<string, mixed> $parsed */
    public function build(array $parsed): DutyTimeline
    {
        $conflicts = $this->conflictingObservations($parsed['merge_conflicts'] ?? []);
        $activities = [];
        $oneInSevenRests = [];
        $layovers = [];
        $unassessed = array_map(
            static fn (string $activity): string => "{$activity} could not be read as a duty.",
            array_values($parsed['unparsed_activities'] ?? []),
        );

        foreach ($parsed['calendar_events'] ?? [] as $event) {
            $event = $event instanceof ExtractedEventDTO ? $event->toArray() : $event;
            $type = ScheduleEventType::fromEvent($event);
            $title = (string) ($event['title'] ?? 'Untitled event');
            $start = $this->utc($event['start'] ?? null);
            $end = $this->utc($event['end'] ?? null);

            if ($start === null || $end === null || $end->lessThan($start)) {
                $unassessed[] = "{$title} has no usable UTC times.";

                continue;
            }

            if ($type === ScheduleEventType::Layover) {
                $layovers[] = [$start, $end];

                continue;
            }

            if ($type === ScheduleEventType::Off) {
                continue;
            }

            $activity = $this->activity($event, $type, $title, $start, $end, $conflicts);

            if ($type === ScheduleEventType::OneInSeven) {
                $oneInSevenRests[] = $activity;
            } elseif ($type === ScheduleEventType::Unknown || DutyPeriod::minutesBetween($start, $end) > self::MAX_PLAUSIBLE_EVENT_MINUTES) {
                $unassessed[] = "{$title} on {$start->format('M j')} could not be read as a single duty.";
            } else {
                $activities[] = $activity;
            }

            if (preg_match('/^R\d+$/', $code = (string) data_get($event, 'metadata.activity_code')) === 1
                && DutyEventType::fromValue($code) === null) {
                $unassessed[] = "Reserve code {$code} on {$start->format('M j')} is not recognized. It counts as duty, but its own limits were not checked.";
            }
        }

        $domesticStations = $this->domesticStations($activities);
        $timeline = new DutyTimeline([], $oneInSevenRests, $domesticStations, array_values(array_unique($unassessed)), filled(data_get($parsed, 'trip.trip_number')));

        return new DutyTimeline($this->periods($activities, $layovers, $timeline), $oneInSevenRests, $domesticStations, $timeline->unassessed, $timeline->isSingleTrip);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, true>  $conflicts
     */
    private function activity(array $event, ScheduleEventType $type, string $title, CarbonImmutable $start, CarbonImmutable $end, array $conflicts): DutyActivity
    {
        $metadata = is_array($event['metadata'] ?? null) ? $event['metadata'] : [];
        $dutyType = $type === ScheduleEventType::Flight ? DutyEventType::FlightDuty : DutyEventType::fromEvent($event);
        $isFlight = ScheduleEventType::isFlightEvent($event);
        $report = $this->utc($metadata[MetadataKey::ReportUtc->value] ?? null);
        $release = $this->utc($metadata[MetadataKey::ReleaseUtc->value] ?? null);
        $dutyId = $report !== null && $release !== null ? $report->getTimestamp().'|'.$release->getTimestamp() : null;

        if ($isFlight && $report === null && $release === null && ($localDuty = $this->flightDutyEvent->buildFromFlight($event)) !== null) {
            $report = $this->utc($localDuty['start']);
            $release = $this->utc($localDuty['end']);
            $dutyId = $metadata[MetadataKey::DutyLocalStart->value].'|'.$metadata[MetadataKey::DutyLocalEnd->value];
        }

        $crew = array_filter(is_array($metadata['crew'] ?? null) ? $metadata['crew'] : [], is_array(...));

        return new DutyActivity(
            key: ScheduleEventKey::for($event),
            title: $title,
            start: $start,
            end: $end,
            dutyType: $dutyType,
            isOperatingFlight: $isFlight && $dutyType !== DutyEventType::Deadhead,
            isDeadheadFlight: $isFlight && $dutyType === DutyEventType::Deadhead,
            stations: $this->stations($metadata),
            report: $report !== null && $report->lessThanOrEqualTo($start) ? $report : null,
            release: $release !== null && $release->greaterThanOrEqualTo($end) ? $release : null,
            dutyId: $dutyId,
            tripId: $this->string($metadata[MetadataKey::TripId->value] ?? null),
            operatingCrewCount: is_numeric($metadata[MetadataKey::OperatingCrewCount->value] ?? null) ? (int) $metadata[MetadataKey::OperatingCrewCount->value] : null,
            captainCount: $crew === [] ? null : count(array_filter($crew, static fn (array $member): bool => in_array(
                CrewPosition::tryFrom((string) ($member['role'] ?? '')),
                [CrewPosition::Captain, CrewPosition::CaptainPilot, CrewPosition::CaptainLong, CrewPosition::PilotInCommand, CrewPosition::AdditionalCaptain],
                true,
            ))),
            hasConflictingSources: array_any(
                is_array($metadata['source_observations'] ?? null) ? $metadata['source_observations'] : [],
                static fn (array $observation): bool => isset($conflicts[$observation['source_id'].':'.$observation['event_index']]),
            ),
        );
    }

    /**
     * @param  list<DutyActivity>  $activities
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $layovers
     * @return list<DutyPeriod>
     */
    private function periods(array $activities, array $layovers, DutyTimeline $timeline): array
    {
        usort($activities, static fn (DutyActivity $left, DutyActivity $right): int => [$left->start->getTimestamp(), $left->end->getTimestamp()] <=> [$right->start->getTimestamp(), $right->end->getTimestamp()]);
        $groups = [];

        foreach ($activities as $activity) {
            $group = $groups === [] ? null : array_key_last($groups);

            if ($group === null) {
                $groups[] = ['activities' => [$activity], 'rested' => false, 'inferred' => false];

                continue;
            }

            $last = $this->latest($groups[$group]['activities']);
            $gap = DutyPeriod::minutesBetween($last->onDutyUntil(), $activity->onDutyFrom());
            $hasRestEvidence = $last->release !== null || $activity->report !== null || ! $last->isFlight() || ! $activity->isFlight()
                || array_any($layovers, static fn (array $layover): bool => $layover[0]->lessThan($activity->start) && $layover[1]->greaterThan($last->end));
            $isSameDuty = $last->dutyId !== null && $last->dutyId === $activity->dutyId;
            $isLongCall = in_array($last->dutyType, [DutyEventType::ReserveR3, DutyEventType::ReserveR4], true);
            $continues = $isSameDuty || $gap < 0 || (! $isLongCall
                && ($gap <= self::MAX_CONNECTION_MINUTES || (! $hasRestEvidence && $gap < self::MAX_UNDOCUMENTED_SIT_MINUTES)));

            if ($continues) {
                $groups[$group]['activities'][] = $activity;
                $groups[$group]['inferred'] = $groups[$group]['inferred'] || (! $isSameDuty && $gap > self::MAX_CONNECTION_MINUTES);
            } else {
                $groups[] = ['activities' => [$activity], 'rested' => $hasRestEvidence, 'inferred' => false];
            }
        }

        return array_map(function (array $group) use ($timeline): DutyPeriod {
            $first = $group['activities'][0];
            $last = $this->latest($group['activities']);
            $reportOffset = $timeline->isDomestic($first->stations) === false ? self::INTERNATIONAL_REPORT_MINUTES : self::DOMESTIC_REPORT_MINUTES;

            return new DutyPeriod(
                activities: $group['activities'],
                start: $first->report ?? ($first->isFlight() ? $first->start->subMinutes($reportOffset) : $first->start),
                end: $last->estimatedRelease(),
                knownStart: $first->onDutyFrom(),
                knownEnd: $last->onDutyUntil(),
                hasRestEvidenceBefore: $group['rested'],
                isGroupingInferred: $group['inferred'],
            );
        }, $groups);
    }

    /** @param non-empty-list<DutyActivity> $activities */
    private function latest(array $activities): DutyActivity
    {
        return array_reduce(
            $activities,
            static fn (DutyActivity $latest, DutyActivity $activity): DutyActivity => $activity->end->greaterThanOrEqualTo($latest->end) ? $activity : $latest,
            $activities[0],
        );
    }

    /**
     * Airports in the contiguous 48 states and DC have ICAO codes that begin with K.
     * Alaska, Hawaii and the territories do not, which matches the contract definition of domestic.
     *
     * @param  list<DutyActivity>  $activities
     * @return array<string, bool>
     */
    private function domesticStations(array $activities): array
    {
        $stations = array_unique(array_merge([], ...array_map(static fn (DutyActivity $activity): array => $activity->stations, $activities)));
        $domestic = [];

        foreach ($this->airportResolver->resolveMany($stations) as $code => $resolution) {
            $icao = strtoupper($resolution->airport->icao ?? '');

            if (strlen($icao) === 4) {
                $domestic[$code] = $icao[0] === 'K';
            }
        }

        return $domestic;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return list<string>
     */
    private function stations(array $metadata): array
    {
        $stations = array_filter([
            $this->string($metadata[MetadataKey::Origin->value] ?? null) ?? $this->string($metadata[MetadataKey::Station->value] ?? null),
            $this->string($metadata[MetadataKey::Destination->value] ?? null),
        ]);

        return array_values(array_unique(array_map(strtoupper(...), $stations)));
    }

    /**
     * @param  list<array<string, mixed>>  $conflicts
     * @return array<string, true>
     */
    private function conflictingObservations(array $conflicts): array
    {
        $keys = [];

        foreach ($conflicts as $conflict) {
            foreach (($conflict['kind'] ?? null) === 'event' ? $conflict['observations'] : [] as $observation) {
                $keys[$observation['source_id'].':'.$observation['event_index']] = true;
            }
        }

        return $keys;
    }

    private function utc(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->setTimezone('UTC');
        } catch (InvalidFormatException) {
            return null;
        }
    }

    private function string(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
