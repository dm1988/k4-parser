<?php

namespace App\DTOs;

use App\Enums\FlightParticipation;
use App\Enums\ScheduleActivityKind;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;

/**
 * One normalized occurrence parsed from a bid line, award, or roster, before reconciliation.
 * Leg observations carry flight identity; activity observations carry a kind and station.
 */
final readonly class ScheduleObservationData
{
    public const SUBJECT_LEG = 'leg';

    public const SUBJECT_ACTIVITY = 'activity';

    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $occurrenceKey,
        public string $subject,
        public string $title,
        public string $serviceDate,
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
        public bool $allDay = false,
        public ?string $tripRef = null,
        public ?string $pairingCode = null,
        public ?string $sourcePeriod = null,
        public ?int $legSequence = null,
        public ?FlightDesignator $flight = null,
        public ?string $origin = null,
        public ?string $destination = null,
        public ?FlightParticipation $participation = null,
        public ?string $tailNumber = null,
        public ?int $blockMinutes = null,
        public ?ScheduleActivityKind $activityKind = null,
        public ?string $station = null,
        public ?string $calendarUid = null,
        public array $details = [],
    ) {}

    public function isLeg(): bool
    {
        return $this->subject === self::SUBJECT_LEG;
    }

    /**
     * The interval this observation occupies. All-day assignments span their UTC date.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function interval(): array
    {
        if ($this->allDay || $this->startsAt === null) {
            $day = CarbonImmutable::parse($this->serviceDate, 'UTC');

            return [$day, $day->addDay()];
        }

        return [$this->startsAt, $this->endsAt ?? $this->startsAt];
    }

    public function label(): string
    {
        if ($this->isLeg()) {
            return trim(($this->flight?->display() ?? ($this->participation === FlightParticipation::GroundTransfer ? 'Ground transfer' : 'Flight')).' '.$this->origin.'–'.$this->destination);
        }

        return $this->title;
    }

    /**
     * The printed report time of a flight, when the roster shows one.
     */
    public function reportsAt(): ?CarbonImmutable
    {
        $report = $this->details['report_utc'] ?? null;

        return is_string($report) ? CarbonImmutable::parse($report)->utc() : null;
    }

    /**
     * The label with the planned UTC start, or the date of an all-day assignment.
     */
    public function labelWithTime(): string
    {
        return $this->label().' · '.($this->allDay || $this->startsAt === null
            ? CarbonImmutable::parse($this->serviceDate, 'UTC')->format('M j').' all day'
            : $this->startsAt->utc()->format('M j H:i').'Z');
    }

    /**
     * The immutable payload stored with the observation.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'subject' => $this->subject,
            'title' => $this->title,
            'service_date' => $this->serviceDate,
            'starts_at' => $this->startsAt?->toIso8601String(),
            'ends_at' => $this->endsAt?->toIso8601String(),
            'all_day' => $this->allDay,
            'trip_ref' => $this->tripRef,
            'pairing_code' => $this->pairingCode,
            'source_period' => $this->sourcePeriod,
            'leg_sequence' => $this->legSequence,
            'flight' => $this->flight?->original,
            'origin' => $this->origin,
            'destination' => $this->destination,
            'participation' => $this->participation?->value,
            'tail_number' => $this->tailNumber,
            'block_minutes' => $this->blockMinutes,
            'activity_kind' => $this->activityKind?->value,
            'station' => $this->station,
            'calendar_uid' => $this->calendarUid,
            'details' => $this->details,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(string $occurrenceKey, array $payload): self
    {
        $time = static fn (mixed $value): ?CarbonImmutable => is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc() : null;

        return new self(
            occurrenceKey: $occurrenceKey,
            subject: (string) ($payload['subject'] ?? self::SUBJECT_ACTIVITY),
            title: (string) ($payload['title'] ?? ''),
            serviceDate: (string) ($payload['service_date'] ?? ''),
            startsAt: $time($payload['starts_at'] ?? null),
            endsAt: $time($payload['ends_at'] ?? null),
            allDay: (bool) ($payload['all_day'] ?? false),
            tripRef: $payload['trip_ref'] ?? null,
            pairingCode: $payload['pairing_code'] ?? null,
            sourcePeriod: $payload['source_period'] ?? null,
            legSequence: isset($payload['leg_sequence']) ? (int) $payload['leg_sequence'] : null,
            flight: FlightDesignator::parse($payload['flight'] ?? null),
            origin: $payload['origin'] ?? null,
            destination: $payload['destination'] ?? null,
            participation: FlightParticipation::tryFrom((string) ($payload['participation'] ?? '')),
            tailNumber: $payload['tail_number'] ?? null,
            blockMinutes: isset($payload['block_minutes']) ? (int) $payload['block_minutes'] : null,
            activityKind: ScheduleActivityKind::tryFrom((string) ($payload['activity_kind'] ?? '')),
            station: $payload['station'] ?? null,
            calendarUid: $payload['calendar_uid'] ?? null,
            details: is_array($payload['details'] ?? null) ? $payload['details'] : [],
        );
    }
}
