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
            ->assertSeeHtml('data-taf-emphasis="superseded"><span class="sr-only">Opening conditions of the TAF in use at 1020Z, since replaced: </span>TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120</span>')
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1801Z: </span>FM121500 10012G22KT P6SM SCT030 SCT050</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded"><span class="sr-only">Opening conditions of the TAF in use at 1801Z, since replaced: </span>TAF KMIA 120523Z 1206/1312 VRB04KT P6SM FEW030 SCT250</span>')
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1801Z: </span>FM121400 10011KT P6SM SKC</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded"><span class="sr-only">Opening conditions of the TAF in use at 1801Z, since replaced: </span>TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC</span>')
            ->assertDontSeeText('No TAF covers');

        $html = (string) preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', $component->html());
        $this->assertStringContainsString("FM121500 10012G22KT P6SM SCT030 SCT050</span>\nFM130000 10010KT P6SM SCT030 SCT250</pre>", $html);
        $this->assertSame(6, substr_count($html, 'data-taf-emphasis='));
        $component->assertSeeTextInOrder(['PANC', 'Departure 1020Z', 'KMIA', 'Arrival 1801Z', 'KRSW', 'Alternate, based on arrival 1801Z']);
        $this->assertStringContainsString("<pre class=\"min-w-0 whitespace-pre-wrap break-words rounded-lg p-3 font-mono text-xs leading-6 border border-dashed border-[#1B365D]/15 text-[#4A5568] dark:border-slate-700 dark:text-slate-300\">TAF KMIA 120318Z 1203/1306 VRB04KT P6SM FEW030\nFM121400 09012G22KT P6SM SCT030 SCT050</pre>", $html);
    }

    public function test_weather_marks_becmg_replacements_and_the_next_change_for_the_vhhh_panc_release(): void
    {
        Storage::fake('user_flight_releases');
        $weather = [
            'departure' => ['airport' => 'VHHH', 'metars' => ['METAR VHHH 022330Z VRB02KT CAVOK 23/20 Q1021 NOSIG'], 'tafs' => [
                "TAF VHHH 022300Z 0300/0406 06010KT 9999 FEW030 TX28/0306Z TX27/0406Z TN23/0323Z\nBECMG 0303/0305 27010KT\nBECMG 0309/0311 09010KT\nTEMPO 0402/0406 10015G25KT",
            ]],
            'destination' => ['airport' => 'PANC', 'metars' => [], 'tafs' => [
                "TAF PANC 022327Z 0300/0406 VRB03KT P6SM SCT030 BKN060\nTEMPO 0300/0302 6SM BR SCT006 BKN030\nFM030400 02004KT P6SM SCT070 BKN200\nFM031700 33008KT P6SM SCT050 OVC070 WS020/11025KT",
            ]],
            'alternate' => ['airport' => 'PAED', 'metars' => [
                'METAR PAED 022315Z 05005KT 10SM BKN009 M02/M04 A2927',
                'SPECI PAED 022315Z 05005KT 10SM BKN009 M02/M04 A2927 RMK AO2A SLP910',
            ], 'tafs' => [
                "TAF PAED 022206Z 0222/0404 20006KT 9999 VCSH SCT006 BKN014 BKN050 620408 QNH2925INS\nTEMPO 0222/0302 4800 BR BKN006\nBECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS\nBECMG 0305/0306 01009KT 9999 FEW050 BKN080 520306 QNH2925INS\nBECMG 0312/0313 01010G20KT 9999 BKN025 BKN100 620254 520302 550505 QNH2874INS",
            ]],
            'raim' => null,
        ];
        $plan = $this->parsedFlightPlan(
            identity: ['flight_number' => 'CKS241', 'trip_number' => null, 'recall_number' => null, 'aircraft_type' => null, 'tail_number' => null, 'flight_date' => '2026-12-03', 'release_revision' => null],
            schedule: ['etd_utc' => '2026-12-03T02:25:00Z', 'eta_utc' => '2026-12-03T11:51:00Z', 'block_duration' => null, 'report_time_utc' => null, 'duty_end_utc' => null, 'slot_times_utc' => []],
            weather: $weather,
        );

        $this->mock(ExtractFlightPlanData::class, function (MockInterface $mock) use ($plan): void {
            $this->expectOnce($mock, 'extractFile')->andReturn($plan);
        });
        $component = Livewire::actingAs(User::factory()->admin()->create())
            ->test(FlightPlanBrief::class)
            ->set('flightRelease', UploadedFile::fake()->create('flight-release.pdf', 120, 'application/pdf'))
            ->call('selectTask', FlightPlanTask::Weather->value)
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1151Z: </span>BECMG 0305/0306 01009KT 9999 FEW050 BKN080 520306 QNH2925INS</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded"><span class="sr-only">Replaced by a later change before 1151Z: </span>BECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS</span>')
            ->assertSeeHtml('data-taf-emphasis="superseded"><span class="sr-only">Opening conditions of the TAF in use at 1151Z, since replaced: </span>TAF PAED 022206Z')
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 0225Z: </span>TAF VHHH 022300Z')
            ->assertSeeHtml('data-taf-emphasis="primary"><span class="sr-only">In effect at 1151Z: </span>FM030400 02004KT P6SM SCT070 BKN200</span>')
            ->assertSeeText('SPECI PAED 022315Z 05005KT 10SM BKN009 M02/M04 A2927 RMK AO2A SLP910')
            ->assertDontSeeText('METAR PAED 022315Z');

        $html = (string) preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', $component->html());
        $this->assertSame(6, substr_count($html, 'data-taf-emphasis='));
        $component->assertSeeTextInOrder(['VHHH', 'Departure 0225Z', 'Next change 0300Z', 'PANC', 'Arrival 1151Z', 'PAED', 'Alternate, based on arrival 1151Z', 'Next change 1200Z']);
        $this->assertSame(2, substr_count($html, 'Next change '));
    }
}
