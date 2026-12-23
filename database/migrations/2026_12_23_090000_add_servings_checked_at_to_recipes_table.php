<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Check servings» confirmations: set by "Confirm servings" in the recipe list, cleared when the
 * servings change. Schema only: the new servings kind `yield` fits the existing string column,
 * existing recipes are reclassified by the reviewed recipes:audit-servings --proposals /
 * recipes:apply-servings run, never by a migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->timestamp('servings_checked_at')->nullable()->after('portions_per_batch');
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn('servings_checked_at');
        });
    }
};
