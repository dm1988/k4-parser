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
        Schema::create('schedule_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_import_id')->constrained('schedule_imports')->cascadeOnDelete();
            $table->string('occurrence_key', 160);
            $table->string('subject', 10);
            $table->longText('payload');
            $table->string('decision', 12);
            $table->foreignId('pilot_flight_leg_id')->nullable()->constrained('pilot_flight_legs')->nullOnDelete();
            $table->foreignId('schedule_activity_id')->nullable()->constrained('schedule_activities')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['schedule_import_id', 'occurrence_key']);
            $table->index(['decision', 'schedule_import_id']);
        });

        Schema::table('pilot_flight_legs', function (Blueprint $table) {
            $table->foreignId('baseline_observation_id')->nullable()->constrained('schedule_observations')->nullOnDelete();
            $table->foreignId('current_observation_id')->nullable()->constrained('schedule_observations')->nullOnDelete();
        });

        Schema::table('schedule_activities', function (Blueprint $table) {
            $table->foreignId('baseline_observation_id')->nullable()->constrained('schedule_observations')->nullOnDelete();
            $table->foreignId('current_observation_id')->nullable()->constrained('schedule_observations')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pilot_flight_legs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('baseline_observation_id');
            $table->dropConstrainedForeignId('current_observation_id');
        });

        Schema::table('schedule_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('baseline_observation_id');
            $table->dropConstrainedForeignId('current_observation_id');
        });

        Schema::dropIfExists('schedule_observations');
    }
};
