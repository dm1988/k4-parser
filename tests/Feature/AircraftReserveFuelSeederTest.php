<?php

namespace Tests\Feature;

use App\Models\Aircraft;
use Database\Seeders\AircraftReserveFuelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AircraftReserveFuelSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_only_unconfigured_777_aircraft_and_preserves_overrides(): void
    {
        $freighter = Aircraft::factory()->freighter777()->create(['tail_number' => 'N774CK']);
        $ersf = Aircraft::factory()->ersf777()->create(['tail_number' => 'N770CK']);
        $override = Aircraft::factory()->freighter777()->create([
            'tail_number' => 'N775CK',
            'reserve_fuel_additive_lb' => 9000,
        ]);
        $freighter747 = Aircraft::factory()->freighter747()->create(['tail_number' => 'N701CK']);
        $unsupported = Aircraft::factory()->create([
            'tail_number' => 'N999CK',
            'type' => 'Boeing 767-300F',
            'model' => '767-300F',
        ]);

        $this->seed(AircraftReserveFuelSeeder::class);
        $this->seed(AircraftReserveFuelSeeder::class);

        $this->assertSame(8000, $freighter->refresh()->reserve_fuel_additive_lb);
        $this->assertSame(8000, $ersf->refresh()->reserve_fuel_additive_lb);
        $this->assertSame(9000, $override->refresh()->reserve_fuel_additive_lb);
        $this->assertNull($freighter747->refresh()->reserve_fuel_additive_lb);
        $this->assertNull($unsupported->refresh()->reserve_fuel_additive_lb);
    }
}
