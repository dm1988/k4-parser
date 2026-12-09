<?php

namespace App\DTOs;

use App\Enums\LogbookEntryKind;
use App\Models\LogbookEntryRevision;
use App\Models\PilotFlightLeg;
use App\Services\PilotSchedule\ScheduleObservationNormalizer;
use App\ValueObjects\FlightDesignator;
use Carbon\CarbonImmutable;

/**
 * The identifying facts of one flight record, from a confirmed logbook revision, an import
 * row, or a schedule leg, in one shape for comparison. Times are UTC instants; a leg carries
 * its planned times and is marked `scheduled`, so they are never compared as actuals.
 */
final readonly class FlightRecord
{
    public function __construct(
        public ?LogbookEntryKind $kind,
        public ?string $flightDate,
        public ?string $carrier,
        public ?string $number,
        public ?string $suffix,
        public ?string $designator,
        public ?string $origin,
        public ?string $destination,
        public ?string $tail,
        public ?CarbonImmutable $outAt,
        public ?CarbonImmutable $inAt,
        public ?int $totalSeconds,
        public ?int $legId = null,
        public bool $scheduled = false,
    ) {}

    public static function fromRevision(LogbookEntryRevision $revision, ?int $legId = null): self
    {
        return new self(
            kind: $revision->kind,
            flightDate: $revision->flight_date->toDateString(),
            carrier: $revision->carrier,
            number: $revision->flight_number,
            suffix: $revision->flight_suffix,
            designator: $revision->flight_designator,
            origin: $revision->origin,
            destination: $revision->destination,
            tail: $revision->tail_number,
            outAt: $revision->out_at?->utc(),
            inAt: $revision->in_at?->utc(),
            totalSeconds: $revision->total_seconds,
            legId: $legId,
        );
    }

    /**
     * From an import row's normalized attributes, whose instants are stored as UTC strings.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function fromAttributes(array $attributes): self
    {
        $instant = static fn (mixed $value): ?CarbonImmutable => is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC') : null;
        $designator = is_string($attributes['flight_designator'] ?? null) ? $attributes['flight_designator'] : null;
        $parsed = FlightDesignator::parse($designator);

        return new self(
            kind: LogbookEntryKind::tryFrom((string) ($attributes['kind'] ?? '')),
            flightDate: is_string($attributes['flight_date'] ?? null) ? substr($attributes['flight_date'], 0, 10) : null,
            carrier: $attributes['carrier'] ?? $parsed?->carrier,
            number: $attributes['flight_number'] ?? $parsed?->number,
            suffix: $attributes['flight_suffix'] ?? $parsed?->suffix,
            designator: $designator,
            origin: ScheduleObservationNormalizer::airport($attributes['origin'] ?? null),
            destination: ScheduleObservationNormalizer::airport($attributes['destination'] ?? null),
            tail: ScheduleObservationNormalizer::tail($attributes['tail_number'] ?? null),
            outAt: $instant($attributes['out_at'] ?? null),
            inAt: $instant($attributes['in_at'] ?? null),
            totalSeconds: isset($attributes['total_seconds']) ? (int) $attributes['total_seconds'] : null,
        );
    }

    public static function fromLeg(PilotFlightLeg $leg): self
    {
        return new self(
            kind: null,
            flightDate: $leg->service_date->toDateString(),
            carrier: $leg->carrier,
            number: $leg->flight_number,
            suffix: $leg->flight_suffix,
            designator: $leg->flight_designator,
            origin: $leg->origin,
            destination: $leg->destination,
            tail: $leg->tail_number,
            outAt: $leg->scheduled_departure_at->utc(),
            inAt: $leg->scheduled_arrival_at?->utc(),
            totalSeconds: null,
            legId: $leg->id,
            scheduled: true,
        );
    }

    /** The UTC day the flight left the gate, or its recorded flight date without OUT. */
    public function departureDate(): ?string
    {
        return $this->outAt?->toDateString() ?? $this->flightDate;
    }

    public function hasInterval(): bool
    {
        return $this->outAt !== null && $this->inAt !== null && ! $this->inAt->lessThan($this->outAt);
    }

    public function routeLabel(): ?string
    {
        return $this->origin === null && $this->destination === null ? null : ($this->origin ?? '—').'–'.($this->destination ?? '—');
    }
}
