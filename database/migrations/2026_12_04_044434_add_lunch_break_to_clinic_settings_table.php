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
        Schema::table('clinic_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('clinic_settings', 'lunch_start_time')) {
                $table->string('lunch_start_time')->nullable()->after('closing_time');
            }
            if (!Schema::hasColumn('clinic_settings', 'lunch_end_time')) {
                $table->string('lunch_end_time')->nullable()->after('lunch_start_time');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clinic_settings', function (Blueprint $table) {
            if (Schema::hasColumn('clinic_settings', 'lunch_end_time')) {
                $table->dropColumn('lunch_end_time');
            }
            if (Schema::hasColumn('clinic_settings', 'lunch_start_time')) {
                $table->dropColumn('lunch_start_time');
            }
        });
    }
};
