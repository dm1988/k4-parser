<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The fields a pilot corrected on an assignment, each keyed to the value the import had
     * saved before the correction, so the schedule shows what was imported and what was
     * corrected.
     */
    public function up(): void
    {
        Schema::table('pilot_flight_legs', function (Blueprint $table) {
            $table->json('corrected_fields')->nullable()->after('revision');
        });

        Schema::table('schedule_activities', function (Blueprint $table) {
            $table->json('corrected_fields')->nullable()->after('revision');
        });
    }

    /**
     * Reverse the migrations. Correction history stays in `schedule_corrections`.
     */
    public function down(): void
    {
        Schema::table('pilot_flight_legs', function (Blueprint $table) {
            $table->dropColumn('corrected_fields');
        });

        Schema::table('schedule_activities', function (Blueprint $table) {
            $table->dropColumn('corrected_fields');
        });
    }
};
