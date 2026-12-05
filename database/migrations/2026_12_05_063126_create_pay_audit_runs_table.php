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
        Schema::create('pay_audit_runs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('context', 32);
            $table->string('selection_mode', 16);
            $table->char('period_label', 7)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('actuals_cutoff');
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('schema_version');
            $table->longText('payload');
            $table->timestamp('generated_at');
            $table->timestamps();
            $table->unique(['user_id', 'fingerprint']);
            $table->index(['user_id', 'context', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pay_audit_runs');
    }
};
