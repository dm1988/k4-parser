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
        Schema::create('compensation_period_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compensation_period_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('context', 32);
            $table->char('label', 7);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('date_basis', 8);
            $table->text('reason')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->timestamps();
            $table->unique(['compensation_period_id', 'revision']);
            $table->index(['context', 'starts_on', 'ends_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('compensation_period_revisions');
    }
};
