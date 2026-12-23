<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The serving unit from the fixed list (App\Enums\ServingUnit). Schema only: existing recipes keep
 * their free text in `serving_type` (legacy, read-only) and get no unit here; the unit is filled
 * by the reviewed backfill (recipes:audit-servings --unit-proposals → recipes:apply-servings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('serving_unit', 20)->nullable()->after('serving_type');
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn('serving_unit');
        });
    }
};
