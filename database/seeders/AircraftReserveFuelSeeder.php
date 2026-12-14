<?php

namespace Database\Seeders;

use App\Models\Aircraft;
use Illuminate\Database\Seeder;

class AircraftReserveFuelSeeder extends Seeder
{
    public function run(): void
    {
        Aircraft::query()
            ->whereIn('model', ['777-F', '777-300ERSF'])
            ->whereNull('reserve_fuel_additive_lb')
            ->update(['reserve_fuel_additive_lb' => 8000]);
    }
}
