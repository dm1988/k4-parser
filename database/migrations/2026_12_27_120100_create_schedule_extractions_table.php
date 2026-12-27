<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Schedule extractions submitted by the iPhone app. Rows and their files are deleted once
     * `expires_at` passes; the longer-lived request metrics stay in `extract_requests`.
     */
    public function up(): void
    {
        Schema::create('schedule_extractions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            $table->char('payload_fingerprint', 64);
            $table->string('status', 20);
            $table->json('event_types');
            $table->json('input_paths')->nullable();
            $table->string('events_path')->nullable();
            $table->unsignedInteger('event_count')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->unsignedTinyInteger('error_file_position')->nullable();
            $table->uuid('attempt_token')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_extractions');
    }
};
