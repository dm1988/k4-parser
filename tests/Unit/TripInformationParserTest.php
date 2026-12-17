<?php

namespace Tests\Unit;

use App\Enums\DutyEventType;
use App\Enums\ScheduleEventType;
use App\Models\Airline;
use App\Models\User;
use App\Services\Clients\AirlineCodeLookupClient;
use App\Services\Schedule\Extractor\TripDutyFlightContext;
use App\Services\Schedule\Extractor\TripInformationParser;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TripInformationParserTest extends TestCase
{
    #[DataProvider('dutyAssignments')]
    public function test_it_classifies_operational_duties_without_using_activity_codes_as_flight_numbers(string $activity, DutyEventType $expected): void
    {
        $text = "July 2026\nDetails\nDuty start 07:00\nFri {$activity} LAX-LAX 07:00 15:00 07:00 15:00 -\n24Jul Duty end 15:00";
        $event = app(TripInformationParser::class)->parse($text)['calendar_events'][0];

        $this->assertSame('duty', $event['type']);
        $this->assertSame($expected->value, $event['metadata']['duty_type']);
        $this->assertSame($expected->label().' LAX', $event['title']);
        $this->assertArrayNotHasKey('flight_number', $event['metadata']);
        $this->assertSame($activity, $event['metadata']['activity_code']);
    }

    public static function dutyAssignments(): array
    {
        return [
            ['R1', DutyEventType::ReserveR1],
            ['R2', DutyEventType::ReserveR2],
            ['R4', DutyEventType::ReserveR4],
            ['SIM', DutyEventType::Training],
            ['TRNG', DutyEventType::Training],
            ['GROUND', DutyEventType::Training],
        ];
    }

    public function test_it_classifies_noisy_r2_date_range_context_and_keeps_it_separate_from_an_overlapping_flight(): void
    {
        $text = <<<'TEXT'
October 2026
Details
Oct 10 07:00 - Oct 10 15:00
5 6 7 ® ° 10 #311 © R2 Stn Vv"
LAX LAX .
Duty LT Oct 10 07:00 - Oct 10 15:00
Oct 10 09:00 - Oct 10 11:00
K4 240
LAX - AUS | FO 77X 2:00h
TEXT;
        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];

        $this->assertCount(2, $events);
        $this->assertSame('R2 LAX', $events[0]['title']);
        $this->assertSame('R2', $events[0]['metadata']['duty_type']);
        $this->assertArrayNotHasKey('flight_number', $events[0]['metadata']);
        $this->assertSame('flight', $events[1]['type']);
    }

    #[DataProvider('dutyAssignments')]
    public function test_it_classifies_duty_assignments_with_a_route_in_date_range_format(string $activity, DutyEventType $expected): void
    {
        $event = app(TripInformationParser::class)->parse("October 2026\nDetails\nOct 10 07:00 - Oct 10 15:00\n{$activity}\nLAX - LAX")['calendar_events'][0];

        $this->assertSame('duty', $event['type']);
        $this->assertSame($expected->value, $event['metadata']['duty_type']);
        $this->assertSame($expected->label().' LAX', $event['title']);
        $this->assertArrayNotHasKey('flight_number', $event['metadata']);
    }

    public function test_missing_local_times_are_omitted_from_duty_context(): void
    {
        $context = new TripDutyFlightContext;

        $this->assertSame([], $context->extractFlightLocalTimes([]));
        $this->assertSame([], $context->extractFlightLocalTimes(['No local time data']));
        $this->assertSame(['leg_local_start' => 'Jun 15 15:00', 'leg_local_end' => 'Jun 15 17:00'], $context->extractFlightLocalTimes(['Leg LT Jun 15 15:00 - Jun 15 17:00']));
    }

    public function test_airline_database_failures_are_reported_before_using_bundled_data(): void
    {
        Exceptions::fake();
        $exception = new QueryException('testing', 'select name from airlines', [], new \RuntimeException('Database unavailable'));
        $originalResolver = Airline::getConnectionResolver();
        $resolver = $this->createMock(ConnectionResolverInterface::class);
        $resolver->method('connection')->willThrowException($exception);
        Airline::setConnectionResolver($resolver);

        try {
            $this->assertSame('United Airlines', app(AirlineCodeLookupClient::class)->airlineNameForIataCode(' ua '));
            Exceptions::assertReported(fn (QueryException $reported): bool => $reported === $exception);
        } finally {
            Airline::setConnectionResolver($originalResolver);
        }
    }

    public function test_it_merges_duty_context_into_the_overlapping_flight_and_preserves_other_flights(): void
    {
        $first = ['type' => 'flight', 'start' => '2026-06-15T08:00:00Z', 'end' => '2026-06-15T10:00:00Z', 'metadata' => ['raw_lines' => ['First flight']]];
        $second = ['type' => 'flight', 'start' => '2026-06-15T15:00:00Z', 'end' => '2026-06-15T17:00:00Z', 'metadata' => ['raw_lines' => ['Leg LT Jun 15 15:00 - Jun 15 17:00'], 'crew_count' => 2]];
        $duty = ['type' => 'duty', 'start' => '2026-06-15T14:00:00Z', 'end' => '2026-06-15T18:00:00Z', 'metadata' => ['raw_lines' => ['Duty LT Jun 15 14:00 - Jun 15 18:00'], 'station' => 'CVG', 'crew_count' => 3, 'crew' => [['name' => 'Crew member']]]];

        $events = (new TripDutyFlightContext)->attachDutyFlightContext([$first, $second, $duty]);

        $this->assertCount(2, $events);
        $this->assertSame($first, $events[0]);
        $this->assertSame(2, $events[1]['metadata']['crew_count']);
        $this->assertSame('CVG', $events[1]['metadata']['duty_station']);
        $this->assertSame('Jun 15 14:00', $events[1]['metadata']['duty_local_start']);
        $this->assertSame('Jun 15 17:00', $events[1]['metadata']['leg_local_end']);
        $this->assertSame($duty['metadata']['crew'], $events[1]['metadata']['crew']);
        $this->assertSame($duty['metadata']['raw_lines'], $events[1]['metadata']['duty_raw_lines']);
    }

    public function test_it_preserves_unmatched_duties(): void
    {
        $duty = ['type' => 'duty', 'start' => '2026-06-15T14:00:00Z', 'end' => '2026-06-15T18:00:00Z', 'metadata' => ['raw_lines' => ['Crew list']]];

        $this->assertSame([$duty], (new TripDutyFlightContext)->attachDutyFlightContext([$duty]));
    }

    public function test_it_preserves_year_rollover_and_normalizes_ocr_spacing_in_detail_sections(): void
    {
        $events = app(TripInformationParser::class)->parse("December 2026\r\nDetails\r\nDec 3123:45 – Jan 1 01:00\r\nK4 240\r\nICN - HKG | FO 77X 1:15h\r\nDuty Summary")['calendar_events'];

        $this->assertCount(1, $events);
        $this->assertSame('2026-12-31T23:45:00+00:00', $events[0]['start']);
        $this->assertSame('2027-01-01T01:00:00+00:00', $events[0]['end']);
    }

    public function test_it_uses_the_authenticated_users_airline_code_preferences(): void
    {
        $this->actingAs(User::factory()->make([
            'airline_iata_code' => 'AB',
            'airline_icao_code' => 'XYZ',
        ]));

        $text = <<<'TEXT'
Jun 15 23:45 - Jun 16 03:45
AB 240
ICN - HKG | AFO 77X 4:00h
TEXT;

        $event = app(TripInformationParser::class)->parse($text)['calendar_events'][0];

        $this->assertSame('XYZ 240', $event['metadata']['flight_number']);
        $this->assertSame('XYZ 240 ICN-HKG', $event['title']);
    }

    use RefreshDatabase;

    public function test_it_parses_a_duty_block_into_a_flight_event(): void
    {
        Airline::query()->create([
            'name' => 'Allegiant Air',
            'iata_code' => 'G4',
            'active' => true,
        ]);

        $text = <<<'TEXT'
June 2026
Details
Duty start 22:44
Fri DH G4368 AUS-CVG 17:44 21:17 22:44 01:17 -
12Jun Duty end 01:17
TEXT;

        $parsed = app(TripInformationParser::class)->parse($text);
        $event = $parsed['calendar_events'][0];

        $this->assertSame('duty', $event['type']);
        $this->assertSame('AUS - CVG (G4 368)', $event['title']);
        $this->assertSame('G4 368', $event['metadata']['flight_number']);
        $this->assertSame('Allegiant Air', $event['metadata']['airline_name']);
        $this->assertSame('AUS', $event['metadata']['origin']);
        $this->assertSame('CVG', $event['metadata']['destination']);
        $this->assertTrue($event['metadata']['deadhead']);
        $this->assertSame('2026-06-12T22:44:00+00:00', $event['start']);
        $this->assertSame('2026-06-13T01:17:00+00:00', $event['end']);
    }

    public function test_it_parses_a_non_deadhead_duty_block_into_a_flight_event(): void
    {
        $text = <<<'TEXT'
June 2026
Details
Duty start 09:35
Sat 206 CVG-NRT 09:35 23:25 09:35 23:25 13:50 77X
13Jun Duty end 23:25
TEXT;

        $parsed = app(TripInformationParser::class)->parse($text);
        $event = $parsed['calendar_events'][0];

        $this->assertSame('flight', $event['type']);
        $this->assertSame('CVG - NRT (206)', $event['title']);
        $this->assertSame('206', $event['metadata']['flight_number']);
        $this->assertSame('CVG', $event['metadata']['origin']);
        $this->assertSame('NRT', $event['metadata']['destination']);
        $this->assertFalse($event['metadata']['deadhead']);
        $this->assertSame('2026-06-13T09:35:00+00:00', $event['start']);
        $this->assertSame('2026-06-13T23:25:00+00:00', $event['end']);
    }

    public function test_it_parses_detail_sections_across_multiple_pdf_pages(): void
    {
        $text = <<<'TEXT'
Trip Information
Date:12Jul2026 Trip ID:15463
DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/C Cnx
Duty start 15:20
Sun 273 ANC-CVG09:4520:0517:4500:0506:2077X
12Jul Duty end 00:35
Duty Summary
Trip Information
Date:12Jul2026 Trip ID:15463
DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/C Cnx
Duty start 20:40
Tue 253 HKG-YHM06:4709:5122:4713:5115:0477X
21Jul Duty end 14:21
Duty Summary
Trip Information
Date:12Jul2026 Trip ID:15463
DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/C Cnx
Duty start 09:10
Mon DH 253ANC-CVG03:1013:2511:1017:25 - 77X
03Aug Duty end 17:55
Duty Summary
TEXT;

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];
        $lastEvent = $events[array_key_last($events)];

        $this->assertCount(3, $events);
        $this->assertSame('duty', $lastEvent['type']);
        $this->assertSame('ANC - CVG (CKS 253)', $lastEvent['title']);
        $this->assertSame('2026-08-03T11:10:00+00:00', $lastEvent['start']);
        $this->assertSame('2026-08-03T17:25:00+00:00', $lastEvent['end']);
    }

    public function test_it_reads_duty_blocks_when_the_pdf_text_has_no_space_after_dates(): void
    {
        $this->travelTo('2027-02-01');
        $text = "Trip Information\nDate:13Jun2026Trip ID:13131\nTrip Id: 13131\nOperates:Only on Fri 12Jun2026\n"
            ."DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/CCnx\n"
            ."Duty start\t22:44\nFri DH G4368AUS-CVG 17:4421:1722:4401:17 - \n12JunDuty end\t01:17\n"
            ."Duty start\t20:30\nTue 270 NRT-HKG 07:3011:3022:3003:3005:0077X \n16JunDuty end\t04:00\n"
            ."Duty start\t00:00\nThu PL-1IN7HKG-HKG 08:0008:0000:0000:00 - \n18JunDuty end\t00:00\n"
            .'Duty Summary';

        $parsed = app(TripInformationParser::class)->parse($text);

        $this->assertSame(
            [['duty', '2026-06-12T22:44:00+00:00', '2026-06-13T01:17:00+00:00'], ['flight', '2026-06-16T22:30:00+00:00', '2026-06-17T03:30:00+00:00'], ['1in7', '2026-06-18T00:00:00+00:00', '2026-06-19T00:00:00+00:00']],
            array_map(static fn (array $event): array => [$event['type'], $event['start'], $event['end']], $parsed['calendar_events']),
        );
        $this->assertSame('2026-06-16T20:30:00+00:00', $parsed['calendar_events'][1]['metadata']['report_utc']);
        $this->assertArrayNotHasKey('unparsed_activities', $parsed);
    }

    public function test_it_keeps_every_leg_and_the_printed_report_and_release_of_a_duty_block(): void
    {
        $text = <<<'TEXT'
Trip Information
Date:12Jul2026 Trip ID:15463
DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/C Cnx
Duty start 17:30
Fri 253 YHM-ATL15:3017:3019:3021:3002:0077V
Fri 254 ATL-ANC19:3022:5023:3006:5007:2077V
17Jul Duty end 07:20
Duty Summary
TEXT;

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];

        $this->assertSame(
            [['YHM - ATL (253)', '2026-07-17T19:30:00+00:00', '2026-07-17T21:30:00+00:00'], ['ATL - ANC (254)', '2026-07-17T23:30:00+00:00', '2026-07-18T06:50:00+00:00']],
            array_map(static fn (array $event): array => [$event['title'], $event['start'], $event['end']], $events),
        );

        foreach ($events as $event) {
            $this->assertSame('2026-07-17T17:30:00+00:00', $event['metadata']['report_utc']);
            $this->assertSame('2026-07-18T07:20:00+00:00', $event['metadata']['release_utc']);
        }
    }

    public function test_it_moves_january_duties_of_a_december_trip_into_the_next_year(): void
    {
        $text = <<<'TEXT'
Trip Information
Date:30Dec2026 Trip ID:15463
DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/C Cnx
Duty start 20:30
Thu 253 HKG-YHM06:3009:3022:3013:3015:0077X
31Dec Duty end 14:00
Duty start 09:10
Sat 253 ANC-CVG02:1012:2511:1017:2506:1577X
02Jan Duty end 17:55
Duty Summary
TEXT;

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];

        $this->assertSame(['2026-12-31T22:30:00+00:00', '2027-01-02T11:10:00+00:00'], array_column($events, 'start'));
        $this->assertSame(['2027-01-01T13:30:00+00:00', '2027-01-02T17:25:00+00:00'], array_column($events, 'end'));
    }

    public function test_it_classifies_trip_information_rest_and_one_in_seven_activities(): void
    {
        $text = <<<'TEXT'
Trip Information
Date:12Jul2026 Trip ID:15463
DayFlightDeparture-ArrivalStart(LT)End(LT)StartEndBlockA/C Cnx
Duty start 09:00
Mon 1IN7HKG-HKG17:0017:0009:0009:00 -
20Jul Duty end 09:00
Duty start 14:30
Wed 1IN7YHM-YHM10:3010:3014:3014:30 -
22Jul Duty end 14:30
Duty start 11:00
Fri R2 CVG-CVG07:0015:0011:0019:00 -
24Jul Duty end 19:00
Duty start 03:30
Sat R2 CVG-CVG23:3007:3003:3011:30 -
25Jul Duty end 11:30
Duty start 10:00
Sun PL-1IN7BRU-BRU12:0012:0010:0010:00 -
26Jul Duty end 10:00
Duty Summary
TEXT;

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];
        $eventsByDate = collect($events)->keyBy(
            static fn (array $event): string => substr($event['start'], 0, 10),
        );

        $this->assertSame(ScheduleEventType::OneInSeven->value, $eventsByDate['2026-07-20']['type']);
        $this->assertSame(ScheduleEventType::OneInSeven->value, $eventsByDate['2026-07-22']['type']);
        $this->assertSame(ScheduleEventType::Duty->value, $eventsByDate['2026-07-24']['type']);
        $this->assertSame(ScheduleEventType::Duty->value, $eventsByDate['2026-07-25']['type']);
        $this->assertSame(ScheduleEventType::OneInSeven->value, $eventsByDate['2026-07-26']['type']);
        $this->assertSame('R2', $eventsByDate['2026-07-25']['metadata']['activity_code']);
        $this->assertSame('1IN7', $eventsByDate['2026-07-26']['metadata']['activity_code']);
        $this->assertSame('2026-07-21T09:00:00+00:00', $eventsByDate['2026-07-20']['end']);
    }

    public function test_it_falls_back_to_the_bundled_airline_data_when_the_database_has_no_matching_airline(): void
    {
        $text = <<<'TEXT'
July 2026
Details
Duty start 15:09
Sun DH UA5445 LAX-AUS 15:09 18:29 15:09 18:29 -
5Jul Duty end 18:29
TEXT;

        $parsed = app(TripInformationParser::class)->parse($text);
        $event = $parsed['calendar_events'][0];

        $this->assertSame('LAX - AUS (UA 5445)', $event['title']);
        $this->assertSame('UA 5445', $event['metadata']['flight_number']);
        $this->assertSame('United Airlines', $event['metadata']['airline_name']);
    }

    public function test_it_does_not_extract_a_confirmation_number_as_a_commercial_deadhead_tail_number(): void
    {
        Airline::query()->create([
            'name' => 'Cathay Pacific',
            'iata_code' => 'CX',
            'active' => true,
        ]);

        $text = <<<'TEXT'
September 2026
Details
Sep 16 23:00 - Sep 17 02:50
cS CX 413 Pos Cxn a
ICN - HKG | DH 02:50h
Leg LT
Sep 17 08:00 - Sep 17 10:50
Duty LT Sep 17 06:00 - Sep 17 16:55 Catering Not Ordered
CNF #: BHJCHN
Crew list
Name Crew Pos Base
* David Gonzalez 72860 DH NUS
TEXT;

        $event = app(TripInformationParser::class)->parse($text)['calendar_events'][0];

        $this->assertSame(ScheduleEventType::Duty->value, $event['type']);
        $this->assertSame('CX 413', $event['metadata']['flight_number']);
        $this->assertSame('Cathay Pacific', $event['metadata']['airline_name']);
        $this->assertArrayNotHasKey('tail_number', $event['metadata']);
        $this->assertArrayNotHasKey('flightaware_url', $event['metadata']);
    }

    public function test_it_extracts_a_labeled_tail_number_with_trailing_ocr_noise_before_customer_data(): void
    {
        $text = <<<'TEXT'
Sep 26 15:30 - Sep 26 21:30
@ K4 523 Pos AC Block
ANC - ORD | FO 77V 6:00h
Tail id N771CK_ Leg LT Sep 26 07:30 - Sep 26 16:30 Duty LT Sep 26 05:30 - Sep 26 17:00
Customer FEDEX LOGISTICS Catering Not Ordered
TEXT;

        $event = app(TripInformationParser::class)->parse($text)['calendar_events'][0];

        $this->assertSame('N771CK', $event['metadata']['tail_number']);
        $this->assertSame('https://www.flightaware.com/live/flight/N771CK', $event['metadata']['flightaware_url']);
    }

    public function test_it_preserves_company_flight_numbers_for_deadheads_with_an_aircraft_model(): void
    {
        $text = <<<'TEXT'
July 2026
Details
Duty start 09:00
Thu DH 208NRT-HKG19:5123:0310:5115:03 - 74Y
16Jul Duty end 15:33
TEXT;

        $event = app(TripInformationParser::class)->parse($text)['calendar_events'][0];

        $this->assertSame(ScheduleEventType::Duty->value, $event['type']);
        $this->assertSame('NRT - HKG (CKS 208)', $event['title']);
        $this->assertSame('CKS 208', $event['metadata']['flight_number']);
        $this->assertSame('208', $event['metadata']['activity_code']);
        $this->assertSame('74Y', $event['metadata']['aircraft']);
        $this->assertNull($event['metadata']['airline_name']);
    }

    public function test_it_extracts_trip_summary_fields_from_roster_text(): void
    {
        $text = <<<'TEXT'
Trip Information
Date: 13Jun2026
Trip Id: 13131
Crew: 2FO
Homebase: AUS
Block Time: 54:15
TEXT;

        $parsed = app(TripInformationParser::class)->parse($text);
        $trip = $parsed['trip'];

        $this->assertSame('13131', $trip['trip_number']);
        $this->assertSame('FO', $trip['position']);
        $this->assertSame('AUS', $trip['base']);
        $this->assertSame('54:15', $trip['block_time']);
        $this->assertSame('13Jun2026', $trip['roster_range']);
        $this->assertSame([], $parsed['calendar_events']);
    }

    public function test_a_deadheading_crew_member_does_not_mark_an_operating_assignment_as_deadhead(): void
    {
        $text = <<<'TEXT'
Jul 23 15:35 - Jul 23 18:05
@ K4 255 Pos AC Block Nn
JFK - CVG | AFO 77X 2:30h
Tail id N794CK Leg LT
Jul 23 15:35 - Jul 23 18:05
Duty LT Jul 23 10:10 - Jul 23 18:35 Customer DHL 777 NET
Catering Ordered
Crew list
Name Crew Pos Base
x Adam Spencer 70853 CP TYS
x Cameron Stovold 71835 FO LAX
Ww Anthony Sabanski 73511 DH JAX
Ww Tiyal Bell 4325 OB CLD
* David Gonzalez 93614 AFO NUS
TEXT;

        $parsed = app(TripInformationParser::class)->parse($text);
        $event = $parsed['calendar_events'][0];

        $this->assertSame('flight', $event['type']);
        $this->assertSame('AFO', $event['metadata']['position']);
        $this->assertFalse($event['metadata']['deadhead']);
        $this->assertSame(5, $event['metadata']['crew_count']);
        $this->assertSame(3, $event['metadata']['operating_crew_count']);
        $this->assertSame(1, $event['metadata']['deadheading_crew_count']);
        $this->assertSame('Anthony Sabanski', $event['metadata']['crew'][2]['name']);
        $this->assertTrue($event['metadata']['crew'][2]['deadheading']);
    }

    public function test_a_deadhead_assignment_is_classified_from_its_flight_position(): void
    {
        $text = <<<'TEXT'
Jul 23 15:35 - Jul 23 18:05
K4 255
JFK - CVG | DH 77X 2:30h
TEXT;

        $parsed = app(TripInformationParser::class)->parse($text);
        $event = $parsed['calendar_events'][0];

        $this->assertSame('duty', $event['type']);
        $this->assertSame('DH', $event['metadata']['position']);
        $this->assertTrue($event['metadata']['deadhead']);
    }

    #[DataProvider('mixedCaseFlightRoutes')]
    public function test_it_recognizes_mixed_case_ocr_routes_with_a_flight_position(string $route, string $position, string $type): void
    {
        $text = "November 2026\nNov 27 18:45 - Nov 28 07:15\nK4 219 Pos AC\n{$route} | {$position} 77V";

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];

        $this->assertCount(1, $events);
        $this->assertSame($type, $events[0]['type']);
        $this->assertSame('NGO', $events[0]['metadata']['origin']);
        $this->assertSame('CVG', $events[0]['metadata']['destination']);
        $this->assertSame($position, $events[0]['metadata']['position']);
        $this->assertSame('CKS 219 NGO-CVG', $events[0]['title']);
        $this->assertSame($position === 'DH', $events[0]['metadata']['deadhead']);
        $this->assertSame('2026-11-27T18:45:00+00:00', $events[0]['start']);
        $this->assertSame('2026-11-28T07:15:00+00:00', $events[0]['end']);
        $this->assertArrayNotHasKey('hotel', $events[0]['metadata']);
    }

    public static function mixedCaseFlightRoutes(): array
    {
        return [
            'mixed case deadhead destination' => ['NGO - CvG', 'DH', 'duty'],
            'mixed case operating origin' => ['NgO - CVG', 'FO', 'flight'],
            'lowercase airports' => ['ngo - cvg', 'AFO', 'flight'],
        ];
    }

    #[DataProvider('hotelsWithThreeLetterWords')]
    public function test_it_preserves_layovers_with_three_letter_words_in_the_hotel_name(string $hotel): void
    {
        $text = "November 2026\nNov 28 07:15 - Nov 29 07:15\nCVG - {$hotel}";

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];

        $this->assertCount(1, $events);
        $this->assertSame('layover', $events[0]['type']);
        $this->assertSame('CVG', $events[0]['metadata']['station']);
        $this->assertSame($hotel, $events[0]['metadata']['hotel']);
    }

    public static function hotelsWithThreeLetterWords(): array
    {
        return [
            'article' => ['The Westin'],
            'adjective' => ['New World Hotel'],
        ];
    }

    public function test_it_ignores_ocr_date_ranges_with_invalid_month_abbreviations(): void
    {
        $text = <<<'TEXT'
Sep 23 01:25 - Sep 23 03:45
K4 218
NRT - ICN | FO 77X 2:20h
Sep 23 03:45 - Sep 23 04:15
ICN
0:30
- - Sen 23 04:15 - Sen 24 00:30
Work Period: Sep 12 00:00 - Sep 28 00:00
San 98 00:00 - Sen 78 23:59
TEXT;

        $events = app(TripInformationParser::class)->parse($text)['calendar_events'];

        $this->assertCount(2, $events);
        $this->assertSame('CKS 218 NRT-ICN', $events[0]['title']);
        $this->assertSame('Duty ICN', $events[1]['title']);
    }
}
