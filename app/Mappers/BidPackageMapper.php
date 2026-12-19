<?php

namespace App\Mappers;

use App\DTOs\BidPackageDraftPreview;
use App\DTOs\BidPackageSummary;
use App\Models\BidPackage;

final class BidPackageMapper
{
    public function summary(BidPackage $package): BidPackageSummary
    {
        return new BidPackageSummary(
            id: $package->id,
            period: $package->period,
            fleet: $package->fleet,
            sourceRevision: $package->source_revision,
            isArchived: $package->archived_at !== null,
        );
    }

    /**
     * @param  iterable<BidPackage>  $packages
     * @return list<BidPackageSummary>
     */
    public function summaries(iterable $packages): array
    {
        $summaries = [];

        foreach ($packages as $package) {
            $summaries[] = $this->summary($package);
        }

        return $summaries;
    }

    public function draftPreview(BidPackage $package): BidPackageDraftPreview
    {
        return new BidPackageDraftPreview(
            package: $this->summary($package),
            lineCount: count($package->payload['lines'] ?? []),
            tripCount: count($package->payload['trips'] ?? []),
            coverage: $this->coverage($package),
        );
    }

    /**
     * @return array<string, bool>
     */
    public function coverage(BidPackage $package): array
    {
        return array_map(static fn (mixed $present): bool => (bool) $present, $package->payload['coverage'] ?? []);
    }
}
