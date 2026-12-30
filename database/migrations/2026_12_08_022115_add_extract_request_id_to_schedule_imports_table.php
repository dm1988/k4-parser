<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A roster import can name the extraction run that read its documents. The run is
     * telemetry, so deleting it only clears the reference and keeps the import.
     */
    public function up(): void
    {
        Schema::table('schedule_imports', function (Blueprint $table) {
            $table->foreignId('extract_request_id')->nullable()->after('bid_award_report_id')->constrained('extract_requests')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schedule_imports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('extract_request_id');
        });
    }
};
