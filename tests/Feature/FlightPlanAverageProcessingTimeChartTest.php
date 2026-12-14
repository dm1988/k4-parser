<?php

namespace Tests\Feature;

use App\Filament\Widgets\FlightPlanAverageProcessingTimeChart;
use App\Models\ExtractRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlightPlanAverageProcessingTimeChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_plots_daily_averages_for_timed_flight_plan_requests(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00', 'UTC'));

        $this->recordRequest('2026-11-05 00:00:00', 15000);
        $this->recordRequest('2026-11-05 23:59:59', 18001, status: 'failed');
        $this->recordRequest('2026-11-05 14:00:00', 0, status: 'partial');
        $this->recordRequest('2026-11-05 14:00:00', 90000, parserType: 'roster');
        $this->recordRequest('2026-12-03 11:00:00', 0);
        $this->recordRequest('2026-12-04 11:00:00', 7000);
        $this->recordRequest('2026-12-04 11:00:00', 9000, status: 'delivery_failed');

        $data = $this->chartData();

        $this->assertCount(30, $data['labels']);
        $this->assertSame('Nov 5', $data['labels'][0]);
        $this->assertSame('Dec 4', $data['labels'][29]);
        $this->assertSame(
            array_replace(array_fill(0, 30, null), [0 => 16501, 28 => 0, 29 => 8000]),
            $data['datasets'][0]['data'],
        );
    }

    public function test_chart_is_empty_when_timed_requests_are_outside_the_date_range(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00', 'UTC'));

        $this->recordRequest('2026-11-04 23:59:59', 18000);
        $this->recordRequest('2026-12-05 00:00:00', 5000);

        $this->assertSame([], $this->chartData());
    }

    public function test_admins_can_see_the_processing_time_chart_on_the_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('filament.admin.pages.dashboard'))
            ->assertOk()
            ->assertSee('wire:name="App\\Filament\\Widgets\\FlightPlanAverageProcessingTimeChart"', escape: false);
    }

    /** @return array<string, mixed> */
    private function chartData(): array
    {
        $widget = new class extends FlightPlanAverageProcessingTimeChart
        {
            /** @return array<string, mixed> */
            public function data(): array
            {
                return $this->getData();
            }
        };

        return $widget->data();
    }

    private function recordRequest(
        string $createdAt,
        int $durationMs,
        string $status = 'success',
        string $parserType = 'flight_plan',
    ): void {
        (new ExtractRequest([
            'request_uuid' => fake()->uuid(),
            'source_type' => 'pdf',
            'parser_type' => $parserType,
            'status' => $status,
            'extraction_duration_ms' => $durationMs,
        ]))->forceFill(['created_at' => $createdAt])->save();
    }
}
