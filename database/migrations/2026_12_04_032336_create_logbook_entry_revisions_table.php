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
        Schema::create('logbook_entry_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->foreignId('previous_revision_id')->nullable()->constrained('logbook_entry_revisions')->nullOnDelete();
            $table->string('source', 16);
            $table->dateTime('confirmed_at');
            $table->text('amendment_reason')->nullable();
            $table->string('kind', 16);
            $table->date('flight_date');
            $table->string('carrier', 3)->nullable();
            $table->string('flight_number', 5)->nullable();
            $table->string('flight_suffix', 3)->nullable();
            $table->string('flight_designator', 16)->nullable();
            $table->string('origin', 4)->nullable();
            $table->string('destination', 4)->nullable();
            $table->string('tail_number', 10)->nullable();
            $table->foreignId('aircraft_id')->nullable()->constrained('aircraft')->nullOnDelete();
            $table->string('aircraft_type', 32)->nullable();
            $table->string('time_basis', 64);
            $table->dateTime('out_at')->nullable();
            $table->dateTime('off_at')->nullable();
            $table->dateTime('on_at')->nullable();
            $table->dateTime('in_at')->nullable();
            $table->unsignedInteger('total_seconds')->nullable();
            $table->unsignedInteger('air_seconds')->nullable();
            $table->unsignedInteger('pic_seconds')->nullable();
            $table->unsignedInteger('sic_seconds')->nullable();
            $table->unsignedInteger('night_seconds')->nullable();
            $table->unsignedInteger('cross_country_seconds')->nullable();
            $table->unsignedInteger('actual_instrument_seconds')->nullable();
            $table->unsignedInteger('simulated_instrument_seconds')->nullable();
            $table->unsignedInteger('dual_received_seconds')->nullable();
            $table->unsignedInteger('dual_given_seconds')->nullable();
            $table->boolean('pilot_flying')->nullable();
            $table->unsignedSmallInteger('day_takeoffs')->nullable();
            $table->unsignedSmallInteger('night_takeoffs')->nullable();
            $table->unsignedSmallInteger('day_landings')->nullable();
            $table->unsignedSmallInteger('night_landings')->nullable();
            $table->unsignedSmallInteger('holds')->nullable();
            $table->text('approaches')->nullable();
            $table->text('remarks')->nullable();
            $table->text('source_evidence')->nullable();
            $table->timestamps();
            $table->unique(['logbook_entry_id', 'number']);
            $table->index(['flight_number', 'flight_date']);
            $table->index(['flight_date']);
        });

        Schema::table('logbook_entries', function (Blueprint $table) {
            $table->foreignId('current_revision_id')->nullable()->constrained('logbook_entry_revisions')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('logbook_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_revision_id');
        });

        Schema::dropIfExists('logbook_entry_revisions');
    }
};
