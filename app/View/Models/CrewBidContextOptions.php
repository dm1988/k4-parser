<?php

namespace App\View\Models;

use App\Models\BidAwardReport;
use App\Models\BidPackage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

final class CrewBidContextOptions
{
    /**
     * Options for the K4 Bids package and awards selector. The revision or report number is added only
     * where a month has more than one, because the month alone identifies the rest.
     *
     * @param  Collection<int, BidPackage>  $packages
     * @param  Collection<int, BidAwardReport>  $awardReports
     * @return array<string, array<int|string, string>>
     */
    public static function groups(Collection $packages, Collection $awardReports): array
    {
        $packagesPerMonth = $packages->countBy('period');
        $reportsPerMonth = $awardReports->countBy('period');

        return array_filter([
            'Bid packages' => $packages->mapWithKeys(static fn (BidPackage $package): array => [
                $package->id => self::month($package->period).' bids'.($packagesPerMonth[$package->period] > 1 ? ' · '.$package->source_revision : ''),
            ])->all(),
            'Awards' => $awardReports->mapWithKeys(static fn (BidAwardReport $report): array => [
                'awards:'.$report->id => self::month($report->period).' awards'.($reportsPerMonth[$report->period] > 1 ? ' #'.$report->id : ''),
            ])->all(),
        ]);
    }

    private static function month(string $period): string
    {
        return CarbonImmutable::parse($period.'-01', 'UTC')->format('M Y');
    }
}
