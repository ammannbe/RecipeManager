<?php

use App\Enums\ServingUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The serving unit from the fixed list (App\Enums\ServingUnit).
 *
 * Data step (owner decision 2026-12-24): a recipe whose legacy text in `serving_type` is a unit of
 * the list 1:1 (ServingUnit::fromText(): the key or an exact synonym, case-insensitive and trimmed,
 * «Kuchen», «Blech», «Personen»; no partial or fuzzy match) gets that unit, but only when the unit's
 * kind is the recipe's current kind. Recipes whose kind would change («Stück» on a portions recipe
 * → yield) are left for the reviewed backfill (recipes:audit-servings --unit-proposals →
 * recipes:apply-servings), like every other text. `serving_type`, the kind, `updated_at` and
 * `servings_checked_at` stay as they are, so down() (dropping the column) restores the old state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('serving_unit', 20)->nullable()->after('serving_type');
        });

        DB::table('recipes')
            ->whereNull('serving_unit')
            ->whereNotNull('serving_type')
            ->where('serving_type', '!=', '')
            ->select(['id', 'serving_type', 'servings_kind'])
            ->chunkById(500, function (Collection $recipes): void {
                $ids = [];

                foreach ($recipes as $recipe) {
                    $unit = ServingUnit::fromText($recipe->serving_type);

                    if ($unit !== null && $unit->kind()->value === ($recipe->servings_kind ?? 'portions')) {
                        $ids[$unit->value][] = $recipe->id;
                    }
                }

                foreach ($ids as $unit => $recipeIds) {
                    DB::table('recipes')->whereIn('id', $recipeIds)->update(['serving_unit' => $unit]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn('serving_unit');
        });
    }
};
