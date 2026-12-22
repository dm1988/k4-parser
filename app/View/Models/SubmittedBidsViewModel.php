<?php

namespace App\View\Models;

use Carbon\CarbonImmutable;

final readonly class SubmittedBidsViewModel
{
    /** @param list<array{rank: int, label: string, annotation: string}> $rows */
    public function __construct(
        public array $rows,
        public ?CarbonImmutable $checkedAt,
        public string $source,
        public string $warning,
    ) {}

    public static function fromComparison(SubmittedBidComparisonViewModel $comparison): self
    {
        $rows = [];
        foreach ($comparison->rows as $row) {
            if ($row['submitted_rank'] !== null) {
                $rows[] = ['rank' => $row['submitted_rank'], 'label' => $row['label'], 'annotation' => $row['annotation']];
            }
        }

        return new self($rows, $comparison->hasCheck ? $comparison->checkedAt : null, 'your K4 check', $comparison->hasCheck ? $comparison->reason : '');
    }
}
