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
        Schema::create('compensation_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_calendar_id')->constrained()->cascadeOnDelete();
            $table->char('label', 7);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('date_basis', 8)->default('UTC');
            $table->timestamps();
            $table->unique(['pay_calendar_id', 'label']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('compensation_periods');
    }
};
