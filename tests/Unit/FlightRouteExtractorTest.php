<?php

namespace Tests\Unit;

use App\DTOs\AirportData;
use App\DTOs\AirportResolution;
use App\Exceptions\FlightPlanDataConflictException;
use App\Exceptions\FlightRouteNotFoundException;
use App\Services\Clients\AirportLookupClient;
use App\Services\FlightPlan\Extractor\FlightPlanTextExtractor;
use App\Services\FlightPlan\Extractor\FlightRouteExtractor;
use App\Services\FlightPlan\Extractor\PdfImagePageTextExtractor;
use App\Services\Infrastructure\AirportCodeCache;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class FlightRouteExtractorTest extends TestCase
{
    public function test_extract_route_from_text_returns_the_route_block(): void
    {
        $extractor = $this->makeExtractor();

        $text = <<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA UZ152 UKLEN UL310 ARULA UM400 CBA UZ105
 UMKAL UMKAL6A
-SCEL0322 SAME
-PBN/A1L1B1C1D1O1S2 NAV/Z1 RNP2 COM/SAT PHONE  52472150 DAT/1FANSE
 SUR/260B RSP180 CANMANDATE DOF/260627 REG/N773CK)
TEXT;

        $route = $extractor->extractRouteFromText($text);

        $this->assertSame("OSUDO4A ASETA UZ152 UKLEN UL310 ARULA UM400 CBA UZ105\nUMKAL UMKAL6A", $route);
    }

    public function test_extract_route_from_flattened_pdf_text_returns_the_route_block(): void
    {
        $extractor = $this->makeExtractor();

        $text = <<<'TEXT'
(FPL-CKS272-IS-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1-SBKP1000-N0487F360 OSUDO4A ASETA UZ152 UKLEN UL310 ARULA UM400 CBA UZ105 UMKAL UMKAL6A-SCEL0322 SAME-PBN/A1L1B1C1D1O1S2 NAV/Z1)
TEXT;

        $route = $extractor->extractRouteFromText($text);

        $this->assertSame('OSUDO4A ASETA UZ152 UKLEN UL310 ARULA UM400 CBA UZ105 UMKAL UMKAL6A', $route);
    }

    #[DataProvider('routePageLabels')]
    public function test_route_extraction_removes_pdf_page_labels(string $routeText, string $expectedRoute): void
    {
        $extractor = $this->makeExtractor();
        $text = '(FPL-CKS241-IS-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1'
            .'-PANC1040-N0489F330 '.$routeText.'-KMIA0712 KRSW-PBN/A1L1B1C1D1O1S2)';

        $this->assertSame($expectedRoute, $extractor->extractRouteFromText($text));

        $flightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertSame($expectedRoute, $flightPlan['route']);
        $this->assertSame('PANC', $flightPlan['departure']);
        $this->assertSame('KMIA', $flightPlan['destination']);
        $this->assertSame('KRSW', $flightPlan['alternate']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function routePageLabels(): array
    {
        $reportedRoute = 'DCT ELLAM DCT TIEKL DCT OMSUN DCT 61N130W 60N120W 58N110W/N0491F330 DCT PETMA DCT YQD DCT GABOV DCT SUZLI DCT FGHRN MADII7';

        return [
            'reported duplicate footer' => [$reportedRoute.' KALITTA BRIEF PAGE 2 OF 79 PAGE 2 OF 79', $reportedRoute],
            'standalone page label' => ['DCT ELLAM PAGE 12 OF 100 DCT PETMA', 'DCT ELLAM DCT PETMA'],
            'page break inside route' => ["DCT ELLAM\nKALITTA BRIEF PAGE 2 OF 79\nPAGE 2 OF 79\fDCT PETMA", "DCT ELLAM\nDCT PETMA"],
            'wrapped mixed case label' => ["DCT ELLAM Kalitta\tBrief\nPage 2\nOf 79 DCT PETMA", 'DCT ELLAM DCT PETMA'],
            'header before route' => ['KALITTA BRIEF PAGE 3 OF 79 DCT PETMA', 'DCT PETMA'],
            'similar route tokens preserved' => ['DCT PAGE DCT BRIEF DCT PAGE2 DCT MADII7', 'DCT PAGE DCT BRIEF DCT PAGE2 DCT MADII7'],
        ];
    }

    public function test_route_containing_only_pdf_page_labels_is_rejected(): void
    {
        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage('empty');

        $this->makeExtractor()->extractRouteFromText(
            '(FPL-CKS241-IS-B77L/H-SDE2-PANC1040-N0489F330 KALITTA BRIEF PAGE 2 OF 79 PAGE 2 OF 79-KMIA0712)'
        );
    }

    public function test_extracts_flight_plan_details_when_equipment_and_departure_are_on_different_pages(): void
    {
        $extractor = $this->makeExtractor();
        $text = <<<'TEXT'
(FPL-CKS204-IS-B77W/H-SDE2E3GHIJ1J4J7M3P2RWXYZ/LB1D1G1
KALITTA BRIEF PAGE 2 OF 100
PAGE 2 OF 100

-RKSI1505-N0487F400 BOPTA2A BOPTA Z51 BEDES Y711 MUGUS Y742 SALMI Q11 DRAKE A1 ELATO V522 MAGOG/N0486F260 V522 ABBEY-VHHH0306 ZGSZ-PBN/A1L1B1C1D1O1S2)
TEXT;

        $flightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertSame('RKSI', $flightPlan['departure']);
        $this->assertSame('VHHH', $flightPlan['destination']);
        $this->assertSame('ZGSZ', $flightPlan['alternate']);
        $this->assertSame('BOPTA2A BOPTA Z51 BEDES Y711 MUGUS Y742 SALMI Q11 DRAKE A1 ELATO V522 MAGOG/N0486F260 V522 ABBEY', $flightPlan['route']);
        $this->assertSame($flightPlan['route'], $extractor->extractRouteFromText($text));
    }

    public function test_extract_flight_plan_data_from_text_returns_route_and_enriched_airports(): void
    {
        $departureAirport = new AirportData('PANC', 'ANC', 'Ted Stevens Anchorage International Airport', 'Anchorage', 'Alaska', 'United States');
        $destinationAirport = new AirportData('KMIA', 'MIA', 'Miami International Airport', 'Miami', 'Florida', 'United States');
        $alternateAirport = new AirportData('KRSW', 'RSW', 'Southwest Florida International Airport', 'Fort Myers', 'Florida', 'United States');

        $extractor = $this->makeExtractor(airportLookupClient: $this->fakeAirportLookupClient([
            'PANC' => $departureAirport,
            'KMIA' => $destinationAirport,
            'KRSW' => $alternateAirport,
        ]));

        $text = <<<'TEXT'
(FPL-CKS241-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-PANC1040
-N0489F330 DCT JOH DCT YAK J541 SSR DCT 5726N13228W DCT YXS DCT
 DESNU DCT HASOS DCT TIMMR DCT FSD Q19 DSM/N0486F350 J45 IRK DCT
 FAM J151 GETME DCT VLKNN Q139 MGMRY DCT ACORI FROGZ5
-KMIA0712 KRSW
-PBN/A1L1B1C1D1O1S2 NAV/Z1)
TEXT;

        $flightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertSame([
            'departure' => 'PANC',
            'destination' => 'KMIA',
            'alternate' => 'KRSW',
            'departure_airport' => $departureAirport,
            'destination_airport' => $destinationAirport,
            'alternate_airport' => $alternateAirport,
            'departure_runway' => null,
            'arrival_runway' => null,
            'departure_sid' => null,
            'arrival_star' => null,
            'distance_nautical_miles' => null,
            'route' => "DCT JOH DCT YAK J541 SSR DCT 5726N13228W DCT YXS DCT\nDESNU DCT HASOS DCT TIMMR DCT FSD Q19 DSM/N0486F350 J45 IRK DCT\nFAM J151 GETME DCT VLKNN Q139 MGMRY DCT ACORI FROGZ5",
        ], $flightPlan);
    }

    public function test_extract_flight_plan_data_from_text_returns_planned_runways_sid_and_star(): void
    {
        $extractor = $this->makeExtractor();

        $flightPlan = $extractor->extractFlightPlanDataFromText(<<<'TEXT'
PLANNED TO DEPT RUNWAY: 25R   SUMMR2 SCTRR
PLANNED TO ARRV RUNWAY: 33R   GUKDO GUKD2E
(FPL-CKS025-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-KLAX1000
-N0487F360 SUMMR2 SCTRR DCT GUKDO GUKD2E
-RKSI1210)
TEXT);

        $this->assertSame('25R', $flightPlan['departure_runway']);
        $this->assertSame('33R', $flightPlan['arrival_runway']);
        $this->assertSame('SUMMR2 SCTRR', $flightPlan['departure_sid']);
        $this->assertSame('GUKDO GUKD2E', $flightPlan['arrival_star']);
    }

    public function test_extract_flight_plan_data_from_flattened_pdf_text_returns_planned_runways_sid_and_star(): void
    {
        $extractor = $this->makeExtractor();

        $flightPlan = $extractor->extractFlightPlanDataFromText(<<<'TEXT'
KALITTA AIR RELEASE TIME 2154     ********************************************************************* BASED ON FORECAST WINDS:          PLANNED TO DEPT RUNWAY: 25R   SUMMR2 SCTRR          PLANNED TO ARRV RUNWAY: 33R   GUKDO GUKD2E.     ******************************************************************     * REFER TO FSA PRIOR TO DEPARTURE
ETOPS 60/180ETP1  KSFO-PACD  N45  43.7  W143  53.1  ALL ENGINE/DECOMPRESSION/LRC TIME TO ETP: 03:09
ETP1  KSFO-PACD  N46 01.0  W144 35.5  1EO/DRIFTDOWN/84M/320KIAS
ETP1  PACD-RJSS  N47 02.0  W145 36.5  ALL ENGINE/DECOMPRESSION/LRC
ETP2  PACD-RJSS  N51  48.6  E164  12.8  ALL ENGINE/DECOMPRESSION/LRC TIME TO ETP: 07:42
N40 31.1 W131 22.6(EENT) 0238 288 340
N45 19.3 E151 36.4(EEXP)
(FPL-CKS256-IS-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1-KLAX0220-N0487F340 SUMMR2 SCTRR DCT GUKDO GUKDO2E-RKSI1210 RKTU-PBN/A1L1B1C1D1O1S2)
TEXT);

        $this->assertSame('25R', $flightPlan['departure_runway']);
        $this->assertSame('33R', $flightPlan['arrival_runway']);
        $this->assertSame('SUMMR2 SCTRR', $flightPlan['departure_sid']);
        $this->assertSame('GUKDO GUKD2E', $flightPlan['arrival_star']);
    }

    public function test_planned_runway_extraction_stops_at_asterisks_and_allows_a_missing_sid(): void
    {
        $flightPlan = $this->makeExtractor()->extractFlightPlanDataFromText(<<<'TEXT'
PLANNED TO DEPT RUNWAY: 33          PLANNED TO ARRV RUNWAY: 33L   OLMEN OLME2E     ******************************************************************     * THE CURRENT AIMS OPERATIONAL PROGRAM SOFTWARE LOADED IN N794CK *
(FPL-CKS093-IS-B77L/H-SDE2-ZSOF0330-N0487F340 DCT OLMEN OLME2E-RKSI0600)
TEXT);

        $this->assertSame('33', $flightPlan['departure_runway']);
        $this->assertNull($flightPlan['departure_sid']);
        $this->assertSame('33L', $flightPlan['arrival_runway']);
        $this->assertSame('OLMEN OLME2E', $flightPlan['arrival_star']);
    }

    public function test_sample_flight_release_extracts_planned_runways_sid_and_star(): void
    {
        $extractor = $this->makeExtractor();
        $samplePath = storage_path('app/private/test_data/CKS025625KLAX.pdf');

        if (! is_file($samplePath)) {
            $this->markTestSkipped('The private flight-release PDF fixture is not available.');
        }

        $flightPlan = $extractor->extractFlightPlanData($samplePath);

        $this->assertSame('25R', $flightPlan['departure_runway']);
        $this->assertSame('33R', $flightPlan['arrival_runway']);
        $this->assertSame('SUMMR2 SCTRR', $flightPlan['departure_sid']);
        $this->assertSame('GUKDO GUKD2E', $flightPlan['arrival_star']);
    }

    public function test_extract_flight_plan_data_sets_planned_runway_values_to_null_when_lines_are_missing(): void
    {
        $extractor = $this->makeExtractor();

        $flightPlan = $extractor->extractFlightPlanDataFromText(<<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SCEL0322)
TEXT);

        $this->assertNull($flightPlan['departure_runway']);
        $this->assertNull($flightPlan['arrival_runway']);
        $this->assertNull($flightPlan['departure_sid']);
        $this->assertNull($flightPlan['arrival_star']);
    }

    public function test_extract_route_uses_the_pdf_parser_output(): void
    {
        $document = $this->createMock(Document::class);
        $document->method('getPages')->willReturn([]);
        $document->expects($this->once())
            ->method('getText')
            ->willReturn("(FPL-CKS272-IS\n-N0487F360 OSUDO4A ASETA\n-SCEL0322)");

        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())
            ->method('parseFile')
            ->with('/tmp/flight-release.pdf')
            ->willReturn($document);

        $extractor = $this->makeExtractor($parser);

        $this->assertSame('OSUDO4A ASETA', $extractor->extractRoute('/tmp/flight-release.pdf'));
    }

    public function test_extract_flight_plan_data_uses_the_pdf_parser_output(): void
    {
        $document = $this->createMock(Document::class);
        $document->method('getPages')->willReturn([]);
        $document->expects($this->once())
            ->method('getText')
            ->willReturn("(FPL-CKS272-IS\n-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1\n-SBKP1000\n-N0487F360 OSUDO4A ASETA\n-SCEL0322 SAME)");

        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())
            ->method('parseFile')
            ->with('/tmp/flight-release.pdf')
            ->willReturn($document);

        $extractor = $this->makeExtractor($parser);

        $this->assertSame([
            'departure' => 'SBKP',
            'destination' => 'SCEL',
            'alternate' => 'SAME',
            'departure_airport' => null,
            'destination_airport' => null,
            'alternate_airport' => null,
            'departure_runway' => null,
            'arrival_runway' => null,
            'departure_sid' => null,
            'arrival_star' => null,
            'distance_nautical_miles' => null,
            'route' => 'OSUDO4A ASETA',
        ], $extractor->extractFlightPlanData('/tmp/flight-release.pdf'));
    }

    public function test_separate_extractor_instances_reuse_pdf_text_from_the_configured_cache_repository(): void
    {
        $pdfText = "(FPL-CKS272-IS\n-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1\n-SBKP1000\n-N0487F360 OSUDO4A ASETA\n-SCEL0322 SAME)";
        $document = $this->createMock(Document::class);
        $document->method('getPages')->willReturn([]);
        $document->expects($this->once())
            ->method('getText')
            ->willReturn($pdfText);

        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())
            ->method('parseFile')
            ->with(__FILE__)
            ->willReturn($document);

        $cache = app(Repository::class);
        $cacheKey = 'flight-plan-extractor:v3:pdf-text:r200:'.hash_file('sha256', __FILE__);
        $cache->forget($cacheKey);
        $firstExtractor = $this->makeExtractor($parser, cache: $cache);
        $secondExtractor = $this->makeExtractor($parser, cache: $cache);

        $this->assertSame('OSUDO4A ASETA', $firstExtractor->extractRoute(__FILE__));
        $this->assertSame([
            'departure' => 'SBKP',
            'destination' => 'SCEL',
            'alternate' => 'SAME',
            'departure_airport' => null,
            'destination_airport' => null,
            'alternate_airport' => null,
            'departure_runway' => null,
            'arrival_runway' => null,
            'departure_sid' => null,
            'arrival_star' => null,
            'distance_nautical_miles' => null,
            'route' => 'OSUDO4A ASETA',
        ], $secondExtractor->extractFlightPlanData(__FILE__));
        $this->assertSame($pdfText, $cache->get($cacheKey));
    }

    public function test_pdf_text_cache_is_invalidated_when_file_contents_change_at_the_same_path(): void
    {
        $path = tempnam('/tmp', 'flight-release-cache-');
        $this->assertIsString($path);

        $firstDocument = $this->createMock(Document::class);
        $firstDocument->method('getPages')->willReturn([]);
        $firstDocument->expects($this->once())
            ->method('getText')
            ->willReturn("(FPL-CKS272-IS\n-N0487F360 OSUDO4A ASETA\n-SCEL0322)");

        $secondDocument = $this->createMock(Document::class);
        $secondDocument->method('getPages')->willReturn([]);
        $secondDocument->expects($this->once())
            ->method('getText')
            ->willReturn("(FPL-CKS273-IS\n-N0487F360 DCT KEMAX UL9\n-SCEL0322)");

        $parser = $this->createMock(Parser::class);
        $parser->expects($this->exactly(2))
            ->method('parseFile')
            ->with($path)
            ->willReturnOnConsecutiveCalls($firstDocument, $secondDocument);

        $extractor = $this->makeExtractor($parser);

        try {
            file_put_contents($path, 'first PDF contents');
            $this->assertSame('OSUDO4A ASETA', $extractor->extractRoute($path));

            file_put_contents($path, 'different PDF contents');
            $this->assertSame('DCT KEMAX UL9', $extractor->extractRoute($path));
        } finally {
            unlink($path);
        }
    }

    public function test_container_injects_the_airport_lookup_client(): void
    {
        $lookups = [];
        $airportLookupClient = $this->createMock(AirportLookupClient::class);
        $airportLookupClient->expects($this->once())
            ->method('resolveByIcaos')
            ->with(['SBKP', 'SCEL'])
            ->willReturnCallback(function (array $icaos) use (&$lookups): array {
                $lookups = $icaos;

                return [
                    'SBKP' => AirportResolution::missing('SBKP'),
                    'SCEL' => AirportResolution::missing('SCEL'),
                ];
            });
        $this->app->instance(AirportLookupClient::class, $airportLookupClient);

        $extractor = app(FlightRouteExtractor::class);
        $extractor->extractFlightPlanDataFromText(<<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SCEL0322)
TEXT);

        $this->assertSame(['SBKP', 'SCEL'], $lookups);
    }

    public function test_airport_lookups_reuse_cached_resolutions(): void
    {
        $departureAirport = new AirportData('SBKP', 'VCP', 'Viracopos International Airport', 'Campinas', 'Sao Paulo', 'Brazil');
        $destinationAirport = new AirportData('SCEL', 'SCL', 'Arturo Merino Benitez International Airport', 'Santiago', null, 'Chile');
        $airportLookupClient = $this->createMock(AirportLookupClient::class);
        $airportLookupClient->expects($this->once())
            ->method('resolveByIcaos')
            ->with(['SBKP', 'SCEL'])
            ->willReturn([
                'SBKP' => AirportResolution::found('SBKP', $departureAirport),
                'SCEL' => AirportResolution::found('SCEL', $destinationAirport),
            ]);
        $extractor = $this->makeExtractor(airportLookupClient: $airportLookupClient);
        $text = <<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SCEL0322)
TEXT;

        $firstFlightPlan = $extractor->extractFlightPlanDataFromText($text);
        $secondFlightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertSame($departureAirport, $firstFlightPlan['departure_airport']);
        $this->assertSame($destinationAirport, $firstFlightPlan['destination_airport']);
        $this->assertEquals($departureAirport, $secondFlightPlan['departure_airport']);
        $this->assertEquals($destinationAirport, $secondFlightPlan['destination_airport']);
    }

    public function test_identical_route_stations_are_resolved_once_per_parse(): void
    {
        $airport = new AirportData('SBKP', 'VCP', 'Viracopos International Airport', 'Campinas', 'Sao Paulo', 'Brazil');
        Cache::shouldReceive('get')
            ->once()
            ->with('airport:v1:icao:SBKP')
            ->andReturnNull();
        Cache::shouldReceive('put')->once();
        $airportLookupClient = $this->createMock(AirportLookupClient::class);
        $airportLookupClient->expects($this->once())
            ->method('resolveByIcaos')
            ->with(['SBKP'])
            ->willReturn([
                'SBKP' => AirportResolution::found('SBKP', $airport),
            ]);
        $extractor = $this->makeExtractor(airportLookupClient: $airportLookupClient);

        $flightPlan = $extractor->extractFlightPlanDataFromText(<<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SBKP0322 SBKP)
TEXT);

        $this->assertSame($airport, $flightPlan['departure_airport']);
        $this->assertSame($airport, $flightPlan['destination_airport']);
        $this->assertSame($airport, $flightPlan['alternate_airport']);
    }

    public function test_airport_provider_failures_remain_non_fatal_and_are_cached(): void
    {
        $airportLookupClient = $this->createMock(AirportLookupClient::class);
        $airportLookupClient->expects($this->once())
            ->method('resolveByIcaos')
            ->with(['SBKP', 'SCEL'])
            ->willReturn([
                'SBKP' => AirportResolution::unavailable('SBKP'),
                'SCEL' => AirportResolution::unavailable('SCEL'),
            ]);
        $extractor = $this->makeExtractor(airportLookupClient: $airportLookupClient);
        $text = <<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SCEL0322)
TEXT;

        $firstFlightPlan = $extractor->extractFlightPlanDataFromText($text);
        $secondFlightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertNull($firstFlightPlan['departure_airport']);
        $this->assertNull($firstFlightPlan['destination_airport']);
        $this->assertNull($secondFlightPlan['departure_airport']);
        $this->assertNull($secondFlightPlan['destination_airport']);
    }

    public function test_extract_flight_plan_data_from_text_sets_alternate_to_null_when_not_listed(): void
    {
        $extractor = $this->makeExtractor();

        $text = <<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SCEL0322
-PBN/A1L1B1C1D1O1S2 NAV/Z1)
TEXT;

        $flightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertNull($flightPlan['alternate']);
        $this->assertNull($flightPlan['alternate_airport']);
        $this->assertSame('SCEL', $flightPlan['destination']);
    }

    public function test_extract_flight_plan_data_from_text_returns_null_airport_dtos_when_lookup_finds_no_match(): void
    {
        $extractor = $this->makeExtractor();

        $text = <<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-N0487F360 OSUDO4A ASETA
-SCEL0322 SAME
-PBN/A1L1B1C1D1O1S2 NAV/Z1)
TEXT;

        $flightPlan = $extractor->extractFlightPlanDataFromText($text);

        $this->assertNull($flightPlan['departure_airport']);
        $this->assertNull($flightPlan['destination_airport']);
        $this->assertNull($flightPlan['alternate_airport']);
    }

    public function test_extract_route_from_text_throws_when_no_route_block_is_found(): void
    {
        $extractor = $this->makeExtractor();

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage('No ICAO flight plan block was found in the uploaded PDF.');

        $extractor->extractRouteFromText('No flight plan route block is present.');
    }

    public function test_extract_route_from_text_throws_detailed_error_when_route_segment_is_missing(): void
    {
        $extractor = $this->makeExtractor();

        $text = <<<'TEXT'
(FPL-CKS272-IS
-B77L/H-SDE2E3FGHIJ1J4J5M1P2RWXYZ/LB1D1G1
-SBKP1000
-SCEL0322 SAME)
TEXT;

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage(
            'A flight plan block was found, but the route segment could not be identified between the speed/level and destination lines.'
        );

        $extractor->extractRouteFromText($text);
    }

    public function test_extract_route_wraps_pdf_parser_failures_with_a_private_safe_message(): void
    {
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())
            ->method('parseFile')
            ->willThrowException(new \RuntimeException('Object list not found. Possible secured file.'));

        $extractor = $this->makeExtractor($parser);

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage(
            'The uploaded PDF could not be read. It may be malformed, secured, or image-only.'
        );

        $extractor->extractRoute('/tmp/flight-release.pdf');
    }

    public function test_it_extracts_total_route_distance_from_every_repeated_page(): void
    {
        $extractor = $this->makeExtractor();
        $text = 'TOTAL DIST/DEST 5549 copied page TOTAL DIST/DEST 5549';

        $this->assertSame(5549, $extractor->extractDistanceNauticalMiles($text));
        $this->assertSame(3597, $extractor->extractDistanceNauticalMiles('TOTAL DIST/DEST 3597'));
        $this->assertNull($extractor->extractDistanceNauticalMiles('No distance listed'));
        $this->assertNull($extractor->extractDistanceNauticalMiles(
            'DEST RKSI 033.4 01.48 290 0896 P078',
        ));
    }

    public function test_it_extracts_distance_when_pdf_columns_are_joined_after_stripped_line_breaks(): void
    {
        $extractor = $this->makeExtractor();
        $text = 'T/O ALT NILTOTAL DIST/DEST 0896 copied page '
            .'T/O ALT DIFFERENTTOTAL DIST/DEST 0896';

        $this->assertSame(896, $extractor->extractDistanceNauticalMiles($text));
    }

    public function test_it_rejects_conflicting_distances_when_pdf_columns_are_joined(): void
    {
        $extractor = $this->makeExtractor();

        $this->expectException(FlightPlanDataConflictException::class);
        $this->expectExceptionMessage('Conflicting flight release values were found for route distance.');

        $extractor->extractDistanceNauticalMiles(
            'NILTOTAL DIST/DEST 0896 DIFFERENTTOTAL DIST/DEST 0897',
        );
    }

    public function test_it_rejects_conflicting_total_route_distances(): void
    {
        $extractor = $this->makeExtractor();

        $this->expectException(FlightPlanDataConflictException::class);
        $this->expectExceptionMessage('Conflicting flight release values were found for route distance.');

        $extractor->extractDistanceNauticalMiles(
            'TOTAL DIST/DEST 5549 copied page TOTAL DIST/DEST 5550',
        );
    }

    private function makeExtractor(
        ?Parser $parser = null,
        ?AirportLookupClient $airportLookupClient = null,
        ?Repository $cache = null,
    ): FlightRouteExtractor {
        $cache ??= new CacheRepository(new ArrayStore);

        return new FlightRouteExtractor(
            new FlightPlanTextExtractor(
                $parser ?? new Parser,
                $cache,
                new PdfImagePageTextExtractor($cache),
            ),
            $airportLookupClient ?? $this->fakeAirportLookupClient(),
            app(AirportCodeCache::class),
        );
    }

    /**
     * @param  array<string, AirportData>  $airports
     */
    private function fakeAirportLookupClient(array $airports = []): AirportLookupClient
    {
        $client = $this->createMock(AirportLookupClient::class);
        $client->method('resolveByIcaos')
            ->willReturnCallback(static function (array $icaos) use ($airports): array {
                $resolutions = [];

                foreach ($icaos as $icao) {
                    $resolutions[$icao] = isset($airports[$icao])
                        ? AirportResolution::found($icao, $airports[$icao])
                        : AirportResolution::missing($icao);
                }

                return $resolutions;
            });

        return $client;
    }
}
