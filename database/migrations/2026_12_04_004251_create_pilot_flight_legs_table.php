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
        Schema::create('pilot_flight_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->foreignId('schedule_trip_id')->nullable()->constrained('schedule_trips')->nullOnDelete();
            $table->unsignedSmallInteger('leg_sequence')->nullable();
            $table->string('carrier', 3)->nullable();
            $table->string('flight_number', 5)->nullable();
            $table->string('flight_suffix', 3)->nullable();
            $table->string('flight_designator', 16)->nullable();
            $table->string('origin', 4);
            $table->string('destination', 4);
            $table->date('service_date');
            $table->dateTime('scheduled_departure_at');
            $table->dateTime('scheduled_arrival_at')->nullable();
            $table->unsignedSmallInteger('block_minutes')->nullable();
            $table->string('tail_number', 10)->nullable();
            $table->foreignId('aircraft_id')->nullable()->constrained('aircraft')->nullOnDelete();
            $table->string('participation', 16);
            $table->string('disposition', 12);
            $table->string('authority', 20);
            $table->string('calendar_uid', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'calendar_uid']);
            $table->index(['user_id', 'scheduled_departure_at', 'id']);
            $table->index(['user_id', 'flight_number', 'service_date']);
            $table->index(['user_id', 'service_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pilot_flight_legs');
    }
};
