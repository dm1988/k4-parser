<?php

namespace Tests\Unit;

use App\Services\Schedule\Extractor\PublishedRosterParser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PublishedRosterParserTest extends TestCase
{
    public function test_it_parses_published_roster_text_into_events(): void
    {
        $text = <<<'TEXT'
Published Roster
Planning period:June 2026Fleet:All fleetsRank:All ranks
93614, Gonzalez David
Rank: FO	Base:KEF	Seniority:745
Passports:US (12Sep2028)Medical:MED (01Oct2026)Line check:777_LC (01Dec2026)Qualifications:B777
DateReport (UTC)TagsPosActivityFromTo Start (UTC)End (UTC)A/CLayoverTrip ID
12 Fri	FO  OFF
DHG4368AUS 22:44	13131
13 Sat	DHG4368 CVG	01:17 06:18
07:35	FO  206CVGNRT10:38 23:3177X11:59
14 Sun	FO   R2NRT 12:00 22:00
15 Mon	DHOZ107NRTICN00:00 02:30 20:50
23:50
16 Tue	AFO  240ICNHKG02:54 07:0077X
DHCX711HKGSIN09:00 12:50 22:30
17 Wed11:50	FO  265SINNGO15:25 22:0077X32:30
19 Fri07:00	FO  252NGOHKG09:00 13:1577V151:15
25 Thu21:00	FO  243HKG 23:00	77X
26 Fri	FO  243 ANC	09:1077X48:05
28 Sun09:45	FO  201ANCCVG11:45 18:0077X
01Jun-30Jun2026	Jan - Jun
OFF Days	9	33
Block time	58:01	273:04
DH time	25:27
Block time + DH time 83:28
Created 17Jun2026 02:12 (UTC) by 93614	  1 (  1)
TEXT;

        $parsed = app(PublishedRosterParser::class)->parse($text);
        $events = $parsed['calendar_events'];
        $trip = $parsed['trip'];

        $this->assertSame('FO', $trip['position']);
        $this->assertSame('KEF', $trip['base']);
        $this->assertSame('58:01', $trip['block_time']);
        $this->assertSame('01Jun-30Jun2026', $trip['roster_range']);
        $this->assertContains('CVG', $trip['layovers']);
        $this->assertContains('NRT', $trip['layovers']);
        $this->assertContains('HKG', $trip['layovers']);

        $this->assertGreaterThanOrEqual(10, count($events));

        $this->assertSame('duty', $events[0]['type']);
        $this->assertSame('G4 368', $events[0]['metadata']['flight_number']);
        $this->assertSame('Allegiant Air', $events[0]['metadata']['airline_name']);
        $this->assertSame('AUS', $events[0]['metadata']['origin']);
        $this->assertSame('CVG', $events[0]['metadata']['destination']);
        $this->assertTrue($events[0]['metadata']['deadhead']);
        $this->assertSame('deadhead', $events[0]['metadata']['duty_type']);
        $this->assertSame('13131', $events[0]['metadata']['trip_id']);
        $this->assertSame('2026-06-12T22:44:00+00:00', $events[0]['start']);
        $this->assertSame('2026-06-13T01:17:00+00:00', $events[0]['end']);

        $this->assertSame('layover', $events[1]['type']);
        $this->assertSame('CVG', $events[1]['metadata']['station']);
        $this->assertSame('06:18', $events[1]['metadata']['layover_duration']);
        $this->assertSame('2026-06-13T07:35:00+00:00', $events[1]['end']);

        $cks206 = collect($events)->firstWhere('metadata.flight_number', 'CKS 206');
        $this->assertNotNull($cks206);
        $this->assertSame('CVG', $cks206['metadata']['origin']);
        $this->assertSame('NRT', $cks206['metadata']['destination']);
        $this->assertSame('77X', $cks206['metadata']['aircraft']);
        $this->assertSame('2026-06-13T10:38:00+00:00', $cks206['start']);
        $this->assertSame('2026-06-13T23:31:00+00:00', $cks206['end']);

        $reserve = collect($events)->firstWhere('metadata.activity_code', 'R2');
        $this->assertNotNull($reserve);
        $this->assertSame('duty', $reserve['type']);
        $this->assertSame('R2 NRT', $reserve['title']);
        $this->assertSame('R2', $reserve['metadata']['duty_type']);

        $hkgAnc = collect($events)->firstWhere('metadata.flight_number', 'CKS 243');
        $this->assertNotNull($hkgAnc);
        $this->assertSame('HKG', $hkgAnc['metadata']['origin']);
        $this->assertSame('ANC', $hkgAnc['metadata']['destination']);
        $this->assertSame('2026-06-25T23:00:00+00:00', $hkgAnc['start']);
        $this->assertSame('2026-06-26T09:10:00+00:00', $hkgAnc['end']);
    }

    public function test_a_december_roster_can_open_in_november_and_close_in_january(): void
    {
        $text = <<<'TEXT'
Published Roster
Planning period:December 2026Fleet:All fleetsRank:All ranks
10001, Example Pilot
Rank: FO	Base:AUS	Seniority:1
Passports:US (01Jan2030)Medical:MED (01Jan2030)Line check:777_LC (01Jan2030)Qualifications:B777
DateReport (UTC)TagsPosActivityFromToStart (UTC)End (UTC)A/CLayoverTrip ID
30 Mon05:30	AFO  912ANCPVG07:40 17:4477X
AFO  913PVGICN21:53 23:4777X13:43
01 Tue	AFO   R2ICN 14:00 14:55
14:00	DHCX427ICNHKG16:55 21:00 25:10
31 Thu	FO  OFF
01 Fri06:10	AFO  256ANCHKG08:10 19:4577V24:40
02 Sat	FOPL-1IN7	00:35
Created 29Dec2026 03:13 (UTC) by 10001	  1 (  2)
Published Roster
Planning period:December 2026Fleet:All fleetsRank:All ranks
DateReport (UTC)TagsPosActivityFromToStart (UTC)End (UTC)A/CLayoverTrip ID
20:55	FO  201HKG 22:55	77V
03 Sun	FO  201 ANC	08:4577V24:15
01Dec-31Dec2026	Jan - Dec
TEXT;

        $events = collect(app(PublishedRosterParser::class)->parse($text)['calendar_events']);

        $starts = $events->whereNotNull('metadata.flight_number')->pluck('start', 'metadata.flight_number')->all();

        $this->assertSame('2026-11-30T07:40:00+00:00', $starts['CKS 912']);
        $this->assertSame('2026-11-30T21:53:00+00:00', $starts['CKS 913']);
        $this->assertSame('2026-12-01T14:00:00+00:00', $events->firstWhere('metadata.activity_code', 'R2')['start']);
        $this->assertSame('2027-01-01T08:10:00+00:00', $starts['CKS 256']);
        $this->assertSame('2027-01-02T22:55:00+00:00', $starts['CKS 201']);
        $this->assertSame('2027-01-03T08:45:00+00:00', $events->firstWhere('metadata.flight_number', 'CKS 201')['end']);
    }

    #[TestWith(['January 2027', '31 Thu', '2026-12-31'], 'previous month in the previous year')]
    #[TestWith(['December 2026', '30 Wed', '2026-12-30'], 'late day in the planning month')]
    #[TestWith(['March 2027', '26 Fri', '2027-02-26'], 'weekday fits both months')]
    #[TestWith(['March 2027', '30 Tue', '2027-03-30'], 'day missing from the previous month')]
    public function test_the_first_row_weekday_decides_the_opening_month(string $period, string $firstDay, string $expectedDate): void
    {
        $events = app(PublishedRosterParser::class)->parse(
            "Published Roster\nPlanning period:{$period}Fleet:All fleets\n{$firstDay}\tFO  256ANCHKG08:10 19:4577V",
        )['calendar_events'];

        $this->assertSame("{$expectedDate}T08:10:00+00:00", $events[0]['start']);
    }

    public function test_it_reads_rests_reserve_codes_and_split_reserves_and_skips_cancelled_flights(): void
    {
        $text = <<<'TEXT'
Published Roster
Planning period:December 2026Fleet:All fleetsRank:All ranks
01 Tue	AFO   R2ICN 14:00 14:55
14:00	DHCX427ICNHKG16:55 21:00 25:10
AFO 1IN7
02 Wed	AFO 1IN7	00:40
AFO   R1HKG 22:40
03 Thu	AFO   R1	00:25
AFO  241HKGANC02:57 12:4977X14:41
05 Sat	AFO FDR1ANC 10:15 23:30 11:00
06 Sun10:30	AFO220 CNLANCANC13:51 13:5677X
AFO220 CNLANCANC14:44 14:4577X
AFO FDR1ANC 15:00 22:10 12:35
07 Mon	AFO FDR1ANC 10:45 14:15 39:55
AFO 1IN7
09 Wed06:10	FO  256ANCHKG09:33 21:1077V24:40
FOPL-1IN7
10 Thu	FOPL-1IN7	00:35
Created 29Dec2026 03:13 (UTC) by 10001	  1 (  2)
Published Roster
22:20	FO  201HKG 23:55	77V
11 Fri	FO  201 ANC	08:4577V24:15
TEXT;

        $events = collect(app(PublishedRosterParser::class)->parse($text)['calendar_events'])->where('type', '!=', 'layover');

        $this->assertSame([
            'R2 ICN | 2026-12-01 14:00 | 2026-12-01 14:55',
            'CX 427 ICN-HKG | 2026-12-01 16:55 | 2026-12-01 21:00',
            '1-in-7 HKG | 2026-12-01 22:00 | 2026-12-02 22:00',
            'R1 HKG | 2026-12-02 22:40 | 2026-12-03 00:25',
            'CKS 241 HKG-ANC | 2026-12-03 02:57 | 2026-12-03 12:49',
            'FDR1 ANC | 2026-12-05 10:15 | 2026-12-05 23:30',
            'FDR1 ANC | 2026-12-06 15:00 | 2026-12-06 22:10',
            'FDR1 ANC | 2026-12-07 10:45 | 2026-12-07 14:15',
            '1-in-7 ANC (times estimated) | 2026-12-07 14:15 | 2026-12-08 14:15',
            'CKS 256 ANC-HKG | 2026-12-09 09:33 | 2026-12-09 21:10',
            '1-in-7 HKG | 2026-12-09 21:45 | 2026-12-10 21:45',
            'CKS 201 HKG-ANC | 2026-12-10 23:55 | 2026-12-11 08:45',
        ], $events->map(fn (array $event): string => implode(' | ', [
            $event['title'],
            substr(str_replace('T', ' ', $event['start']), 0, 16),
            substr(str_replace('T', ' ', $event['end']), 0, 16),
        ]))->values()->all());

        $reserve = $events->firstWhere('metadata.activity_code', 'FDR1');
        $this->assertSame('duty', $reserve['type']);
        $this->assertSame('R1', $reserve['metadata']['duty_type']);
        $this->assertSame('1in7', $events->firstWhere('metadata.activity_code', '1IN7')['type']);
    }
}
