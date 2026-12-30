<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ExtractedEventDTO;
use App\DTOs\RosterPeriod;
use App\DTOs\ScheduleImportSource;
use App\DTOs\ScheduleObservationData;
use App\DTOs\ScheduleRemovalScope;
use App\Enums\CrewPosition;
use App\Enums\DutyEventType;
use App\Enums\FlightParticipation;
use App\Enums\ImportCompleteness;
use App\Enums\MetadataKey;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleEventType;
use App\Enums\ScheduleSourceKind;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Adapts the unfiltered events of a Schedule Extractor run to schedule observations. The
 * extractor's display filters never reach this adapter, so reconciliation sees every
 * observed assignment in the uploaded documents.
 */
class RosterScheduleSource
{
    public const PARSER_VERSION = 'jca-roster-v1';

    /**
     * A roster can only be complete for the period it states, or, when it states none clearly,
     * for the dates the pilot confirms. Anything else is partial and removes nothing.
     *
     * @param  array{events: list<mixed>, conflict_count?: int, failed_file_count: int, failed_files?: list<array{filename: string, error: string}>, files?: array<string, string>, document?: array{ranges?: list<string>, planning_months?: list<string>, created_at?: list<string>, missing_pages?: list<string>}, source: string, extract_request_id?: int, received_at: string}  $evidence
     */
    public function fromEvidence(array $evidence, bool $declaredComplete, ?string $confirmedFrom = null, ?string $confirmedUntil = null): ScheduleImportSource
    {
        $document = $evidence['document'] ?? [];
        $files = $evidence['files'] ?? [];
        $period = RosterPeriod::fromDocument($document);
        $sourceFiles = [];
        $observations = [];
        $warnings = [];
        $ordinals = [];
        $conflicts = $evidence['conflict_count'] ?? 0;
        if ($conflicts > 0) {
            $warnings[] = 'Uploaded sources disagree. Review conflicting times and assignments before relying on this schedule.';
        }

        $events = [];
        foreach ($evidence['events'] as $event) {
            $event = $event instanceof ExtractedEventDTO ? $event->toArray() : $event;
            $events[] = $event;
            foreach ($event['metadata']['schedule_duties'] ?? $event['meta']['schedule_duties'] ?? [] as $duty) {
                $events[] = is_array($duty) ? [...$duty, 'source_files' => $this->files($event, $files)] : $duty;
            }
        }

        foreach ($events as $event) {
            $observation = is_array($event) ? $this->observation($event) : null;

            if ($observation === null) {
                $warnings['unsupported'] = 'Some events have incomplete times or routes and were left out of this import.';

                continue;
            }

            if ($conflicts > 0) {
                $observation = new ScheduleObservationData(...[
                    ...get_object_vars($observation),
                    'details' => [...$observation->details, 'source_conflicts' => (string) $conflicts],
                ]);
            }

            $ordinals[$observation->occurrenceKey] = ($ordinals[$observation->occurrenceKey] ?? 0) + 1;

            if ($ordinals[$observation->occurrenceKey] > 1) {
                $observation = new ScheduleObservationData(...[...get_object_vars($observation), 'occurrenceKey' => $observation->occurrenceKey.'#'.$ordinals[$observation->occurrenceKey]]);
            }

            $observations[] = $observation;
            $sourceFiles[$observation->occurrenceKey] = $event['source_files'] ?? $this->files($event, $files);
        }

        usort($observations, static fn (ScheduleObservationData $left, ScheduleObservationData $right): int => [$left->interval()[0], $left->occurrenceKey] <=> [$right->interval()[0], $right->occurrenceKey]);
        if (($document['missing_pages'] ?? []) !== []) {
            $warnings['pages'] = 'Page '.implode(', ', $document['missing_pages']).' is missing from this file. Assignments it does not show are left as they are.';
        }

        [$coversFrom, $coversUntil] = $period->isStated() ? [$period->startsOn, $period->endsOn] : $this->confirmedDates($confirmedFrom, $confirmedUntil);
        $complete = $declaredComplete && $coversFrom !== null && $coversUntil !== null && $evidence['failed_file_count'] === 0 && $warnings === [];
        $from = $observations === [] ? null : min(array_map(static fn (ScheduleObservationData $observation): CarbonImmutable => $observation->interval()[0], $observations));
        $until = $observations === [] ? null : max(array_map(static fn (ScheduleObservationData $observation): CarbonImmutable => $observation->interval()[1], $observations));

        if ($evidence['failed_file_count'] > 0) {
            $warnings['failed'] = 'Some uploaded files could not be read. Assignments outside the readable files are left as they are.';

            foreach ($evidence['failed_files'] ?? [] as $failedFile) {
                $warnings[] = $failedFile['filename'].': '.$failedFile['error'];
            }
        }

        $assignmentDates = [$from?->format('Y-m-d'), $until?->subSecond()->format('Y-m-d')];
        $coverage = $complete ? [$coversFrom->format('Y-m-d'), $coversUntil->format('Y-m-d')] : $assignmentDates;
        $created = $document['created_at'] ?? [];

        return new ScheduleImportSource(
            kind: ScheduleSourceKind::Roster,
            sourceKey: $this->sourceKey($observations, $complete, $coverage === $assignmentDates ? null : $coverage),
            label: 'Roster · '.match ($evidence['source']) {
                'pdf' => 'PDF',
                'image' => 'screenshot',
                default => 'pasted text',
            }.$this->fileLabel($files, $evidence['failed_files'] ?? []),
            parserVersion: self::PARSER_VERSION,
            completeness: $complete ? ImportCompleteness::Complete : ImportCompleteness::Partial,
            observations: $observations,
            receivedAt: CarbonImmutable::parse($evidence['received_at'])->utc(),
            removalScope: $complete ? ScheduleRemovalScope::between($coversFrom, $coversUntil->addDay()) : ScheduleRemovalScope::none(),
            warnings: array_values($warnings),
            coverageStartsOn: $coverage[0],
            coverageEndsOn: $coverage[1],
            failedSourceCount: $evidence['failed_file_count'],
            extractRequestId: $evidence['extract_request_id'] ?? null,
            rosterPeriod: $period,
            assignmentsStartOn: $assignmentDates[0],
            assignmentsEndOn: $assignmentDates[1],
            sourceFiles: count($files) > 1 ? $sourceFiles : [],
            documentCreatedAt: count($created) === 1 ? CarbonImmutable::parse($created[0])->utc() : null,
        );
    }

    /**
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    private function confirmedDates(?string $from, ?string $until): array
    {
        if (! CarbonImmutable::hasFormat((string) $from, 'Y-m-d') || ! CarbonImmutable::hasFormat((string) $until, 'Y-m-d') || $from > $until) {
            return [null, null];
        }

        return [CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($until, 'UTC')];
    }

    /**
     * The uploaded files that show an event.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, string>  $files  Filenames keyed by the extraction's source ID.
     * @return list<string>
     */
    private function files(array $event, array $files): array
    {
        $sourceIds = array_column($event['metadata']['source_observations'] ?? [], 'source_id');

        return array_values(array_unique(array_values(array_intersect_key($files, array_flip($sourceIds)))));
    }

    /**
     * @param  array<string, string>  $files
     * @param  list<array{filename: string, error: string}>  $failedFiles
     */
    private function fileLabel(array $files, array $failedFiles): string
    {
        $names = array_values(array_unique([...array_values($files), ...array_column($failedFiles, 'filename')]));

        return $names === [] ? '' : ' · '.Str::limit($names[0], 100).(count($names) > 1 ? ' and '.(count($names) - 1).' more' : '');
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function observation(array $event): ?ScheduleObservationData
    {
        $metadata = is_array($event['metadata'] ?? null) ? $event['metadata'] : (is_array($event['meta'] ?? null) ? $event['meta'] : []);

        if (blank($event['start'] ?? null) || blank($event['end'] ?? null)) {
            return null;
        }

        try {
            $start = CarbonImmutable::parse((string) $event['start'])->utc();
            $end = CarbonImmutable::parse((string) $event['end'])->utc();
        } catch (Throwable) {
            return null;
        }

        if ($end < $start) {
            return null;
        }

        $metadata += array_intersect_key($event, array_flip(['aircraft', 'position', 'crew', 'crew_count', 'operating_crew_count', 'deadheading_crew_count', 'hotel', 'tail_number', 'flight_number']));
        $schedule = is_array($event['schedule'] ?? null) ? $event['schedule'] : [];
        foreach (['etdLocal' => 'leg_local_start', 'etaLocal' => 'leg_local_end', 'reportTimeLocal' => 'duty_local_start',
            'dutyEndLocal' => 'duty_local_end', 'blockDuration' => 'block_time', 'reportTimeUtc' => 'duty_utc_start',
            'dutyEndUtc' => 'duty_utc_end', 'slotTimesLocal' => 'slot_times_local', 'slotTimesUtc' => 'slot_times_utc'] as $field => $key) {
            $metadata[$key] ??= $schedule[$field] ?? null;
        }
        $allDay = ($metadata['all_day'] ?? false) === true;
        $title = trim((string) ($event['title'] ?? ''));
        $tripId = is_scalar($metadata['trip_id'] ?? null) && trim((string) $metadata['trip_id']) !== '' ? trim((string) $metadata['trip_id']) : null;

        $details = array_filter([
            'timezone' => $event['timezone'] ?? null,
            'report_utc' => $metadata[MetadataKey::RosterReportUtc->value] ?? null,
            'source_start' => $event['start'],
            'source_end' => $event['end'],
            'pilot_count' => $this->pilotCount($metadata['crew'] ?? []),
            'crew_count' => $metadata['crew_count'] ?? null,
            'operating_crew_count' => $metadata['operating_crew_count'] ?? null,
            'deadheading_crew_count' => $metadata['deadheading_crew_count'] ?? null,
        ], is_scalar(...));
        $details = array_map(strval(...), $details) + SavedEventCard::capture($metadata);

        if (ScheduleEventType::isFlightEvent($event)) {
            $origin = ScheduleObservationNormalizer::airport($metadata['origin'] ?? $event['origin'] ?? null);
            $destination = ScheduleObservationNormalizer::airport($metadata['destination'] ?? $event['destination'] ?? null);

            if ($origin === null || $destination === null || $end <= $start) {
                return null;
            }

            $designator = is_string($metadata['flight_number'] ?? null) ? $metadata['flight_number'] : null;
            $ground = $designator !== null && str_starts_with(strtoupper($designator), 'GT ');
            $flight = $ground ? null : FlightDesignator::parse($designator);

            return new ScheduleObservationData(
                occurrenceKey: 'leg:'.$start->format('Ymd\THi').':'.substr(hash('sha256', implode('|', [$flight?->display(), $origin, $destination])), 0, 12),
                subject: ScheduleObservationData::SUBJECT_LEG,
                title: $title,
                serviceDate: $start->format('Y-m-d'),
                startsAt: $start,
                endsAt: $end,
                tripRef: $tripId === null ? null : 'roster:'.$tripId,
                pairingCode: $tripId,
                sourcePeriod: $start->format('Y-m'),
                flight: $flight,
                details: $details,
                origin: $origin,
                destination: $destination,
                participation: match (true) {
                    $ground => FlightParticipation::GroundTransfer,
                    DutyEventType::fromEvent($event) === DutyEventType::Deadhead => FlightParticipation::Deadhead,
                    default => FlightParticipation::Operating,
                },
                tailNumber: ScheduleObservationNormalizer::tail($metadata['tail_number'] ?? null),
                blockMinutes: ScheduleObservationNormalizer::minutes($metadata['block_time'] ?? null),
            );
        }

        $kind = ScheduleActivityKind::fromEvent($event);
        $station = ScheduleObservationNormalizer::airport($metadata['station'] ?? $metadata['duty_station'] ?? null);
        $details = array_filter([
            ...$details,
            'tail_number' => ScheduleObservationNormalizer::tail($metadata['tail_number'] ?? null),
            'hotel' => is_string($metadata['hotel'] ?? null) ? $metadata['hotel'] : null,
            'activity_code' => is_string($metadata['activity_code'] ?? null) ? $metadata['activity_code'] : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return new ScheduleObservationData(
            occurrenceKey: $kind->value.':'.($allDay ? $start->format('Ymd') : $start->format('Ymd\THi')).':'.($station ?? '-'),
            subject: ScheduleObservationData::SUBJECT_ACTIVITY,
            title: $title !== '' ? $title : $kind->label(),
            serviceDate: $start->format('Y-m-d'),
            startsAt: $allDay ? null : $start,
            endsAt: $allDay ? null : $end,
            allDay: $allDay,
            tripRef: $tripId === null ? null : 'roster:'.$tripId,
            pairingCode: $tripId,
            sourcePeriod: $start->format('Y-m'),
            activityKind: $kind,
            station: $station,
            details: $details,
        );
    }

    private function pilotCount(mixed $crew): ?int
    {
        if (! is_array($crew)) {
            return null;
        }
        $count = 0;
        foreach ($crew as $member) {
            if (! empty($member['deadheading'])) {
                continue;
            }
            $role = CrewPosition::tryFrom((string) ($member['role'] ?? ''));
            if (! $role || in_array($role, [CrewPosition::AugmentedCrew, CrewPosition::AdditionalCrewMember], true)) {
                return null;
            }
            if (in_array($role, [CrewPosition::Captain, CrewPosition::CaptainPilot, CrewPosition::CaptainLong,
                CrewPosition::PilotInCommand, CrewPosition::SecondInCommand, CrewPosition::AdditionalCaptain,
                CrewPosition::InternationalReliefPilot, CrewPosition::FirstOfficer, CrewPosition::AugmentedFirstOfficer,
                CrewPosition::AircraftCommander], true)) {
                $count++;
            }
        }

        return $count >= 2 ? $count : null;
    }

    /**
     * Identical observations under the same completeness declaration replay to one import. A
     * declared coverage other than the assignments' own dates is a different declaration.
     *
     * @param  list<ScheduleObservationData>  $observations
     * @param  array{0: ?string, 1: ?string}|null  $coverage
     */
    private function sourceKey(array $observations, bool $complete, ?array $coverage): string
    {
        $canonical = array_map(static fn (ScheduleObservationData $observation): array => [$observation->occurrenceKey, $observation->toArray()], $observations);

        return hash('sha256', json_encode(['roster', $complete ? 'complete' : 'partial', $canonical, ...($coverage === null ? [] : [$coverage])], JSON_THROW_ON_ERROR));
    }
}
