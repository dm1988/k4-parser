<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CrewBidFleetPreferenceMigrationTest extends TestCase
{
    public function test_migration_uses_each_users_latest_bid_fleet_and_defaults_others_to_777(): void
    {
        $originalConnection = config('database.default');
        Config::set('database.connections.bid_fleet_migration', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
        Config::set('database.default', 'bid_fleet_migration');

        try {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
            });
            Schema::create('bid_packages', function (Blueprint $table): void {
                $table->id();
                $table->string('fleet', 3);
            });
            Schema::create('bid_workspaces', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('bid_package_id');
                $table->timestamps();
            });
            DB::table('users')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
            DB::table('bid_packages')->insert([['id' => 1, 'fleet' => '777'], ['id' => 2, 'fleet' => '747']]);
            DB::table('bid_workspaces')->insert([
                ['user_id' => 1, 'bid_package_id' => 2, 'updated_at' => '2026-12-02 00:00:00'],
                ['user_id' => 1, 'bid_package_id' => 1, 'updated_at' => '2026-12-01 00:00:00'],
                ['user_id' => 2, 'bid_package_id' => 2, 'updated_at' => '2026-12-01 00:00:00'],
                ['user_id' => 2, 'bid_package_id' => 1, 'updated_at' => '2026-12-02 00:00:00'],
            ]);
            $migration = require database_path('migrations/2026_12_16_224803_add_crew_bid_fleet_preference_to_users_table.php');

            $migration->up();

            $this->assertSame(['747', '777', '777'], DB::table('users')->orderBy('id')->pluck('crew_bid_fleet_preference')->all());

            $migration->down();

            $this->assertFalse(Schema::hasColumn('users', 'crew_bid_fleet_preference'));
        } finally {
            DB::purge('bid_fleet_migration');
            Config::set('database.default', $originalConnection);
        }
    }
}
