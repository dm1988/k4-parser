<?php

namespace App\Services\CrewBids;

use App\Models\BidPackage;
use App\Models\CrewBidSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** @phpstan-import-type Prediction from PredictCrewBidLines */
class BidPredictionHistory
{
    /** @param array<string,mixed> $next */
    public function archive(CrewBidSnapshot $snapshot, array $next): void
    {
        if (! $snapshot->exists || ($snapshot->portal_revision === $next['portal_revision'] && $snapshot->portal_package_id === $next['portal_package_id'] && $snapshot->bidders == $next['bidders'])) {
            return;
        }
        DB::table('crew_bid_history')->insert([
            'snapshot_id' => $snapshot->id, 'retrieved_at' => $snapshot->retrieved_at,
            'payload' => Crypt::encrypt(['package' => $snapshot->portal_package_id, 'revision' => $snapshot->portal_revision, 'bidders' => $snapshot->bidders]),
        ]);
    }

    /**
     * @param  Prediction  $result
     * @return list<string>
     */
    public function record(User $user, BidPackage $package, CrewBidSnapshot $snapshot, string $employee, string $source, array $result): array
    {
        $scope = ['user_id' => $user->id, 'bid_package_id' => $package->id, 'seat' => $snapshot->seat];
        $query = DB::table('bid_projection_history')->where($scope)->where('created_at', '>=', now()->subDays(90))->orderByDesc('id');
        $last = $query->first();
        $previous = $last ? Crypt::decrypt($last->payload) : null;
        if (($previous['employee'] ?? null) !== $employee) {
            $previous = null;
        }
        $senior = [];
        $bidders = $snapshot->bidders;
        foreach ($bidders as $id => $bidder) {
            if ($bidder['seniority'] < $bidders[$employee]['seniority'] && $bidder['numbers'] !== []) {
                $senior[$id] = $bidder['numbers'];
            }
        }
        $holds = [];
        $capacities = [];
        foreach ($result['lines'] as $line => $projection) {
            $capacities[$line] = $projection['capacity'];
            foreach ($projection['occupants'] as $person) {
                $holds[$person['id']] = $line;
            }
        }
        $state = ['employee' => $employee, 'source' => $source, 'revision' => $snapshot->portal_revision, 'portal' => $snapshot->portal_package_id,
            'seniority' => array_map(static fn (array $person): int => $person['seniority'], $result['employees']),
            'order' => $result['order'], 'basis' => $result['basis'], 'hold' => $result['likely'], 'senior' => $senior, 'holds' => $holds, 'capacities' => $capacities];
        if ($previous !== null && $previous['state'] == $state) {
            return $previous['changes'];
        }
        $changes = [];
        if ($previous !== null) {
            $old = $previous['state'];
            if ($old['hold'] !== $state['hold']) {
                $changes[] = ($old['hold'] ?? 'No hold').' → '.($state['hold'] ?? 'No hold');
            }
            if ($old['order'] !== $state['order'] || $old['basis'] !== $state['basis']) {
                $changes[] = 'Your order or its source changed';
            }
            if ($old['source'] !== $source) {
                $changes[] = 'Seniority list changed';
            }
            if ($old['revision'] !== $state['revision'] || $old['portal'] !== $state['portal'] || $old['capacities'] !== $capacities) {
                $changes[] = 'Package or capacity changed';
            }
            $new = count(array_diff_key($senior, $old['senior']));
            $removed = count(array_diff_key($old['senior'], $senior));
            $revised = $displaced = 0;
            foreach (array_intersect_key($senior, $old['senior']) as $id => $choices) {
                if ($choices !== $old['senior'][$id]) {
                    $revised++;
                } elseif (($old['holds'][$id] ?? null) !== ($holds[$id] ?? null)) {
                    $displaced++;
                }
            }
            if ($new || $removed || $revised || $displaced) {
                $changes[] = "Senior bids · $new new, $revised revised, $removed removed";
                if ($displaced) {
                    $changes[] = "$displaced senior allocations changed with unchanged bids";
                }
            }
        }
        DB::table('bid_projection_history')->insert($scope + ['created_at' => now(), 'payload' => Crypt::encrypt([
            'employee' => $employee, 'state' => $state, 'checked_at' => $result['checked_at'], 'changes' => $changes,
        ])]);

        return $changes;
    }

    public function prune(): void
    {
        DB::table('crew_bid_history')->where('retrieved_at', '<', now()->subDays(90))->delete();
        DB::table('bid_projection_history')->where('created_at', '<', now()->subDays(90))->delete();
    }
}
