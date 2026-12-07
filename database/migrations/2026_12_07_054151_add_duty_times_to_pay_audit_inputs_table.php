<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A day-off duty statement records when the pilot reported and was released (UTC), so the
     * actual hours of Duty on a Scheduled Duty Free Day Off can be measured (CBA §5.L.2).
     */
    public function up(): void
    {
        Schema::table('pay_audit_inputs', function (Blueprint $table) {
            $table->timestamp('duty_started_at')->nullable()->after('subject_date');
            $table->timestamp('duty_ended_at')->nullable()->after('duty_started_at');
        });
    }

    /**
     * Day-off duty statements cannot exist without their times, so they are removed with the columns.
     */
    public function down(): void
    {
        DB::table('pay_audit_inputs')->where('type', 'day_off_duty')->delete();

        Schema::table('pay_audit_inputs', function (Blueprint $table) {
            $table->dropColumn(['duty_started_at', 'duty_ended_at']);
        });
    }
};
