<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('flight_plan_results', function (Blueprint $table) {
            $table->unsignedInteger('user_ramp_fuel')->nullable()->after('payload');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('flight_plan_results', function (Blueprint $table) {
            $table->dropColumn('user_ramp_fuel');
        });
    }
};
