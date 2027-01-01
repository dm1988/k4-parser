<?php

namespace Tests\Feature;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\DTOs\Flight;
use App\Models\Airline;
use App\Models\User;
use App\Services\Clients\AirportLookupClient;
use App\Services\Schedule\Extractor\ScheduleFormatParser;
use App\Services\Schedule\JcaScheduleProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RosterParserTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_filters_group_reserve_training_and_deadhead_under_duty(): void
    {
        $text = <<<'TEXT'
October 2026
Details
Oct 10 07:00 - Oct 10 15:00
R2 LAX
Oct 11 07:00 - Oct 11 15:00
TRNG LAX
Oct 12 07:00 - Oct 12 09:00
UA 123
LAX - AUS | DH 2:00h
Oct 13 07:00 - Oct 13 09:00
K4 240
LAX - AUS | FO 77X 2:00h
TEXT;
        $this->extractRoster($text);
        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $this->get(route('parse.export', ['parse_key' => $parseKey, 'event_types' => ['duty']]))
            ->assertOk()
            ->assertSee('SUMMARY:R2 LAX')
            ->assertSee('SUMMARY:Training LAX')
            ->assertSee('SUMMARY:UA 123 LAX-AUS')
            ->assertDontSee('SUMMARY:CKS 240 LAX-AUS');

        $this->get(route('parse.export', ['parse_key' => $parseKey, 'event_types' => ['flight']]))
            ->assertOk()
            ->assertSee('SUMMARY:CKS 240 LAX-AUS')
            ->assertDontSee('SUMMARY:R2 LAX')
            ->assertDontSee('SUMMARY:Training LAX')
            ->assertDontSee('SUMMARY:UA 123 LAX-AUS');

        $this->extractRoster($text, ['flight']);
        $flightKey = session('latest_parse_key');
        $this->assertIsString($flightKey);
        $flights = Cache::get($this->cacheKeyForSession($flightKey));
        $this->assertCount(1, $flights['parsed']['calendar_events']);
        $this->assertSame('flight', $flights['parsed']['calendar_events'][0]['type']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->make());
    }

    public function test_cached_schedule_exports_use_the_latest_saved_tracker_preference(): void
    {
        $user = User::factory()->create(['flight_tracker_preference' => 'flightaware']);
        $this->actingAs($user);
        $this->extractRoster(<<<'TEXT'
October 2026
Details
Oct 12 07:00 - Oct 12 09:00
K4 240
ICN - HKG | FO 77X 2:00h
Tail id N772CK
TEXT);
        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);
        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $eventId = $result['parsed']['calendar_events'][0]['download_id'];

        $this->get(route('parse.export', ['parse_key' => $parseKey]))
            ->assertOk()->assertSee('URL:https://www.flightaware.com/live/flight/N772CK');

        $user->update(['flight_tracker_preference' => 'flightradar24']);

        $this->get(route('parse.export', ['parse_key' => $parseKey]))
            ->assertOk()->assertSee('URL:https://www.flightradar24.com/data/aircraft/n772ck')
            ->assertDontSee('URL:https://www.flightaware.com');

        $this->get(route('parse.export.event', ['parse_key' => $parseKey, 'eventId' => $eventId]))
            ->assertOk()->assertSee('URL:https://www.flightradar24.com/data/aircraft/n772ck')
            ->assertDontSee('URL:http://localhost/parse');
    }

    public function test_roster_text_is_parsed_into_calendar_events(): void
    {
        Airline::query()->create([
            'name' => 'Allegiant Air',
            'iata_code' => 'G4',
            'active' => true,
        ]);

        $text = <<<'TEXT'
June 2026
Roster
Jun 12 22:44 - Jun 28 18:30 (17d)
Trip
13131
Pos Stn Layovers
FO
AUS CVG NRT HKG DWC HKG ANC
Block 54:15h
Details
Jun 12 22:44 - Jun 13 01:17
G4 368
Pos
AUS - CVG
DH
Jun 13 01:17 - Jun 13 07:35
CVG - Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way
6:18h
Jun 13 07:35 - Jun 13 09:35
CVG
2:00
Jun 13 09:35 - Jun 13 23:25
K4 206
Pos
CVG - NRT
FO
AC
Block
77X
13:50h
TEXT;

        $this->extractRoster($text);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);

        $parsed = $result['parsed'];

        $this->assertSame('13131', $parsed['trip']['trip_number']);
        $this->assertSame('FO', $parsed['trip']['position']);
        $this->assertCount(4, $parsed['calendar_events']);
        $this->assertIsString($parsed['calendar_events'][0]['download_id'] ?? null);
        $this->assertSame('duty', $parsed['calendar_events'][0]['type']);
        $this->assertSame('G4 368', $parsed['calendar_events'][0]['metadata']['flight_number']);
        $this->assertSame('Allegiant Air', $parsed['calendar_events'][0]['metadata']['airline_name']);
        $this->assertSame('AUS', $parsed['calendar_events'][0]['metadata']['origin']);
        $this->assertSame('CVG', $parsed['calendar_events'][0]['metadata']['destination']);
        $this->assertTrue($parsed['calendar_events'][0]['metadata']['deadhead']);
        $this->assertSame('layover', $parsed['calendar_events'][1]['type']);
        $this->assertSame('Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way', $parsed['calendar_events'][1]['metadata']['hotel']);
        $this->assertSame('duty', $parsed['calendar_events'][2]['type']);
        $this->assertSame('77X', $parsed['calendar_events'][3]['metadata']['aircraft']);
        $this->assertSame('13:50h', $parsed['calendar_events'][3]['metadata']['block_time']);
        $this->assertSame('2026-06-13T09:35:00+00:00', $parsed['calendar_events'][3]['start']);
    }

    public function test_roster_parser_can_filter_calendar_events(): void
    {
        $text = <<<'TEXT'
June 2026
Details
Jun 12 22:44 - Jun 13 01:17
G4 368
Pos
AUS - CVG
DH
Jun 13 01:17 - Jun 13 07:35
CVG - Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way
6:18h
Jun 13 07:35 - Jun 13 09:35
CVG
2:00
TEXT;

        $this->extractRoster($text, ['duty']);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);
        $this->assertCount(2, $result['parsed']['calendar_events']);
        $this->assertIsString($result['parsed']['calendar_events'][0]['download_id'] ?? null);
        $this->assertSame('duty', $result['parsed']['calendar_events'][0]['type']);
        $this->assertSame('deadhead', $result['parsed']['calendar_events'][0]['metadata']['duty_type']);
    }

    public function test_roster_parser_handles_noisy_image_ocr_output(): void
    {
        Airline::query()->create([
            'name' => 'Allegiant Air',
            'iata_code' => 'G4',
            'active' => true,
        ]);

        $text = <<<'TEXT'
June 2026 @) Jun 12 22:44 - Jun 28 18:30 (17d)
Trip Pos Stn Layovers n
13131 | FO. AUS CVG NRT HKG DWC HKG ANC
SS Block 54:15h _—_leg/duty/trip End time is exclusive
8 9 @ 1 120° 1384 Details
15 16 7 18 19 20 1 Jun 12 22:44 - Jun 13 01:17
= SS G4 368 Pos Vv
ee ee ee ee AUS - CVG | DH
Jun 13 01:17 - Jun 13 07:35
@ ry CVG - Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way v
6:18h
Jun 13 07:35 - Jun 13 09:35
‘o) CVG
2:00
Jun 13 09:35 - Jun 13 23:25
@ K4 206 Pos AC Block Vv
CVG-NRT | FO 77X 13:50h
Jun 13 23:25 - Jun 13 23:55
‘o) NRT
0:30
Jun 13 23:55 - Jun 16 20:30
ry NRT - Hyatt Regency Tokyo Bay Vv
68:35h
TEXT;

        $this->extractRoster($text);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);
        $events = $result['parsed']['calendar_events'];

        $this->assertCount(6, $events);
        $this->assertSame('duty', $events[0]['type']);
        $this->assertIsString($events[0]['download_id'] ?? null);
        $this->assertSame('G4 368', $events[0]['metadata']['flight_number']);
        $this->assertSame('Allegiant Air', $events[0]['metadata']['airline_name']);
        $this->assertSame('AUS', $events[0]['metadata']['origin']);
        $this->assertSame('flight', $events[3]['type']);
        $this->assertSame('CVG', $events[3]['metadata']['origin']);
        $this->assertSame('NRT', $events[3]['metadata']['destination']);
        $this->assertSame('layover', $events[5]['type']);
        $this->assertSame('Hyatt Regency Tokyo Bay', $events[5]['metadata']['hotel']);
    }

    public function test_roster_parser_attaches_duty_lt_flight_info_to_matching_flight(): void
    {
        $text = <<<'TEXT'
May 2026
Details
May 16 07:00 - May 16 21:00
{ETD #5%50))
Work 2 8 @ K4 200 Pos AC Block A
a
EN CVG-NRT | FO 77X 14:00h
4 5 6 7 8 9 10
Tail id N793CK Leg LT
May 16 03:00 - May 17 06:00
Duty LT May 16 01:00 - May 17 06:30
EEE EEE Customer DHL 777 NET Catering Ordered
oT 120 138014 BY 17
Work
EEE EEE .
DEW ICN CVG NRT Flight Info
18 19 20 21 22 23 24 Scheduled Time:
TEXT;

        $this->extractRoster($text);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);
        $events = $result['parsed']['calendar_events'];

        $this->assertCount(1, $events);
        $this->assertSame('flight', $events[0]['type']);
        $this->assertSame('CKS 200', $events[0]['metadata']['flight_number']);
        $this->assertSame('N793CK', $events[0]['metadata']['tail_number']);
        $this->assertSame('EEE', $events[0]['metadata']['duty_station']);
        $this->assertSame('May 16 03:00', $events[0]['metadata']['leg_local_start']);
        $this->assertSame('May 17 06:00', $events[0]['metadata']['leg_local_end']);
        $this->assertSame('May 16 01:00', $events[0]['metadata']['duty_local_start']);
        $this->assertSame('May 17 06:30', $events[0]['metadata']['duty_local_end']);
        $this->assertContains('EEE EEE Customer DHL 777 NET Catering Ordered', $events[0]['metadata']['raw_lines']);
        $this->assertContains('DEW ICN CVG NRT Flight Info', $events[0]['metadata']['duty_raw_lines']);
    }

    public function test_roster_parser_recovers_flight_event_from_noisy_ocr_image_text(): void
    {
        $this->travelTo('2026-06-15');

        $text = <<<'TEXT'
Jun 15 23:45 - Jun 1603:45 — ETOyAG?5))
- (ETDIIG#5)
@ K4 240 Pos AC Block Cxn a
ICN - HKG | AFO 77X 4:00h -27:45h
Tail id N772CK Leg LT Jun 16 08:45 - Jun 16 11:45 Duty LT Jun 16 06:45 - Jun 15 12:00 Customer DHL 777 NET
Catering Ordered
Flight Info
Scheduled Time: Jun 15 13:00 - Jun 15 17:00
Crew list
Name Crew Pos Base
w Jesper Brandt Jensen 98765 (OP ete)
Xx Julio Rodriguez Batista 12456 FO EYW
aXe Cameron Stovold 36879 DH LAX
* David Gonzalez 34534 INZe) AUS
TEXT;

        $this->extractRoster($text);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);
        $events = $result['parsed']['calendar_events'];

        $this->assertCount(1, $events);
        $this->assertSame('flight', $events[0]['type']);
        $this->assertSame('CKS 240', $events[0]['metadata']['flight_number']);
        $this->assertSame('ICN', $events[0]['metadata']['origin']);
        $this->assertSame('HKG', $events[0]['metadata']['destination']);
        $this->assertSame('N772CK', $events[0]['metadata']['tail_number']);
        $this->assertSame('77X', $events[0]['metadata']['aircraft']);
        $this->assertSame('4:00h', $events[0]['metadata']['block_time']);
        $this->assertSame('Jun 16 08:45', $events[0]['metadata']['leg_local_start']);
        $this->assertSame('Jun 16 11:45', $events[0]['metadata']['leg_local_end']);
        $this->assertSame('Jun 16 06:45', $events[0]['metadata']['duty_local_start']);
        $this->assertSame('Jun 15 12:00', $events[0]['metadata']['duty_local_end']);
        $this->assertSame(4, $events[0]['metadata']['crew_count']);
        $this->assertSame(3, $events[0]['metadata']['operating_crew_count']);
        $this->assertSame(1, $events[0]['metadata']['deadheading_crew_count']);
        $this->assertCount(4, $events[0]['metadata']['crew']);
        $this->assertSame('Julio Rodriguez Batista', $events[0]['metadata']['crew'][1]['name']);
        $this->assertSame('David Gonzalez', $events[0]['metadata']['crew'][3]['name']);
        $this->assertSame('34534', $events[0]['metadata']['crew'][3]['employee_id']);
        $this->assertSame('AUS', $events[0]['metadata']['crew'][3]['base']);
        $this->assertFalse($events[0]['metadata']['crew'][3]['deadheading']);
        $this->assertSame('2026-06-15T23:45:00+00:00', $events[0]['start']);
        $this->assertSame('2026-06-16T03:45:00+00:00', $events[0]['end']);
    }

    public function test_roster_parser_separates_operating_and_deadheading_crew_from_duty_lines(): void
    {
        $text = <<<'TEXT'
June 2026
Details
Jun 15 23:45 - Jun 16 03:45
K4 240
ICN - HKG | AFO 77X 4:00h
Tail id N772CK Leg LT
Jun 16 08:45 - Jun 16 11:45
Duty LT Jun 16 06:45 - Jun 15 12:00
Customer DHL 777 NET
Flight Info
Scheduled Time: Jun 15 13:00 - Jun 15 17:00
Crew list
Name Crew Pos Base
w Jesper Brandt Jensen 71022 (OP ete)
w Julio Rodriguez Batista 71559 FO EYW
aXe Cameron Stovold 71835 DH LAX
* David Gonzalez 93614 INZe) NUS
TEXT;

        $this->extractRoster($text);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);
        $event = $result['parsed']['calendar_events'][0] ?? null;

        $this->assertIsArray($event);
        $this->assertSame('flight', $event['type']);
        $this->assertSame(4, $event['metadata']['crew_count']);
        $this->assertSame(3, $event['metadata']['operating_crew_count']);
        $this->assertSame(1, $event['metadata']['deadheading_crew_count']);
        $this->assertSame('Cameron Stovold', $event['metadata']['crew'][2]['name']);
        $this->assertSame('71835', $event['metadata']['crew'][2]['employee_id']);
        $this->assertSame('LAX', $event['metadata']['crew'][2]['base']);
        $this->assertTrue($event['metadata']['crew'][2]['deadheading']);
    }

    public function test_cache_boundary_dehydrates_dto_events_before_storage(): void
    {
        $this->mock(ScheduleFormatParser::class, function ($mock): void {
            $mock->shouldReceive('parse')
                ->once()
                ->andReturn([
                    'trip' => [],
                    'calendar_events' => [
                        Flight::fromArray([
                            'title' => 'CKS 240 ICN-HKG',
                            'type' => 'flight',
                            'typeLabel' => 'Flight',
                            'typeDescription' => 'Scheduled flying segment.',
                            'typeIcon' => 'heroicon-o-paper-airplane',
                            'scheduleLabel' => 'Jun 15, 11:45 PM -> Jun 16, 3:45 AM',
                            'durationLabel' => '4:00h',
                            'isDeadhead' => false,
                            'badgeColor' => 'bg-blue-100 text-blue-900',
                            'downloadUrl' => 'https://www.flightaware.com/live/flight/N772CK',
                            'start' => '2026-06-15T23:45:00+00:00',
                            'end' => '2026-06-16T03:45:00+00:00',
                            'timezone' => 'UTC',
                            'metadata' => [
                                'flight_number' => 'CKS 240',
                                'origin' => 'ICN',
                                'destination' => 'HKG',
                                'tail_number' => 'N772CK',
                            ],
                        ]),
                    ],
                ]);
        });

        $this->extractRoster('stub');

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);
        $this->assertIsArray($result['parsed']['calendar_events'][0] ?? null);
        $this->assertSame('flight', $result['parsed']['calendar_events'][0]['type']);
        $this->assertSame('CKS 240', $result['parsed']['calendar_events'][0]['metadata']['flight_number']);
        $this->assertIsString($result['parsed']['calendar_events'][0]['download_id'] ?? null);
    }

    public function test_roster_parser_can_export_calendar_ics_from_parsed_result(): void
    {
        $text = <<<'TEXT'
        June 2026
        Details
        Jun 12 22:44 - Jun 13 01:17
        G4 368
        Pos
        AUS - CVG
        DH
        Jun 13 01:17 - Jun 13 07:35
        CVG - Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way
        6:18h
        TEXT;

        $this->extractRoster($text);
        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);
        $result = Cache::get($this->cacheKeyForSession($parseKey));

        $response = $this->get(route('parse.export', ['parse_key' => $result['parse_key']]));

        $response
            ->assertOk()
            ->assertHeader('content-type', 'text/calendar; charset=utf-8')
            ->assertHeader('content-disposition', 'attachment; filename="crew-compass.ics"')
            ->assertSee('BEGIN:VCALENDAR')
            ->assertSee('BEGIN:VEVENT')
            ->assertSee('SUMMARY:G4 368 AUS-CVG');
    }

    public function test_roster_parser_can_export_single_line_item_ics(): void
    {
        Http::preventStrayRequests();
        $airportLookup = $this->createMock(AirportLookupClient::class);
        $airportLookup->method('resolveByCodes')
            ->willReturn([
                'AUS' => AirportResolution::found(
                    'AUS',
                    new AirportData('KAUS', 'AUS', 'Austin-Bergstrom International Airport', 'Austin', 'Texas', 'United States'),
                ),
                'CVG' => AirportResolution::found(
                    'CVG',
                    new AirportData('KCVG', 'CVG', 'Cincinnati/Northern Kentucky International Airport', 'Hebron', 'Kentucky', 'United States'),
                ),
            ]);
        $this->app->instance(AirportLookupClient::class, $airportLookup);

        $text = <<<'TEXT'
        June 2026
        Details
        Jun 12 22:44 - Jun 13 01:17
        G4 368
        Pos
        AUS - CVG
        DH
        TEXT;

        $this->extractRoster($text);
        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);
        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $eventId = $result['parsed']['calendar_events'][0]['download_id'];

        $response = $this->get(route('parse.export.event', ['eventId' => $eventId, 'parse_key' => $result['parse_key']]));

        $response
            ->assertOk()
            ->assertHeader('content-type', 'text/calendar; charset=utf-8')
            ->assertHeader('content-disposition', 'attachment; filename="crew-compass-event-'.$eventId.'.ics"')
            ->assertSee('BEGIN:VCALENDAR')
            ->assertSee('BEGIN:VEVENT')
            ->assertSee('SUMMARY:G4 368 AUS-CVG')
            ->assertSee('DTSTART:20260612T224400Z')
            ->assertSee('DTEND:20260613T011700Z')
            ->assertSee('✈️ FLIGHT DETAILS')
            ->assertSee('Flight: G4 368')
            ->assertDontSee('Origin: AUS')
            ->assertDontSee('Destination: CVG')
            ->assertSee('Pos: DH')
            ->assertDontSee('Aircraft:')
            ->assertDontSee('Block time:')
            ->assertDontSee('Raw lines:');

        $ics = $this->unfoldIcs($response->getContent());
        $this->assertStringContainsString('Route: AUS (KAUS) ➔ CVG (KCVG)', $ics);
        $this->assertStringContainsString('UTC:   Jun 12 22:44z ➔ Jun 13 01:17z', $ics);
        $this->assertStringNotContainsString('Origin airport status:', $ics);
        $this->assertStringNotContainsString('Destination name:', $ics);
    }

    public function test_roster_parser_can_export_ics_with_nested_crew_metadata(): void
    {
        $text = <<<'TEXT'
        June 2026
        Details
        Jun 12 22:44 - Jun 13 01:17
        G4 368
        AUS - CVG
        Jane Doe 12345 FO CVG
        John Smith 67890 DH AUS
        TEXT;

        $this->extractRoster($text);
        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);
        $result = Cache::get($this->cacheKeyForSession($parseKey));

        $response = $this->get(route('parse.export', ['parse_key' => $result['parse_key']]));

        $response->assertOk();

        $ics = $this->unfoldIcs($response->getContent());

        $this->assertStringContainsString('👥 CREW (1 Ops / 1 DH)', $ics);
        $this->assertStringContainsString('• Jane Doe   │ FO │ CVG │ #12345', $ics);
        $this->assertStringContainsString('• John Smith │ DH │ AUS │ #67890', $ics);
    }

    public function test_per_event_export_uses_stable_download_id_instead_of_filtered_index(): void
    {
        $text = <<<'TEXT'
        June 2026
        Details
        Jun 12 22:44 - Jun 13 01:17
        G4 368
        Pos
        AUS - CVG
        DH
        Jun 13 01:17 - Jun 13 07:35
        CVG - Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way
        6:18h
        TEXT;

        $this->extractRoster($text, ['duty']);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);
        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $event = $result['parsed']['calendar_events'][0];

        $response = $this->get(route('parse.export.event', [
            'eventId' => $event['download_id'],
            'parse_key' => $result['parse_key'],
        ]));

        $response
            ->assertOk()
            ->assertSee('SUMMARY:G4 368 AUS-CVG')
            ->assertDontSee('Hotel: Holiday Inn Express & Suites Florence - Cincinnati Airport - Vandercar Way', false);
    }

    public function test_export_links_can_target_an_older_parse_result_in_the_same_session(): void
    {
        $firstText = <<<'TEXT'
        June 2026
        Details
        Jun 12 22:44 - Jun 13 01:17
        G4 368
        Pos
        AUS - CVG
        DH
        TEXT;

        $secondText = <<<'TEXT'
        June 2026
        Details
        Jun 13 09:35 - Jun 13 23:25
        K4 206
        Pos
        CVG - NRT
        FO
        AC
        Block
        77X
        13:50h
        TEXT;

        $this->extractRoster($firstText);
        $firstParseKey = session('latest_parse_key');
        $this->assertIsString($firstParseKey);
        $firstResult = Cache::get($this->cacheKeyForSession($firstParseKey));
        $firstEventId = $firstResult['parsed']['calendar_events'][0]['download_id'];

        $this->extractRoster($secondText);
        $secondParseKey = session('latest_parse_key');
        $this->assertIsString($secondParseKey);
        $secondResult = Cache::get($this->cacheKeyForSession($secondParseKey));

        $oldPageResponse = $this->get(route('parse.export.event', [
            'eventId' => $firstEventId,
            'parse_key' => $firstResult['parse_key'],
        ]));

        $currentPageResponse = $this->get(route('parse.export.event', [
            'eventId' => $secondResult['parsed']['calendar_events'][0]['download_id'],
            'parse_key' => $secondResult['parse_key'],
        ]));

        $oldPageResponse
            ->assertOk()
            ->assertSee('SUMMARY:G4 368 AUS-CVG')
            ->assertDontSee('SUMMARY:K4 206 CVG-NRT');

        $currentPageResponse
            ->assertOk()
            ->assertSee('SUMMARY:CKS 206 CVG-NRT')
            ->assertDontSee('SUMMARY:G4 368 AUS-CVG');
    }

    public function test_export_links_resolve_by_parse_key_even_after_session_changes(): void
    {
        $text = <<<'TEXT'
        June 2026
        Details
        Jun 12 22:44 - Jun 13 01:17
        G4 368
        Pos
        AUS - CVG
        DH
        TEXT;

        $this->extractRoster($text);

        $parseKey = session('latest_parse_key');
        $this->assertIsString($parseKey);
        $originalNamespace = $this->sessionCacheNamespace();

        $result = Cache::get($this->cacheKeyForSession($parseKey));
        $this->assertIsArray($result);

        session()->invalidate();
        session()->start();
        $this->assertNotSame($originalNamespace, $this->sessionCacheNamespace());

        $response = $this->get(route('parse.export', ['parse_key' => $parseKey]));

        $response
            ->assertOk()
            ->assertSee('SUMMARY:G4 368 AUS-CVG');
    }

    private function cacheKeyForSession(string $parseKey): string
    {
        return 'sessions:'.$this->sessionCacheNamespace().":parsed_results:{$parseKey}";
    }

    /** @param  list<string>  $eventTypes */
    private function extractRoster(string $text, array $eventTypes = []): void
    {
        app(JcaScheduleProcessor::class)->extractRoster(null, $text, $eventTypes);
    }

    private function sessionCacheNamespace(): string
    {
        return (string) session('parsed_results_namespace', session()->getId());
    }

    private function unfoldIcs(string $ics): string
    {
        return preg_replace('/\r\n[ \t]/', '', $ics) ?? $ics;
    }
}
