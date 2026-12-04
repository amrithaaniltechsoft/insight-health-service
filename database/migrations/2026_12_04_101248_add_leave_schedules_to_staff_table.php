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
        Schema::table('staff', function (Blueprint $table) {
            if (!Schema::hasColumn('staff', 'unavailable_dates')) {
                $table->json('unavailable_dates')->nullable()->after('working_days');
            }
            if (!Schema::hasColumn('staff', 'partial_leaves')) {
                $table->json('partial_leaves')->nullable()->after('unavailable_dates');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            if (Schema::hasColumn('staff', 'partial_leaves')) {
                $table->dropColumn('partial_leaves');
            }
            if (Schema::hasColumn('staff', 'unavailable_dates')) {
                $table->dropColumn('unavailable_dates');
            }
        });
    }
};
