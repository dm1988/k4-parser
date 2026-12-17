<?php

namespace App\DTOs\ScheduleValidity;

use App\Enums\DutyEventType;
use Carbon\CarbonImmutable;

/** One scheduled activity that counts as duty, with the report and release times its source published. */
final readonly class DutyActivity
{
    private const int POST_FLIGHT_MINUTES = 30;

    /** @param list<string> $stations */
    public function __construct(
        public string $key,
        public string $title,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public DutyEventType $dutyType,
        public bool $isOperatingFlight = false,
        public bool $isDeadheadFlight = false,
        public array $stations = [],
        public ?CarbonImmutable $report = null,
        public ?CarbonImmutable $release = null,
        public ?string $dutyId = null,
        public ?string $tripId = null,
        public ?int $operatingCrewCount = null,
        public ?int $captainCount = null,
        public bool $hasConflictingSources = false,
    ) {}

    public function isFlight(): bool
    {
        return $this->isOperatingFlight || $this->isDeadheadFlight;
    }

    public function onDutyFrom(): CarbonImmutable
    {
        return $this->report ?? $this->start;
    }

    /** Operating duty cannot end before the contractual 30 minutes after block-in (§18.B.3). */
    public function onDutyUntil(): CarbonImmutable
    {
        return $this->release ?? ($this->isOperatingFlight ? $this->end->addMinutes(self::POST_FLIGHT_MINUTES) : $this->end);
    }

    public function estimatedRelease(): CarbonImmutable
    {
        return $this->release ?? ($this->isFlight() ? $this->end->addMinutes(self::POST_FLIGHT_MINUTES) : $this->end);
    }
}
