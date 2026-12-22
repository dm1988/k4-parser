<?php

namespace App\View\Models;

use App\DTOs\BidPackageSummary;
use Carbon\CarbonImmutable;

final class CrewBidContextOptions
{
    /**
     * Options for the K4 Bids package and awards selector. The revision or report number is added only
     * where a month has more than one, because the month alone identifies the rest.
     *
     * @param  list<BidPackageSummary>  $packages
     * @param  array<int, string>  $awardReportPeriods  Each award report's period, keyed by report ID, in display order.
     * @return array<string, array<int|string, string>>
     */
    public static function groups(array $packages, array $awardReportPeriods): array
    {
        $packagesPerMonth = array_count_values(array_map(static fn (BidPackageSummary $package): string => $package->period, $packages));
        $reportsPerMonth = array_count_values($awardReportPeriods);
        $packageOptions = [];
        $awardOptions = [];

        foreach ($packages as $package) {
            $packageOptions[$package->id] = self::month($package->period).' bids'.($packagesPerMonth[$package->period] > 1 ? ' · '.$package->sourceRevision : '');
        }

        foreach ($awardReportPeriods as $reportId => $period) {
            $awardOptions['awards:'.$reportId] = self::month($period).' awards'.($reportsPerMonth[$period] > 1 ? ' #'.$reportId : '');
        }

        return array_filter([
            'Bid packages' => $packageOptions,
            'Awards' => $awardOptions,
        ]);
    }

    private static function month(string $period): string
    {
        return CarbonImmutable::parse($period.'-01', 'UTC')->format('M Y');
    }
}
