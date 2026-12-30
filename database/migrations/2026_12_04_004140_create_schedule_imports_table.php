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
        Schema::create('schedule_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('source_kind', 20);
            $table->string('source_key', 64);
            $table->foreignId('bid_package_id')->nullable()->constrained('bid_packages')->nullOnDelete();
            $table->foreignId('bid_award_report_id')->nullable()->constrained('bid_award_reports')->nullOnDelete();
            $table->string('source_revision', 120)->nullable();
            $table->string('label', 160);
            $table->string('parser_version', 40);
            $table->string('completeness', 10);
            $table->date('coverage_starts_on')->nullable();
            $table->date('coverage_ends_on')->nullable();
            $table->unsignedSmallInteger('failed_source_count')->default(0);
            $table->json('summary');
            $table->dateTime('received_at');
            $table->timestamps();
            $table->unique(['user_id', 'source_kind', 'source_key']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedule_imports');
    }
};
