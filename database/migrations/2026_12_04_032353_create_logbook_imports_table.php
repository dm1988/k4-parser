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
        Schema::create('logbook_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('source_format', 16);
            $table->string('source_logbook', 64);
            $table->char('file_digest', 64);
            $table->string('time_basis', 64);
            $table->unsignedSmallInteger('parser_version');
            $table->string('status', 16);
            $table->unsignedInteger('record_count');
            $table->text('file_notes')->nullable();
            $table->json('summary')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'source_format', 'source_logbook', 'file_digest', 'time_basis'], 'logbook_imports_source_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logbook_imports');
    }
};
