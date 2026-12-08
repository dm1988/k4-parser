<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A flight leg can belong to the duty period that contains it. The link is derived from
     * the schedule and recomputed after each import, so removing a duty only clears it.
     */
    public function up(): void
    {
        Schema::table('pilot_flight_legs', function (Blueprint $table) {
            $table->foreignId('schedule_activity_id')->nullable()->after('schedule_trip_id')->constrained('schedule_activities')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pilot_flight_legs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('schedule_activity_id');
        });
    }
};
