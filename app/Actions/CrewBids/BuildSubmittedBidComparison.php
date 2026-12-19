<?php

namespace App\Actions\CrewBids;

use App\DTOs\SubmittedBidOrder;
use App\Models\BidPackage;
use App\Models\SubmittedBidSnapshot;
use App\Models\User;
use App\Services\CrewBids\StoreSubmittedBidSnapshot;
use App\View\Models\SubmittedBidComparisonViewModel;

class BuildSubmittedBidComparison
{
    public function __construct(private StoreSubmittedBidSnapshot $snapshots) {}

    /**
     * Compare My bid list with the latest K4 submitted bids check, falling back to a check of another
     * revision of the same month and fleet, and then to the legacy confirmed report.
     *
     * @param  list<string>  $selections
     */
    public function handle(User $user, BidPackage $package, string $seat, array $selections, SubmittedBidOrder $order): SubmittedBidComparisonViewModel
    {
        $snapshot = $this->snapshots->latest($user, $package, $seat);
        $historicalPackage = null;
        if ($snapshot === null && ! $order->available()) {
            $snapshot = SubmittedBidSnapshot::query()->where('user_id', $user->id)->where('seat', $seat)
                ->whereIn('bid_package_id', BidPackage::query()->where('period', $package->period)->where('fleet', $package->fleet)->select('id'))
                ->orderByDesc('started_at')->orderByDesc('id')->first();
            if ($snapshot !== null && $snapshot->bid_package_id !== $package->id) {
                $historicalPackage = BidPackage::query()->find($snapshot->bid_package_id);
            }
        }
        $evidence = $snapshot === null ? null : $this->snapshots->evidence($snapshot, $user, $historicalPackage ?? $package, $seat);
        $submitted = [];
        if ($evidence !== null) {
            $originalRows = $this->snapshots->map($historicalPackage ?? $package, $seat, $evidence['numbers']);
            foreach ($this->snapshots->map($package, $seat, $evidence['numbers']) as $index => $row) {
                if ($row['annotation'] === 'Missing from this package') {
                    $row['line_id'] = $originalRows[$index]['line_id'];
                }
                $key = $row['line_id'] ?? 'K4:'.$row['number'];
                $submitted[$key] = ['label' => $row['line_id'] ?? 'K4 line '.$row['number'], 'rank' => $row['rank'], 'annotation' => $row['annotation']];
            }
        } elseif ($snapshot === null && $order->available()) {
            foreach ($order->ranks as $id => $rank) {
                $submitted[$id] = ['label' => $id, 'rank' => $rank, 'annotation' => 'Legacy confirmed report'];
            }
        }

        return SubmittedBidComparisonViewModel::fromSubmitted(
            selections: $selections,
            submitted: $submitted,
            packageLines: $package->payload['lines'] ?? [],
            seat: $seat,
            checkedAt: $evidence !== null ? $snapshot->checked_at : $order->checkedAt,
            reason: $historicalPackage !== null ? 'The last K4 check belongs to a different package revision' : ($order->available() ? '' : $order->unavailableReason),
        );
    }
}
