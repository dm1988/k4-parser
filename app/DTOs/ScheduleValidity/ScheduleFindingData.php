<?php

namespace App\DTOs\ScheduleValidity;

use App\Enums\ScheduleFindingSeverity;
use App\Enums\ScheduleValidityRule;
use JsonSerializable;

/**
 * @phpstan-type EventReference array{key: string, title: string, start: string}
 * @phpstan-type DutySpan array{start: string, end: string}
 */
final readonly class ScheduleFindingData implements JsonSerializable
{
    /**
     * @param  string  $start  UTC start of the measured duty or rest interval
     * @param  string  $end  UTC end of the measured duty or rest interval
     * @param  list<EventReference>  $events
     * @param  list<DutySpan>  $duties  Known duty shown around the measured interval
     */
    public function __construct(
        public ScheduleFindingSeverity $severity,
        public ScheduleValidityRule $rule,
        public string $start,
        public string $end,
        public int $observedMinutes,
        public int $requiredMinutes,
        public string $explanation,
        public string $verify,
        public string $citation,
        public array $events,
        public array $duties,
        public string $windowStart,
        public string $windowEnd,
        public ?string $group = null,
    ) {}

    public function asCaution(string $reason): self
    {
        return new self(
            ScheduleFindingSeverity::Caution, $this->rule, $this->start, $this->end, $this->observedMinutes, $this->requiredMinutes,
            $this->explanation.' '.$reason, $this->verify, $this->citation, $this->events, $this->duties, $this->windowStart, $this->windowEnd, $this->group,
        );
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            severity: ScheduleFindingSeverity::from($data['severity']),
            rule: ScheduleValidityRule::from($data['rule']),
            start: $data['start'],
            end: $data['end'],
            observedMinutes: $data['observed_minutes'],
            requiredMinutes: $data['required_minutes'],
            explanation: $data['explanation'],
            verify: $data['verify'],
            citation: $data['citation'],
            events: $data['events'],
            duties: $data['duties'],
            windowStart: $data['window_start'],
            windowEnd: $data['window_end'],
            group: $data['group'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity->value,
            'rule' => $this->rule->value,
            'start' => $this->start,
            'end' => $this->end,
            'observed_minutes' => $this->observedMinutes,
            'required_minutes' => $this->requiredMinutes,
            'explanation' => $this->explanation,
            'verify' => $this->verify,
            'citation' => $this->citation,
            'events' => $this->events,
            'duties' => $this->duties,
            'window_start' => $this->windowStart,
            'window_end' => $this->windowEnd,
            'group' => $this->group,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
