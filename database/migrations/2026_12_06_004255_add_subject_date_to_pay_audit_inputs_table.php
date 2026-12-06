<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An assertion can now be about one UTC Day instead of a logbook entry or a leg, such as
     * whether the Day was a Scheduled Duty Free Day Off or a company-assigned one-in-seven.
     */
    public function up(): void
    {
        Schema::table('pay_audit_inputs', function (Blueprint $table) {
            $table->date('subject_date')->nullable()->after('pilot_flight_leg_revision');
        });
    }

    /**
     * Day assertions cannot exist without their date, so they are removed with the column.
     */
    public function down(): void
    {
        DB::table('pay_audit_inputs')->whereNotNull('subject_date')->delete();

        Schema::table('pay_audit_inputs', function (Blueprint $table) {
            $table->dropColumn('subject_date');
        });
    }
};
