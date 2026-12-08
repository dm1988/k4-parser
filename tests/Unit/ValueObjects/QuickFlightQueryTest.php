<?php

namespace Tests\Unit\ValueObjects;

use App\ValueObjects\QuickFlightQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class QuickFlightQueryTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string, ?string, ?string}>
     */
    public static function identifiers(): array
    {
        return [
            'iata airport' => ['anc', null, 'ANC', null],
            'icao airport' => ['PANC', null, 'PANC', null],
            'bare flight number is not a tail' => ['255', '255', null, null],
            'flight with carrier and suffix' => ['k4 255-2', 'K4 255-2', null, 'K42552'],
            'registration with punctuation' => ['c-gxyz', null, null, 'CGXYZ'],
            'us registration that also reads as a flight' => ['N774A', 'N7 74-A', null, 'N774A'],
        ];
    }

    #[DataProvider('identifiers')]
    public function test_reads_every_identifier_the_term_could_be(string $term, ?string $flight, ?string $airport, ?string $tail): void
    {
        $query = QuickFlightQuery::parse($term);

        $this->assertNotNull($query);
        $this->assertFalse($query->isDate());
        $this->assertSame($flight, $query->flight?->display());
        $this->assertSame($airport, $query->airport);
        $this->assertSame($tail, $query->tail);
    }

    #[TestWith(['2026-12-03', '2026-12-03', '2026-12-03'])]
    #[TestWith(['2026-12-01 to 2026-12-07', '2026-12-01', '2026-12-07'])]
    #[TestWith(['2026-12-01..2026-12-07', '2026-12-01', '2026-12-07'])]
    #[TestWith(['2026-12-07 – 2026-12-01', '2026-12-01', '2026-12-07'])]
    public function test_reads_a_date_or_an_inclusive_range_in_either_order(string $term, string $from, string $to): void
    {
        $query = QuickFlightQuery::parse($term);

        $this->assertNotNull($query);
        $this->assertTrue($query->isDate());
        $this->assertSame([$from, $to], [$query->dateFrom, $query->dateTo]);
        $this->assertNull($query->flight);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    #[TestWith(['hello world'])]
    #[TestWith(['2026-02-30'])]
    #[TestWith(['AN'])]
    public function test_rejects_terms_that_are_no_flight_identifier(string $term): void
    {
        $this->assertNull(QuickFlightQuery::parse($term));
    }
}
