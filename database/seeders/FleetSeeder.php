<?php

namespace Database\Seeders;

use App\Models\Aircraft;
use App\Models\Fleet;
use Illuminate\Database\Seeder;

/**
 * Creates the Kalitta 747 and 777 fleets, using the codes bid packages already carry, and adds
 * each aircraft without a fleet to the fleet its model names. Running it again changes nothing.
 */
class FleetSeeder extends Seeder
{
    /** @var list<array{code: string, name: string}> */
    private const FLEETS = [
        ['code' => '747', 'name' => 'Boeing 747'],
        ['code' => '777', 'name' => 'Boeing 777'],
    ];

    public function run(): void
    {
        foreach (self::FLEETS as $definition) {
            $fleet = Fleet::query()->firstOrCreate(['code' => $definition['code']], ['name' => $definition['name'], 'is_active' => true]);

            Aircraft::query()->whereNull('fleet_id')->where('model', 'like', $definition['code'].'%')->update(['fleet_id' => $fleet->id]);
        }
    }
}
