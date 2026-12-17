<?php

namespace App\DTOs\ScheduleValidity;

use JsonSerializable;

final readonly class ScheduleValidityData implements JsonSerializable
{
    /** Increase when a rule or the stored shape changes, so cached results read as unevaluated. */
    public const int VERSION = 1;

    /**
     * @param  list<ScheduleFindingData>  $findings
     * @param  list<string>  $gaps  Evidence this upload does not contain
     */
    public function __construct(
        public array $findings,
        public array $gaps,
        public int $dutyPeriodCount,
        public ?string $coverageStart = null,
        public ?string $coverageEnd = null,
    ) {}

    /** Older or unreadable assessments return null and must be treated as unevaluated. */
    public static function fromStored(mixed $data): ?self
    {
        if (! is_array($data) || ($data['version'] ?? null) !== self::VERSION) {
            return null;
        }

        return new self(
            findings: array_map(ScheduleFindingData::fromArray(...), $data['findings']),
            gaps: $data['gaps'],
            dutyPeriodCount: $data['duty_period_count'],
            coverageStart: $data['coverage_start'],
            coverageEnd: $data['coverage_end'],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'findings' => array_map(static fn (ScheduleFindingData $finding): array => $finding->toArray(), $this->findings),
            'gaps' => $this->gaps,
            'duty_period_count' => $this->dutyPeriodCount,
            'coverage_start' => $this->coverageStart,
            'coverage_end' => $this->coverageEnd,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
