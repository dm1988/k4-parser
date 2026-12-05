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
        Schema::create('pay_calendars', function (Blueprint $table) {
            $table->id();
            $table->string('context', 32);
            $table->unsignedSmallInteger('year');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['context', 'year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pay_calendars');
    }
};
