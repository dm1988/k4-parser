<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An entry the pilot marked as a duplicate of another keeps its revisions but stops
     * counting toward totals, reports, exports, and the pay audit until it is restored.
     */
    public function up(): void
    {
        Schema::table('logbook_entries', function (Blueprint $table) {
            $table->foreignId('duplicate_of_entry_id')->nullable()->after('current_revision_id')->constrained('logbook_entries')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('logbook_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_entry_id');
        });
    }
};
