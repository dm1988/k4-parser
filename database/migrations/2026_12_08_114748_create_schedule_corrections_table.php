<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only history of a pilot's corrections, removals, and restorations of saved
     * assignments, and of imports the pilot accepted over a correction.
     */
    public function up(): void
    {
        Schema::create('schedule_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pilot_flight_leg_id')->nullable()->constrained('pilot_flight_legs')->cascadeOnDelete();
            $table->foreignId('schedule_activity_id')->nullable()->constrained('schedule_activities')->cascadeOnDelete();
            $table->foreignId('schedule_import_id')->nullable()->constrained('schedule_imports')->nullOnDelete();
            $table->string('action', 20);
            $table->json('changes');
            $table->text('reason')->nullable();
            $table->unsignedInteger('record_revision');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedule_corrections');
    }
};
