<?php

namespace Tests\Unit\ValueObjects;

use App\ValueObjects\FlightDesignator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlightDesignatorTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string, string, ?string, string}>
     */
    public static function designators(): array
    {
        return [
            'spaced with numeric suffix' => ['K4 255-2', 'K4', '255', '2', 'K4 255-2'],
            'compact with numeric suffix' => ['k4255-2', 'K4', '255', '2', 'K4 255-2'],
            'bare number' => ['255', null, '255', null, '255'],
            'icao carrier' => ['CKS101', 'CKS', '101', null, 'CKS 101'],
            'letter suffix' => ['CKS 101A', 'CKS', '101', 'A', 'CKS 101-A'],
            'leading zeros are preserved' => ['K4 0255', 'K4', '0255', null, 'K4 0255'],
        ];
    }

    #[DataProvider('designators')]
    public function test_parses_carrier_number_and_suffix(string $input, ?string $carrier, string $number, ?string $suffix, string $display): void
    {
        $designator = FlightDesignator::parse($input);

        $this->assertNotNull($designator);
        $this->assertSame($carrier, $designator->carrier);
        $this->assertSame($number, $designator->number);
        $this->assertSame($suffix, $designator->suffix);
        $this->assertSame($display, $designator->display());
        $this->assertSame(trim($input), $designator->original);
    }

    public function test_rejects_text_that_is_not_a_flight_designator(): void
    {
        $this->assertNull(FlightDesignator::parse('GT ANC'));
        $this->assertNull(FlightDesignator::parse(''));
        $this->assertNull(FlightDesignator::parse(null));
    }
}
