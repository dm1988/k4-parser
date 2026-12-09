<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only history of a pilot's decisions about possible duplicate logbook entries:
     * separate flights, a duplicate of a kept entry, or a restored duplicate. Each row keeps
     * the revisions the pilot reviewed and any schedule link that moved with the decision.
     */
    public function up(): void
    {
        Schema::create('logbook_duplicate_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
            $table->foreignId('other_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
            $table->string('decision', 16);
            $table->foreignId('logbook_entry_revision_id')->nullable()->constrained('logbook_entry_revisions')->nullOnDelete();
            $table->foreignId('other_revision_id')->nullable()->constrained('logbook_entry_revisions')->nullOnDelete();
            $table->foreignId('moved_leg_id')->nullable()->constrained('pilot_flight_legs')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'decision']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logbook_duplicate_reviews');
    }
};
