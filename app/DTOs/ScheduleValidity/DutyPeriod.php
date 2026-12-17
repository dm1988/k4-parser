<?php

namespace App\DTOs\ScheduleValidity;

use App\Enums\DutyEventType;
use Carbon\CarbonImmutable;

/**
 * Activities worked without a rest period between them. The known span is the shortest duty
 * the source supports. The start and end add estimated report and release times when needed.
 */
final readonly class DutyPeriod
{
    /** @param non-empty-list<DutyActivity> $activities */
    public function __construct(
        public array $activities,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public CarbonImmutable $knownStart,
        public CarbonImmutable $knownEnd,
        public bool $hasRestEvidenceBefore = false,
        public bool $isGroupingInferred = false,
    ) {}

    public function minutes(): int
    {
        return self::minutesBetween($this->start, $this->end);
    }

    public function knownMinutes(): int
    {
        return self::minutesBetween($this->knownStart, $this->knownEnd);
    }

    public function hasConflictingSources(): bool
    {
        return array_any($this->activities, static fn (DutyActivity $activity): bool => $activity->hasConflictingSources);
    }

    /** @return list<DutyActivity> */
    public function operatingFlights(): array
    {
        return array_values(array_filter($this->activities, static fn (DutyActivity $activity): bool => $activity->isOperatingFlight));
    }

    public function hasFlight(): bool
    {
        return array_any($this->activities, static fn (DutyActivity $activity): bool => $activity->isFlight());
    }

    public function endsWithDeadhead(): bool
    {
        $flights = array_values(array_filter($this->activities, static fn (DutyActivity $activity): bool => $activity->isFlight()));

        return $flights !== [] && $flights[array_key_last($flights)]->isDeadheadFlight;
    }

    public function startsWithOperatingFlight(): bool
    {
        $flight = array_find($this->activities, static fn (DutyActivity $activity): bool => $activity->isFlight());

        return $flight->isOperatingFlight ?? false;
    }

    /** @return list<DutyEventType> */
    public function reserveTypes(): array
    {
        $types = [];

        foreach ($this->activities as $activity) {
            if ($activity->dutyType->isReserve()) {
                $types[$activity->dutyType->value] = $activity->dutyType;
            }
        }

        return array_values($types);
    }

    public function isReserveOnly(): bool
    {
        return array_all($this->activities, static fn (DutyActivity $activity): bool => $activity->dutyType->isReserve());
    }

    /** The smallest listed crew, or null when any operating leg has no usable crew list. */
    public function operatingCrewCount(): ?int
    {
        $counts = array_map(static fn (DutyActivity $flight): int => $flight->operatingCrewCount ?? 0, $this->operatingFlights());

        return $counts === [] || min($counts) < 2 ? null : min($counts);
    }

    /** @return list<string> */
    public function stations(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (DutyActivity $activity): array => $activity->stations, $this->activities))));
    }

    /** @return list<string> */
    public function tripIds(): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (DutyActivity $activity): ?string => $activity->tripId, $this->activities))));
    }

    /** @return list<array{key: string, title: string, start: string}> */
    public function eventReferences(): array
    {
        return array_map(static fn (DutyActivity $activity): array => [
            'key' => $activity->key,
            'title' => $activity->title,
            'start' => $activity->start->toIso8601String(),
        ], $this->activities);
    }

    public static function minutesBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
    }
}
