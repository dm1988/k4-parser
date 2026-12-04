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
        Schema::create('flight_release_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->foreignId('pilot_flight_leg_id')->nullable()->constrained('pilot_flight_legs')->nullOnDelete();
            $table->foreignId('selected_for_leg_id')->nullable()->unique()->constrained('pilot_flight_legs')->nullOnDelete();
            $table->ulid('source_flight_plan_key')->nullable();
            $table->char('fingerprint', 64);
            $table->string('carrier', 3)->nullable();
            $table->string('flight_number', 5)->nullable();
            $table->string('flight_suffix', 3)->nullable();
            $table->string('flight_designator', 16)->nullable();
            $table->string('origin', 4)->nullable();
            $table->string('destination', 4)->nullable();
            $table->date('flight_date')->nullable();
            $table->dateTime('estimated_departure_at')->nullable();
            $table->dateTime('estimated_arrival_at')->nullable();
            $table->string('tail_number', 10)->nullable();
            $table->foreignId('aircraft_id')->nullable()->constrained('aircraft')->nullOnDelete();
            $table->string('aircraft_type', 16)->nullable();
            $table->string('trip_number', 16)->nullable();
            $table->string('recall_number', 8)->nullable();
            $table->string('release_status', 24);
            $table->string('link_status', 16);
            $table->longText('payload');
            $table->timestamps();
            $table->unique(['user_id', 'fingerprint']);
            $table->index(['user_id', 'source_flight_plan_key']);
            $table->index(['user_id', 'flight_date', 'id']);
            $table->index(['user_id', 'flight_number', 'flight_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('flight_release_revisions');
    }
};
