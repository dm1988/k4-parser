<?php

namespace App\View\Models;

use Carbon\CarbonImmutable;

final readonly class SubmittedBidComparisonViewModel
{
    /** @param list<array{label: string, local_rank: ?int, submitted_rank: ?int, status: string, annotation: string}> $rows */
    public function __construct(
        public array $rows,
        public ?CarbonImmutable $checkedAt,
        public string $reason,
        public int $added,
        public int $removed,
        public bool $reordered,
        public bool $hasCheck,
    ) {}

    /**
     * @param  list<string>  $selections
     * @param  array<string, array{label: string, rank: int, annotation: string}>  $submitted  Submitted bids keyed by line ID, or by K4 line number when unmatched.
     * @param  array<string, array<string, mixed>>  $packageLines
     */
    public static function fromSubmitted(array $selections, array $submitted, array $packageLines, string $seat, ?CarbonImmutable $checkedAt, string $reason): self
    {
        $hasCheck = $submitted !== [];
        $localRanks = array_flip($selections);
        $rows = [];
        foreach (array_unique([...$selections, ...array_keys($submitted)]) as $id) {
            $localRank = isset($localRanks[$id]) ? $localRanks[$id] + 1 : null;
            $submittedRank = $submitted[$id]['rank'] ?? null;
            $annotation = $submitted[$id]['annotation'] ?? '';
            if (isset($localRanks[$id])) {
                $line = $packageLines[$id] ?? null;
                if ($line === null) {
                    $annotation = 'Missing from this package';
                } elseif ((int) ($line[$seat === 'CA' ? 'captains' : 'first_officers'] ?? 0) < 1) {
                    $annotation = 'Not eligible for this seat';
                }
            }
            $status = ! $hasCheck ? 'Not checked' : ($localRank === null ? 'Only in K4 submitted bids'
                : ($submittedRank === null ? 'Only in My bid list' : ($localRank === $submittedRank ? 'Same rank' : 'Moved')));
            $rows[] = ['label' => $submitted[$id]['label'] ?? $id, 'local_rank' => $localRank, 'submitted_rank' => $submittedRank, 'status' => $status, 'annotation' => $annotation];
        }
        $submittedIds = array_keys($submitted);
        $retainedBefore = array_values(array_intersect($submittedIds, $selections));
        $retainedAfter = array_values(array_intersect($selections, $submittedIds));

        return new self($rows, $checkedAt, $reason,
            $hasCheck ? count(array_diff($selections, $submittedIds)) : 0,
            $hasCheck ? count(array_diff($submittedIds, $selections)) : 0,
            $hasCheck && $retainedBefore !== $retainedAfter, $hasCheck);
    }
}
