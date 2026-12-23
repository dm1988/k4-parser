<?php

namespace Tests\Feature\Livewire\FlightPlanBrief\Tasks;

use App\Enums\FlightPlanTask;
use App\Livewire\FlightPlanBrief;
use App\Models\User;
use App\Services\FlightPlan\Extractor\ExtractFlightPlanData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\Feature\Livewire\FlightPlanBrief\FlightPlanBriefTestCase;

class WeatherTest extends FlightPlanBriefTestCase
{
    public function test_weather_renders_all_raw_airport_reports_and_raim_without_interpretation(): void
    {
        Storage::fake('user_flight_releases');
        $weather = [
            'departure' => [
                'airport' => 'PANC',
                'metars' => [
                    'METAR PANC 250553Z 22006KT 10SM FEW060 14/06 A2991',
                    'SPECI PANC 250520Z 24008KT 8SM -RA BKN050 13/07 A2992',
                ],
                'tafs' => [
                    "TAF PANC 250521Z 2506/2612 28006KT P6SM BKN070\nFM250800 21005KT P6SM SCT080",
                    'TAF PANC 242334Z 2500/2606 27005KT P6SM BKN090',
                ],
            ],
            'destination' => [
                'airport' => 'KMIA',
                'metars' => ['METAR KMIA 250553Z 00000KT 10SM SCT250 25/22 A3003'],
                'tafs' => ['TAF KMIA 250539Z 2506/2612 VRB05KT P6SM FEW030 SCT250'],
            ],
            'alternate' => [
                'airport' => 'KRSW',
                'metars' => ['METAR KRSW 250553Z AUTO 11003KT 10SM CLR 23/22 A3005'],
                'tafs' => ['TAF KRSW 250521Z 2506/2606 VRB03KT P6SM SCT030 BKN250'],
            ],
            'raim' => 'PASSED RAIM REQUIREMENTS FOR PRIMARY NAVIGATION VALID FROM 1020Z TO 1240Z',
        ];

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock) use ($weather): void {
            $this->expectOnce($mock, 'extractFile')->andReturn($this->parsedFlightPlan(weather: $weather));
        });
        Livewire::actingAs(User::factory()->admin()->create())
            ->test(FlightPlanBrief::class)
            ->set('flightRelease', UploadedFile::fake()->create('flight-release.pdf', 120, 'application/pdf'))
            ->assertSeeText('Passed, valid 1020Z–1240Z')
            ->assertDontSeeText('Weather / RAIM')
            ->call('selectTask', FlightPlanTask::Weather->value)
            ->assertSet('activeTask', FlightPlanTask::Weather->value)
            ->assertSeeHtml('wire:key="flight-plan-task-panel-weather"')
            ->assertSeeText('Airport weather')
            ->assertSeeTextInOrder(['Departure', 'PANC', 'Destination', 'KMIA', 'Alternate', 'KRSW'])
            ->assertSeeText('METAR PANC 250553Z 22006KT 10SM FEW060 14/06 A2991')
            ->assertSeeText('SPECI PANC 250520Z 24008KT 8SM -RA BKN050 13/07 A2992')
            ->assertSeeText('TAF PANC 250521Z 2506/2612 28006KT P6SM BKN070')
            ->assertSeeHtml("TAF PANC 250521Z 2506/2612 28006KT P6SM BKN070\nFM250800 21005KT P6SM SCT080")
            ->assertSeeText('METAR KMIA 250553Z 00000KT 10SM SCT250 25/22 A3003')
            ->assertSeeText('TAF KMIA 250539Z 2506/2612 VRB05KT P6SM FEW030 SCT250')
            ->assertSeeText('METAR KRSW 250553Z AUTO 11003KT 10SM CLR 23/22 A3005')
            ->assertSeeText('TAF KRSW 250521Z 2506/2606 VRB03KT P6SM SCT030 BKN250')
            ->assertSeeText('PASSED RAIM REQUIREMENTS FOR PRIMARY NAVIGATION VALID FROM 1020Z TO 1240Z')
            ->assertSeeText('Passed, valid 1020Z–1240Z. Check this window against your departure and arrival times.')
            ->assertSeeText('Earlier TAF (1) · superseded by the latest issue above')
            ->assertSeeTextInOrder(['TAF PANC 250521Z', 'Earlier TAF (1)', 'TAF PANC 242334Z'])
            ->assertSeeText('TAF highlighting matches TAF times to the scheduled departure and arrival times only')
            ->assertDontSeeText('No conditions inferred')
            ->assertDontSeeText('without decoding')
            ->assertDontSeeText('Its dedicated operational layout is scheduled in the next focused task.');
    }

    public function test_weather_highlights_the_taf_blocks_in_effect_at_the_scheduled_times(): void
    {
        Storage::fake('user_flight_releases');
        $weather = [
            'departure' => ['airport' => 'PANC', 'metars' => [], 'tafs' => [
                "TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120\nFM120800 33010KT P6SM BKN090 WS020/14040KT\nFM121200 35012G24KT P6SM VCSH SCT035 BKN050",
                "TAF PANC 112334Z 1200/1306 33009KT P6SM SCT050 OVC090\nFM120300 33010KT P6SM BKN090 WS020/14050KT",
            ]],
            'destination' => ['airport' => 'KMIA', 'metars' => [], 'tafs' => [
                "TAF KMIA 120523Z 1206/1312 VRB04KT P6SM FEW030 SCT250\nFM121500 10012G22KT P6SM SCT030 SCT050\nFM130000 10010KT P6SM SCT030 SCT250",
                "TAF KMIA 120318Z 1203/1306 VRB04KT P6SM FEW030\nFM121400 09012G22KT P6SM SCT030 SCT050",
            ]],
            'alternate' => ['airport' => 'KRSW', 'metars' => [], 'tafs' => [
                "TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC\nFM121400 10011KT P6SM SKC\nFM130000 10005KT P6SM BKN200",
                "TAF KRSW 112322Z 1200/1224 02006KT P6SM SKC\nFM121400 09011KT P6SM SKC",
            ]],
            'raim' => null,
        ];
        $plan = $this->parsedFlightPlan(
            identity: ['flight_number' => 'CKS241', 'trip_number' => null, 'recall_number' => null, 'aircraft_type' => null, 'tail_number' => null, 'flight_date' => '2026-12-12', 'release_revision' => null],
            schedule: ['etd_utc' => '2026-12-12T10:20:00Z', 'eta_utc' => '2026-12-12T18:01:00Z', 'block_duration' => null, 'report_time_utc' => null, 'duty_end_utc' => null, 'slot_times_utc' => []],
            weather: $weather,
        );

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock) use ($plan): void {
            $this->expectOnce($mock, 'extractFile')->andReturn($plan);
        });
        $component = Livewire::actingAs(User::factory()->admin()->create())
            ->test(FlightPlanBrief::class)
            ->set('flightRelease', UploadedFile::fake()->create('flight-release.pdf', 120, 'application/pdf'))
            ->call('selectTask', FlightPlanTask::Weather->value)
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1020Z: </span>FM120800 33010KT P6SM BKN090 WS020/14040KT</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded_opening"><span class="sr-only">Opening conditions of the TAF in use at 1020Z, since replaced: </span>TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120</span>')
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1801Z: </span>FM121500 10012G22KT P6SM SCT030 SCT050</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded_opening"><span class="sr-only">Opening conditions of the TAF in use at 1801Z, since replaced: </span>TAF KMIA 120523Z 1206/1312 VRB04KT P6SM FEW030 SCT250</span>')
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1801Z: </span>FM121400 10011KT P6SM SKC</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded_opening"><span class="sr-only">Opening conditions of the TAF in use at 1801Z, since replaced: </span>TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC</span>')
            ->assertDontSeeText('No TAF covers');

        $html = (string) preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', $component->html());
        $this->assertStringContainsString("FM121500 10012G22KT P6SM SCT030 SCT050</span>\nFM130000 10010KT P6SM SCT030 SCT250</pre>", $html);
        $this->assertSame(6, substr_count($html, 'data-taf-emphasis='));
        $component->assertSeeTextInOrder(['PANC', 'Departure 1020Z', 'KMIA', 'Arrival 1801Z', 'KRSW', 'Alternate, based on arrival 1801Z']);
        $this->assertStringContainsString("<pre class=\"min-w-0 whitespace-pre-wrap break-words rounded-lg p-3 font-mono text-xs leading-6 border border-dashed border-[#1B365D]/15 text-[#4A5568] dark:border-slate-700 dark:text-slate-300\">TAF KMIA 120318Z 1203/1306 VRB04KT P6SM FEW030\nFM121400 09012G22KT P6SM SCT030 SCT050</pre>", $html);
    }
}
