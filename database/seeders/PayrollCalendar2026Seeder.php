<?php

namespace Database\Seeders;

use App\Enums\CompensationContext;
use App\Models\CompensationPeriod;
use App\Models\PayCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Publishes the Kalitta 2026 payroll months transcribed from "2026 Payroll Calendar.pdf". The PDF
 * pairs two weekly rows into a work window with one check date. A payroll month is every window
 * whose last work day falls in that month, so 2026 runs from January 1 to December 30 with no gaps.
 * The first window ends in December 2025 and belongs to that month, not to 2026.
 *
 * Running it again changes nothing. A month whose published bounds differ from the PDF gets a new
 * revision, so saved audits keep the bounds they used.
 */
class PayrollCalendar2026Seeder extends Seeder
{
    public const SOURCE_SHA256 = '17618196f0e39602e014f5bcfdc38b8917b15a7aee3fc5dbc62ee924241c86a3';

    /**
     * Work windows as printed: first day, last day and check date, all inclusive.
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    public const WORK_WINDOWS = [
        ['2025-12-18', '2025-12-31', '2026-01-08'],
        ['2026-01-01', '2026-01-14', '2026-01-22'],
        ['2026-01-15', '2026-01-28', '2026-02-05'],
        ['2026-01-29', '2026-02-11', '2026-02-19'],
        ['2026-02-12', '2026-02-25', '2026-03-05'],
        ['2026-02-26', '2026-03-11', '2026-03-19'],
        ['2026-03-12', '2026-03-25', '2026-04-02'],
        ['2026-03-26', '2026-04-08', '2026-04-16'],
        ['2026-04-09', '2026-04-22', '2026-04-30'],
        ['2026-04-23', '2026-05-06', '2026-05-14'],
        ['2026-05-07', '2026-05-20', '2026-05-28'],
        ['2026-05-21', '2026-06-03', '2026-06-11'],
        ['2026-06-04', '2026-06-17', '2026-06-25'],
        ['2026-06-18', '2026-07-01', '2026-07-09'],
        ['2026-07-02', '2026-07-15', '2026-07-23'],
        ['2026-07-16', '2026-07-29', '2026-08-06'],
        ['2026-07-30', '2026-08-12', '2026-08-20'],
        ['2026-08-13', '2026-08-26', '2026-09-03'],
        ['2026-08-27', '2026-09-09', '2026-09-17'],
        ['2026-09-10', '2026-09-23', '2026-10-01'],
        ['2026-09-24', '2026-10-07', '2026-10-15'],
        ['2026-10-08', '2026-10-21', '2026-10-29'],
        ['2026-10-22', '2026-11-04', '2026-11-12'],
        ['2026-11-05', '2026-11-18', '2026-11-25'],
        ['2026-11-19', '2026-12-02', '2026-12-10'],
        ['2026-12-03', '2026-12-16', '2026-12-24'],
        ['2026-12-17', '2026-12-30', '2027-01-07'],
    ];

    private const YEAR = 2026;

    public function run(): void
    {
        DB::transaction(function (): void {
            $calendar = PayCalendar::query()->firstOrCreate(
                ['context' => CompensationContext::Kalitta, 'year' => self::YEAR],
                ['notes' => '2026 Payroll Calendar.pdf (SHA-256 '.self::SOURCE_SHA256.'). Payroll months group the work windows by their last work day.'],
            );

            foreach (self::months() as $label => [$startsOn, $endsOn]) {
                $period = CompensationPeriod::query()->updateOrCreate(
                    ['pay_calendar_id' => $calendar->id, 'label' => $label],
                    ['starts_on' => $startsOn, 'ends_on' => $endsOn, 'date_basis' => 'UTC'],
                );
                $published = $period->revisions()->latest('revision')->first();

                if ($published?->starts_on->toDateString() === $startsOn && $published->ends_on->toDateString() === $endsOn && $published->date_basis === 'UTC') {
                    continue;
                }

                $period->revisions()->create([
                    'revision' => ($published->revision ?? 0) + 1,
                    'context' => $calendar->context,
                    'label' => $label,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                    'date_basis' => 'UTC',
                    'reason' => 'Seeded from 2026 Payroll Calendar.pdf: work windows grouped by last work day.',
                    'published_at' => now(),
                ]);
            }
        });
    }

    /**
     * @return array<string, array{0: string, 1: string}> Month label => inclusive first and last day.
     */
    public static function months(): array
    {
        $months = [];

        foreach (self::WORK_WINDOWS as [$firstDay, $lastDay]) {
            $label = CarbonImmutable::parse($lastDay, 'UTC')->format('Y-m');

            if (! str_starts_with($label, self::YEAR.'-')) {
                continue;
            }

            $months[$label] = [$months[$label][0] ?? $firstDay, $lastDay];
        }

        return $months;
    }
}
