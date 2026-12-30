<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What an import changed, encrypted, so its receipt can list each change. Imports saved
     * before this column keep only their outcome counts.
     */
    public function up(): void
    {
        Schema::table('schedule_imports', function (Blueprint $table) {
            $table->longText('changes')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('schedule_imports', function (Blueprint $table) {
            $table->dropColumn('changes');
        });
    }
};
