<?php

namespace Tests\Feature;

use App\Models\CompensationPeriod;
use App\Models\CompensationPeriodRevision;
use App\Models\PayCalendar;
use Database\Seeders\PayrollCalendar2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollCalendar2026SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_publishes_twelve_gap_free_months_grouped_by_last_work_day(): void
    {
        $this->seed(PayrollCalendar2026Seeder::class);

        $months = CompensationPeriodRevision::query()->current()->orderBy('starts_on')->get();

        $this->assertSame([
            '2026-01' => ['2026-01-01', '2026-01-28'],
            '2026-02' => ['2026-01-29', '2026-02-25'],
            '2026-03' => ['2026-02-26', '2026-03-25'],
            '2026-04' => ['2026-03-26', '2026-04-22'],
            '2026-05' => ['2026-04-23', '2026-05-20'],
            '2026-06' => ['2026-05-21', '2026-06-17'],
            '2026-07' => ['2026-06-18', '2026-07-29'],
            '2026-08' => ['2026-07-30', '2026-08-26'],
            '2026-09' => ['2026-08-27', '2026-09-23'],
            '2026-10' => ['2026-09-24', '2026-10-21'],
            '2026-11' => ['2026-10-22', '2026-11-18'],
            '2026-12' => ['2026-11-19', '2026-12-30'],
        ], $months->mapWithKeys(fn (CompensationPeriodRevision $month): array => [$month->label => [$month->starts_on->toDateString(), $month->ends_on->toDateString()]])->all());
        $this->assertTrue($months->sliding(2)->every(fn ($pair): bool => $pair->first()->ends_on->addDay()->equalTo($pair->last()->starts_on)));
    }

    public function test_running_it_again_changes_nothing_and_a_different_published_bound_gets_a_new_revision(): void
    {
        $this->seed(PayrollCalendar2026Seeder::class);
        CompensationPeriodRevision::query()->where('label', '2026-11')->update(['ends_on' => '2026-11-30']);

        $this->seed(PayrollCalendar2026Seeder::class);

        $this->assertSame(1, PayCalendar::query()->count());
        $this->assertSame(12, CompensationPeriod::query()->count());
        $this->assertSame(13, CompensationPeriodRevision::query()->count());
        $this->assertSame([2, '2026-11-18'], [CompensationPeriodRevision::query()->current()->where('label', '2026-11')->sole()->revision, CompensationPeriodRevision::query()->current()->where('label', '2026-11')->sole()->ends_on->toDateString()]);
    }
}
