<?php

namespace App\View\Models;

use App\Services\PilotSchedule\MonthSummary;
use Illuminate\Support\Str;

/**
 * Prepared text for the "Month at a glance" card.
 *
 * @phpstan-import-type Total from MonthSummary
 * @phpstan-import-type Layover from MonthSummary
 *
 * @phpstan-type Metric array{label: string, value: string, notes: list<string>}
 * @phpstan-type FlightProgress array{completedMinutes: int, totalMinutes: int, completed: string, remaining: string}
 */
final readonly class MonthSummaryViewModel
{
    /**
     * @param  list<string>  $flightNotes
     * @param  FlightProgress|null  $flightProgress
     * @param  list<Metric>  $metrics
     * @param  ?string  $coverageWarning  Null when complete rosters cover the whole month.
     */
    public function __construct(
        public bool $isEmpty,
        public string $monthLabel,
        public string $flightTime,
        public string $operatingFlights,
        public array $flightNotes,
        public ?array $flightProgress,
        public array $metrics,
        public ?string $coverageWarning,
    ) {}

    public static function fromSummary(MonthSummary $summary, string $monthLabel): self
    {
        return new self(
            isEmpty: $summary->isEmpty,
            monthLabel: $monthLabel,
            flightTime: self::hoursAndMinutes($summary->flight['minutes']),
            operatingFlights: self::counted($summary->flight['count'], 'operating flight'),
            flightNotes: self::untimedNotes($summary->flight),
            flightProgress: self::flightProgress($summary),
            metrics: [
                self::timeMetric('Deadhead', 'flight', $summary->deadhead),
                self::timeMetric('Reserve', 'period', $summary->reserve),
                self::unassignedDaysMetric($summary),
                self::layoversMetric($summary),
            ],
            coverageWarning: $summary->uncoveredDays === 0
                ? null
                : "No complete roster covers {$summary->uncoveredDays} of {$summary->daysInMonth} days, so these totals may be incomplete.",
        );
    }

    public static function hoursAndMinutes(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @return FlightProgress|null */
    private static function flightProgress(MonthSummary $summary): ?array
    {
        $totalMinutes = $summary->flight['minutes'];
        if ($summary->completedMinutes === null || $totalMinutes === 0) {
            return null;
        }

        return [
            'completedMinutes' => $summary->completedMinutes,
            'totalMinutes' => $totalMinutes,
            'completed' => self::hoursAndMinutes($summary->completedMinutes),
            'remaining' => self::hoursAndMinutes($totalMinutes - $summary->completedMinutes),
        ];
    }

    /**
     * @param  Total  $total
     * @return Metric
     */
    private static function timeMetric(string $label, string $unit, array $total): array
    {
        return [
            'label' => $label,
            'value' => self::hoursAndMinutes($total['minutes']),
            'notes' => [self::counted($total['count'], $unit), ...self::untimedNotes($total)],
        ];
    }

    /** @return Metric */
    private static function unassignedDaysMetric(MonthSummary $summary): array
    {
        return [
            'label' => 'Unassigned days',
            'value' => $summary->uncoveredDays === $summary->daysInMonth ? 'No data' : (string) $summary->unassignedDays,
            'notes' => $summary->uncoveredDays === 0 ? [] : ['No data for '.self::counted($summary->uncoveredDays, 'day')],
        ];
    }

    /** @return Metric */
    private static function layoversMetric(MonthSummary $summary): array
    {
        ['count' => $count, 'untimed' => $untimed] = $summary->layovers;
        $notes = [];

        if ($summary->shortestLayover !== null && $summary->longestLayover !== null) {
            $notes = $count - $untimed === 1
                ? [self::layoverLabel($summary->longestLayover)]
                : ['Shortest '.self::layoverLabel($summary->shortestLayover), 'Longest '.self::layoverLabel($summary->longestLayover)];
        }

        if ($untimed > 0) {
            $notes[] = $untimed.' without times';
        }

        return ['label' => 'Layovers', 'value' => (string) $count, 'notes' => $notes];
    }

    /** @param  Layover  $layover */
    private static function layoverLabel(array $layover): string
    {
        return trim(self::hoursAndMinutes($layover['minutes']).' '.$layover['station']);
    }

    /**
     * @param  Total  $total
     * @return list<string>
     */
    private static function untimedNotes(array $total): array
    {
        return $total['untimed'] === 0 ? [] : [$total['untimed'].' without times, not in the total'];
    }

    private static function counted(int $count, string $unit): string
    {
        return $count.' '.Str::plural($unit, $count);
    }
}
