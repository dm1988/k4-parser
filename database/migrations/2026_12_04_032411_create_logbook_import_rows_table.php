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
        Schema::create('logbook_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logbook_import_id')->constrained('logbook_imports')->cascadeOnDelete();
            $table->unsignedInteger('record_number');
            $table->string('external_key', 191)->nullable();
            $table->char('fingerprint', 64)->nullable();
            $table->string('outcome', 16);
            $table->json('reasons')->nullable();
            $table->longText('normalized')->nullable();
            $table->foreignId('logbook_entry_id')->nullable()->constrained('logbook_entries')->nullOnDelete();
            $table->foreignId('applied_revision_id')->nullable()->constrained('logbook_entry_revisions')->nullOnDelete();
            $table->string('applied_outcome', 16)->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
            $table->unique(['logbook_import_id', 'record_number']);
            $table->index(['logbook_import_id', 'outcome']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logbook_import_rows');
    }
};
