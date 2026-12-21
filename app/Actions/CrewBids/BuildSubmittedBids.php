<?php

namespace App\Actions\CrewBids;

use App\DTOs\SubmittedBidOrder;
use App\Models\BidPackage;
use App\Models\BidSubmission;
use App\Models\CrewBidSnapshot;
use App\Models\User;
use App\Services\CrewBids\StoreSubmittedBidSnapshot;
use App\View\Models\SubmittedBidsViewModel;

class BuildSubmittedBids
{
    public function __construct(private BuildSubmittedBidComparison $comparison, private StoreSubmittedBidSnapshot $snapshots) {}

    /** Show the user's newest known K4 order, from their own check or from the shared refresh for their verified employee number. */
    public function handle(User $user, BidPackage $package, string $seat, SubmittedBidOrder $order, ?CrewBidSnapshot $shared): SubmittedBidsViewModel
    {
        $personal = SubmittedBidsViewModel::fromComparison($this->comparison->handle($user, $package, $seat, [], $order));
        $employee = $user->crew_bid_employee_verified_at === null ? null : $user->crew_bid_employee_number;
        $bidder = $shared === null || $employee === null ? null : ($shared->bidders[$employee] ?? null);
        if ($bidder === null || ($personal->checkedAt !== null
            && ($shared->started_at === null || $personal->checkedAt->gte($shared->started_at)))) {
            return $personal;
        }

        $rows = [];
        foreach ($this->snapshots->map($package, $seat, $bidder['numbers']) as $index => $row) {
            $rows[] = ['rank' => $bidder['ranks'][$index] ?? $row['rank'], 'label' => $row['line_id'] ?? 'K4 line '.$row['number'], 'annotation' => $row['annotation']];
        }
        $attempt = BidSubmission::query()->find($this->snapshots->attemptId($user, $package, $seat));
        $attemptedSince = $attempt?->attempted_at !== null
            && ($shared->started_at === null || $attempt->attempted_at->gte($shared->started_at));

        return new SubmittedBidsViewModel($rows, $shared->retrieved_at, 'the shared bid refresh', $attemptedSince ? 'A later submission needs a fresh K4 check' : '');
    }
}
