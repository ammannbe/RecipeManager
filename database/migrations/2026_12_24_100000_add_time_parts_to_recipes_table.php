<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Active preparation, active cooking and waiting time in minutes (App\Services\RecipeTimes).
 * Schema only: `preparation_time` stays the total and keeps its values; existing recipes get their
 * total as cooking time in the next migration (2026_12_24_100100_copy_total_time_to_cook_minutes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->unsignedInteger('prep_minutes')->nullable()->after('preparation_time');
            $table->unsignedInteger('cook_minutes')->nullable()->after('prep_minutes');
            $table->unsignedInteger('wait_minutes')->nullable()->after('cook_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['prep_minutes', 'cook_minutes', 'wait_minutes']);
        });
    }
};
