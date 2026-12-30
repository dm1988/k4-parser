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
        Schema::create('schedule_company_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('airline', 2);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->json('settings');
            $table->timestamps();
            $table->unique(['airline', 'effective_from']);
        });

        foreach (['pilot_flight_legs', 'schedule_activities'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->text('compliance_overrides')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['pilot_flight_legs', 'schedule_activities'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('compliance_overrides');
            });
        }
        Schema::dropIfExists('schedule_company_policies');
    }
};
