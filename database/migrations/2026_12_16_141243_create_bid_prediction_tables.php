<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_bid_lists', function (Blueprint $table): void {
            $table->string('period', 7);
            $table->string('fleet', 3);
            $table->primary(['period', 'fleet']);
            $table->longText('roster');
        });

        Schema::create('crew_bid_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('snapshot_id')->constrained('crew_bid_snapshots')->cascadeOnDelete();
            $table->timestamp('retrieved_at')->index();
            $table->longText('payload');
        });

        Schema::create('bid_projection_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bid_package_id')->constrained()->cascadeOnDelete();
            $table->string('seat', 2);
            $table->timestamp('created_at')->index();
            $table->longText('payload');
            $table->index(['user_id', 'bid_package_id', 'seat', 'id'], 'projection_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bid_projection_history');
        Schema::dropIfExists('crew_bid_history');
        Schema::dropIfExists('monthly_bid_lists');
    }
};
