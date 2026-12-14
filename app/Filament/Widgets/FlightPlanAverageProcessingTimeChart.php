<?php

namespace App\Filament\Widgets;

use App\Enums\ExtractRequestStatus;
use App\Models\ExtractRequest;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class FlightPlanAverageProcessingTimeChart extends ChartWidget
{
    private const DAYS = 30;

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Average Processing Time';

    protected ?string $description = 'Flight Plan Brief · Completed and failed requests · Last 30 days (UTC)';

    protected ?string $emptyStateHeading = 'No processing times recorded in this period';

    protected ?string $maxHeight = '300px';

    protected function getData(): array
    {
        $today = CarbonImmutable::today('UTC');
        $startDate = $today->subDays(self::DAYS - 1);

        $dailyAverages = ExtractRequest::query()
            ->where('parser_type', 'flight_plan')
            ->whereIn('status', [
                ExtractRequestStatus::Success->value,
                ExtractRequestStatus::Failed->value,
                ExtractRequestStatus::DeliveryFailed->value,
            ])
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $today->addDay())
            ->toBase()
            ->selectRaw('DATE(created_at) as request_date, AVG(extraction_duration_ms) as average_duration_ms')
            ->groupByRaw('DATE(created_at)')
            ->pluck('average_duration_ms', 'request_date');

        if ($dailyAverages->isEmpty()) {
            return [];
        }

        $labels = [];
        $processingTimes = [];

        for ($dayOffset = 0; $dayOffset < self::DAYS; $dayOffset++) {
            $date = $startDate->addDays($dayOffset);
            $average = $dailyAverages->get($date->toDateString());

            $labels[] = $date->format('M j');
            $processingTimes[] = $average === null ? null : (int) round((float) $average);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Daily average (ms)',
                    'data' => $processingTimes,
                    'spanGaps' => true,
                    'tension' => 0.3,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                    'title' => ['display' => true, 'text' => 'Processing time (ms)'],
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
