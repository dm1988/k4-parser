<?php

namespace App\Filament\Widgets;

use App\Enums\CrewBidActivity;
use App\Models\BidSubmission;
use App\Models\CrewBidUsage;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CrewBidUsageMetrics extends StatsOverviewWidget
{
    private const DAYS = 30;

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'K4 Bids Usage';

    protected ?string $description = 'Last 30 days (UTC). Line choices and preferences are not recorded.';

    protected function getStats(): array
    {
        $startDate = CarbonImmutable::today('UTC')->subDays(self::DAYS - 1);

        /** @var object{user_count: int|string, opened_count: int|string|null, saved_count: int|string|null} $usage */
        $usage = CrewBidUsage::query()
            ->where('used_on', '>=', $startDate->toDateString())
            ->selectRaw(
                'COUNT(DISTINCT user_id) as user_count,
                SUM(CASE WHEN activity = ? THEN uses ELSE 0 END) as opened_count,
                SUM(CASE WHEN activity = ? THEN uses ELSE 0 END) as saved_count',
                [CrewBidActivity::Opened->value, CrewBidActivity::Saved->value],
            )
            ->toBase()
            ->first();

        /** @var object{attempt_count: int|string, matched_count: int|string|null} $submissions */
        $submissions = BidSubmission::query()
            ->where('attempted_at', '>=', $startDate)
            ->selectRaw("COUNT(*) as attempt_count, SUM(CASE WHEN status = 'matched' THEN 1 ELSE 0 END) as matched_count")
            ->toBase()
            ->first();

        return [
            Stat::make('Active Users', (int) $usage->user_count)
                ->description('Distinct users who opened or saved')
                ->descriptionIcon('heroicon-o-users'),
            Stat::make('Workspace Opens', (int) ($usage->opened_count ?? 0))
                ->description('K4 Bids page loads')
                ->descriptionIcon('heroicon-o-eye'),
            Stat::make('Workspace Saves', (int) ($usage->saved_count ?? 0))
                ->description('Bid list and preference changes')
                ->descriptionIcon('heroicon-o-document-check'),
            Stat::make('K4 Submissions', (int) $submissions->attempt_count)
                ->description((int) ($submissions->matched_count ?? 0).' confirmed by K4')
                ->descriptionIcon('heroicon-o-paper-airplane'),
        ];
    }
}
