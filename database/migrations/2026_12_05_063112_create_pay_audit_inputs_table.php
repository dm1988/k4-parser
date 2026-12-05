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
        Schema::create('pay_audit_inputs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('context', 32);
            $table->foreignId('logbook_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('logbook_entry_revision_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('value', 32);
            $table->text('source');
            $table->text('reason');
            $table->string('active_key')->nullable()->unique();
            $table->foreignId('supersedes_id')->nullable()->constrained('pay_audit_inputs')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'context', 'superseded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pay_audit_inputs');
    }
};
