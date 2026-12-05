<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An assertion can now be about one of the pilot's schedule legs instead of a logbook entry,
     * such as the carrier category of a deadhead segment. Exactly one subject is set per row.
     */
    public function up(): void
    {
        Schema::table('pay_audit_inputs', function (Blueprint $table) {
            $table->foreignId('logbook_entry_id')->nullable()->change();
            $table->foreignId('logbook_entry_revision_id')->nullable()->change();
            $table->foreignId('pilot_flight_leg_id')->nullable()->after('logbook_entry_revision_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('pilot_flight_leg_revision')->nullable()->after('pilot_flight_leg_id');
        });
    }

    /**
     * Leg assertions cannot exist without the leg subject, so they are removed before the entry
     * columns become required again.
     */
    public function down(): void
    {
        DB::table('pay_audit_inputs')->whereNotNull('pilot_flight_leg_id')->delete();

        Schema::table('pay_audit_inputs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pilot_flight_leg_id');
            $table->dropColumn('pilot_flight_leg_revision');
            $table->foreignId('logbook_entry_id')->nullable(false)->change();
            $table->foreignId('logbook_entry_revision_id')->nullable(false)->change();
        });
    }
};
