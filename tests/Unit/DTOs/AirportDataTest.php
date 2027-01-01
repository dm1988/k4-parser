<?php

namespace Tests\Unit\DTOs;

use App\DTOs\AirportData;
use Tests\TestCase;

class AirportDataTest extends TestCase
{
    public function test_it_creates_an_airport_dto_from_a_partial_payload(): void
    {
        $airport = AirportData::fromArray([
            'icao' => 'EGLL',
            'iata' => 'LHR',
            'name' => 'Heathrow Airport',
            'city' => 'London',
        ]);

        $this->assertSame('EGLL', $airport->icao);
        $this->assertSame('LHR', $airport->iata);
        $this->assertSame('Heathrow Airport', $airport->name);
        $this->assertSame('London', $airport->city);
        $this->assertNull($airport->state);
        $this->assertSame('', $airport->country);
    }
}
