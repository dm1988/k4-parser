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
        Schema::create('logbook_source_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source_format', 16);
            $table->string('source_logbook', 64);
            $table->string('external_key', 191);
            $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->foreignId('logbook_entry_revision_id')->nullable()->constrained('logbook_entry_revisions')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'source_format', 'source_logbook', 'external_key'], 'logbook_source_records_key_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logbook_source_records');
    }
};
