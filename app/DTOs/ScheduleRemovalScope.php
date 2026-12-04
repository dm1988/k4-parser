<?php

namespace App\DTOs;

use Carbon\CarbonImmutable;

/**
 * The assignments a source is authoritative for. A selected line or award replaces the
 * proposals from the same bid package. A roster the pilot declares complete covers its
 * dates. A partial upload has no removal scope.
 */
final readonly class ScheduleRemovalScope
{
    private function __construct(
        public ?int $bidPackageId = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $until = null,
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public static function proposalsFromPackage(int $bidPackageId): self
    {
        return new self(bidPackageId: $bidPackageId);
    }

    public static function between(CarbonImmutable $from, CarbonImmutable $until): self
    {
        return new self(from: $from, until: $until);
    }

    public function isEmpty(): bool
    {
        return $this->bidPackageId === null && $this->from === null;
    }
}
