<?php

namespace App\DTOs;

use Carbon\CarbonImmutable;

/**
 * One planned time an import would move, in UTC. A null time is all day or not recorded.
 */
final readonly class ScheduleTimeChange
{
    /**
     * @param  bool  $isReport  Whether the pilot reports for duty at this time.
     * @param  string  $missing  How a null time reads.
     */
    public function __construct(
        public string $label,
        public ?CarbonImmutable $before,
        public ?CarbonImmutable $after,
        public bool $isReport = false,
        public string $missing = 'not recorded',
    ) {}

    /**
     * How the UTC date moves, or null when it stays the same.
     */
    public function dateShift(): ?string
    {
        if ($this->before === null || $this->after === null) {
            return null;
        }

        $days = (int) $this->before->utc()->startOfDay()->diffInDays($this->after->utc()->startOfDay());

        return match (true) {
            $days === 0 => null,
            $days === -1 => 'Moves to the previous day',
            $days === 1 => 'Moves to the next day',
            default => 'Moves '.abs($days).' days '.($days < 0 ? 'earlier' : 'later'),
        };
    }

    public function summary(): string
    {
        $time = fn (?CarbonImmutable $value): string => $value?->utc()->format('M j H:i') ?? $this->missing;

        return $this->label.' '.$time($this->before).' → '.$time($this->after).' UTC';
    }
}
