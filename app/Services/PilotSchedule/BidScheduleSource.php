<?php

namespace App\Services\PilotSchedule;

use App\DTOs\ScheduleImportSource;
use App\DTOs\ScheduleObservationData;
use App\DTOs\ScheduleRemovalScope;
use App\Enums\DutyEventType;
use App\Enums\FlightParticipation;
use App\Enums\ImportCompleteness;
use App\Enums\ScheduleActivityKind;
use App\Enums\ScheduleSourceKind;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Models\User;
use App\Services\CrewBids\AwardedBidSchedule;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Adapts a selected bid line or a verified award to schedule observations through the
 * existing award calendar mapping, so trips, legs, duties, and reserve days keep the same
 * occurrence identities and calendar UIDs as the Crew Bids exports.
 */
class BidScheduleSource
{
    public const PARSER_VERSION = 'k4-bids-line-v1';

    public function __construct(private AwardedBidSchedule $schedule) {}

    public function forLine(User $user, BidPackage $package, string $lineId): ScheduleImportSource
    {
        abort_unless($this->schedule->packageIsAvailableTo($package, $user), 404);
        $line = $package->payload['lines'][$lineId] ?? null;
        abort_unless(is_array($line) && ($line['id'] ?? null) === $lineId, 404);

        return $this->source(
            kind: ScheduleSourceKind::BidLine,
            package: $package,
            line: $line,
            sourceKey: hash('sha256', implode('|', ['bid_line', $package->id, $package->fingerprint, $lineId])),
            label: $package->period.' · B'.$package->fleet.' · '.$lineId.' selected line',
        );
    }

    /**
     * A durable verified award requires the pilot's verified employee identity. A session-only
     * lookup can still be saved as a selected line.
     */
    public function forAward(User $user, BidAwardReport $report): ScheduleImportSource
    {
        $package = $report->package;
        abort_unless($package !== null && $this->schedule->packageIsAvailableTo($package, $user), 404);
        abort_unless($report->period === $package->period && $report->fleet === $package->fleet, 404);
        $employee = $user->crew_bid_employee_number;

        if ($employee === null || $user->crew_bid_employee_verified_at === null) {
            throw ValidationException::withMessages(['award' => 'Verify your employee number in Profile before saving an award as verified.']);
        }

        $award = $report->awards[$employee] ?? null;
        $lines = $award === null ? [] : $this->schedule->awardedLines($package, (string) $award['line']);

        if (count($lines) !== 1) {
            throw ValidationException::withMessages(['award' => 'Your award cannot be uniquely matched to a line in this package.']);
        }

        $line = reset($lines);

        return $this->source(
            kind: ScheduleSourceKind::VerifiedAward,
            package: $package,
            line: $line,
            sourceKey: hash('sha256', implode('|', ['verified_award', $report->id, $report->fingerprint, $employee])),
            label: $package->period.' · B'.$package->fleet.' · '.$line['id'].' verified award',
            report: $report,
        );
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function source(ScheduleSourceKind $kind, BidPackage $package, array $line, string $sourceKey, string $label, ?BidAwardReport $report = null): ScheduleImportSource
    {
        $built = $this->schedule->lineSchedule($package, $line);
        $observations = [];

        foreach ($built['entries'] as $entry) {
            $observations[] = $this->observation($package, $entry['event'], $entry['occurrence']);
        }

        $dates = array_map(static fn (ScheduleObservationData $observation): string => $observation->serviceDate, $observations);
        sort($dates);

        return new ScheduleImportSource(
            kind: $kind,
            sourceKey: $sourceKey,
            label: $label,
            parserVersion: self::PARSER_VERSION,
            completeness: $built['warnings'] === [] ? ImportCompleteness::Complete : ImportCompleteness::Partial,
            observations: $observations,
            receivedAt: CarbonImmutable::instance($report->created_at ?? $package->published_at ?? now()),
            removalScope: ScheduleRemovalScope::proposalsFromPackage($package->id),
            warnings: $built['warnings'],
            coverageStartsOn: $dates[0] ?? null,
            coverageEndsOn: $dates === [] ? null : end($dates),
            bidPackageId: $package->id,
            bidAwardReportId: $report?->id,
            sourceRevision: trim($package->source_revision.' · '.$line['id']),
        );
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array{kind: string, trip: ?string, index: ?int, date: ?string}  $occurrence
     */
    private function observation(BidPackage $package, array $event, array $occurrence): ScheduleObservationData
    {
        $metadata = $event['metadata'];
        $start = CarbonImmutable::parse($event['start'])->utc();
        $end = CarbonImmutable::parse($event['end'])->utc();
        $tripRef = $occurrence['trip'] === null ? null : 'bids:'.$package->period.':'.$package->fleet.':'.$occurrence['trip'];
        $common = [
            'title' => (string) $event['title'],
            'serviceDate' => (string) ($occurrence['date'] ?? $start->format('Y-m-d')),
            'tripRef' => $tripRef,
            'pairingCode' => $occurrence['trip'],
            'sourcePeriod' => $package->period,
            'calendarUid' => (string) $metadata['event_uid'],
        ];

        if ($occurrence['kind'] === 'leg') {
            $ground = $metadata['flight_number'] === null;

            return new ScheduleObservationData(
                ...$common,
                occurrenceKey: 'trip:'.$occurrence['trip'].':leg:'.$occurrence['index'],
                subject: ScheduleObservationData::SUBJECT_LEG,
                startsAt: $start,
                endsAt: $end,
                legSequence: $occurrence['index'],
                flight: FlightDesignator::parse($metadata['flight_number']),
                origin: strtoupper((string) $metadata['origin']),
                destination: strtoupper((string) $metadata['destination']),
                participation: match (true) {
                    $ground => FlightParticipation::GroundTransfer,
                    ($metadata['duty_type'] ?? null) === DutyEventType::Deadhead->value => FlightParticipation::Deadhead,
                    default => FlightParticipation::Operating,
                },
                blockMinutes: ScheduleObservationNormalizer::minutes($metadata['block_time'] ?? null),
            );
        }

        if ($occurrence['kind'] === 'reserve') {
            return new ScheduleObservationData(
                ...$common,
                occurrenceKey: 'reserve:'.$occurrence['date'],
                subject: ScheduleObservationData::SUBJECT_ACTIVITY,
                allDay: true,
                activityKind: ScheduleActivityKind::Reserve,
            );
        }

        return new ScheduleObservationData(
            ...$common,
            occurrenceKey: 'trip:'.$occurrence['trip'].':duty:'.$occurrence['index'],
            subject: ScheduleObservationData::SUBJECT_ACTIVITY,
            startsAt: $start,
            endsAt: $end,
            activityKind: ScheduleActivityKind::FlightDuty,
        );
    }
}
