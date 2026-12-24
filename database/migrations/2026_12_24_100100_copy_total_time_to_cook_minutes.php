<?php

use App\Services\RecipeTimes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Existing recipes (owner decision 2026-12-24): the old total `preparation_time` («Zubereitungszeit»)
 * stays the total and is also taken as «Kochen» (`cook_minutes`) where no part is set yet and the
 * total is above 0 minutes. «Vorbereiten» and «Wartezeit» stay empty (no guessing). The total then
 * equals the sum of the parts, so it keeps following them when the parts are edited
 * (Recipe::booted()). Query builder only: `updated_at` and the total stay as they are.
 *
 * down() clears only what up() could have set: `cook_minutes` where it still equals the total and
 * `prep_minutes`/`wait_minutes` are still empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->recipes(function (stdClass $recipe, int $total): void {
            if ($recipe->cook_minutes === null && $total > 0) {
                DB::table('recipes')->where('id', $recipe->id)->update(['cook_minutes' => $total]);
            }
        });
    }

    public function down(): void
    {
        $this->recipes(function (stdClass $recipe, int $total): void {
            if ($recipe->cook_minutes !== null && (int) $recipe->cook_minutes === $total) {
                DB::table('recipes')->where('id', $recipe->id)->update(['cook_minutes' => null]);
            }
        });
    }

    /**
     * Every recipe with a total and neither preparation nor waiting time, with its total in minutes.
     *
     * @param  callable(stdClass, int): void  $callback
     */
    private function recipes(callable $callback): void
    {
        DB::table('recipes')
            ->whereNotNull('preparation_time')
            ->whereNull('prep_minutes')
            ->whereNull('wait_minutes')
            ->select(['id', 'preparation_time', 'cook_minutes'])
            ->chunkById(500, function (Collection $recipes) use ($callback): void {
                foreach ($recipes as $recipe) {
                    $total = RecipeTimes::minutesFromTime($recipe->preparation_time);

                    if ($total !== null) {
                        $callback($recipe, $total);
                    }
                }
            });
    }
};
