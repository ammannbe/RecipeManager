<?php

namespace App\Console\Commands;

use App\Enums\ServingsKind;
use App\Models\Recipe;
use App\Services\Servings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Marks recipes whose serving type is a fixed batch unit (Servings::BATCH_PATTERN) as batch.
 * Idempotent: only portions recipes are looked at; updated_at is not touched.
 */
class FlagBatchServings extends Command
{
    protected $signature = 'recipes:flag-batch-servings
        {--dry-run : List the recipes without saving}';

    protected $description = 'Mark recipes with a batch serving type (Blech, Springform, Laib …) as batch';

    public function handle(): int
    {
        $recipes = Recipe::withTrashed()
            ->where('servings_kind', ServingsKind::Portions->value)
            ->whereNotNull('serving_type')
            ->orderBy('id')
            ->get(['id', 'name', 'servings', 'serving_type'])
            ->filter(fn (Recipe $recipe): bool => Servings::isBatchType($recipe->serving_type));

        if ($recipes->isNotEmpty()) {
            $this->table(
                ['ID', 'Name', 'Servings', 'Type'],
                $recipes->map(fn (Recipe $recipe): array => [$recipe->id, $recipe->name, $recipe->servings, $recipe->serving_type])->all(),
            );
        }

        if (! $this->option('dry-run') && $recipes->isNotEmpty()) {
            // Query builder on purpose: no updated_at, no model events.
            DB::table('recipes')
                ->whereIn('id', $recipes->modelKeys())
                ->update(['servings_kind' => ServingsKind::Batch->value]);
        }

        $this->info(($this->option('dry-run') ? 'Would mark' : 'Marked').' '.$recipes->count().' recipe(s) as batch.');

        return self::SUCCESS;
    }
}
