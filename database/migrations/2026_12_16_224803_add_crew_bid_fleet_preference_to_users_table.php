<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('crew_bid_fleet_preference', 3)->default('777');
        });

        DB::table('users')->select('id')->addSelect([
            'last_bid_fleet' => DB::table('bid_workspaces')->select('bid_packages.fleet')
                ->join('bid_packages', 'bid_packages.id', '=', 'bid_workspaces.bid_package_id')
                ->whereColumn('bid_workspaces.user_id', 'users.id')
                ->orderByDesc('bid_workspaces.updated_at')->orderByDesc('bid_workspaces.id')->limit(1),
        ])->chunkById(200, function (Collection $users): void {
            foreach ($users as $user) {
                if (in_array($user->last_bid_fleet, ['747', '777'], true)) {
                    DB::table('users')->where('id', $user->id)->update(['crew_bid_fleet_preference' => $user->last_bid_fleet]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('crew_bid_fleet_preference');
        });
    }
};
