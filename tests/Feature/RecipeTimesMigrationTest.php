<?php

namespace Tests\Feature;

use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Models\Recipe;
use App\Models\User;
use App\Services\RecipeTimes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Existing recipes take their old total also as «Kochen»; down() clears only those values.
 */
class RecipeTimesMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_24_100100_copy_total_time_to_cook_minutes.php';

    /**
     * A recipe as it was before the parts existed (written past the saving hook).
     *
     * @param  array<string, mixed>  $columns
     */
    private function recipe(array $columns): Recipe
    {
        $recipe = Recipe::factory()->create(['is_public' => true, 'cookbook_id' => null, 'preparation_time' => null]);
        DB::table('recipes')->where('id', $recipe->id)->update([
            'preparation_time' => null, 'prep_minutes' => null, 'cook_minutes' => null, 'wait_minutes' => null, ...$columns,
        ]);

        return $recipe;
    }

    /**
     * @return list<int|null>
     */
    private function parts(Recipe $recipe): array
    {
        $row = DB::table('recipes')->where('id', $recipe->id)->first(RecipeTimes::FIELDS);

        return [$row->prep_minutes, $row->cook_minutes, $row->wait_minutes];
    }

    private function migration(string $direction): void
    {
        $migration = include database_path('migrations/'.self::MIGRATION);
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->{$direction}();
    }

    public function test_the_old_total_becomes_the_cooking_time_and_down_clears_only_those(): void
    {
        $legacy = $this->recipe(['preparation_time' => '01:30:00']);
        $short = $this->recipe(['preparation_time' => '00:20:00']);
        $zero = $this->recipe(['preparation_time' => '00:00:00']);
        $none = $this->recipe([]);
        $withPrep = $this->recipe(['preparation_time' => '00:45:00', 'prep_minutes' => 15]);
        $withCook = $this->recipe(['preparation_time' => '00:50:00', 'cook_minutes' => 20]);
        $withWait = $this->recipe(['preparation_time' => '02:00:00', 'wait_minutes' => 60]);
        $updatedAt = DB::table('recipes')->where('id', $legacy->id)->value('updated_at');

        $this->migration('up');

        $this->assertSame([null, 90, null], $this->parts($legacy));
        $this->assertSame([null, 20, null], $this->parts($short));
        $this->assertSame([null, null, null], $this->parts($zero), 'no time to copy');
        $this->assertSame([null, null, null], $this->parts($none));
        $this->assertSame([15, null, null], $this->parts($withPrep), 'parts already set: untouched');
        $this->assertSame([null, 20, null], $this->parts($withCook));
        $this->assertSame([null, null, 60], $this->parts($withWait));
        // The total stays, the recipe does not count as edited.
        $this->assertSame('01:30', $legacy->fresh()->preparation_time?->format('H:i'));
        $this->assertSame(90, RecipeTimes::totalMinutes($legacy->fresh()));
        $this->assertSame($updatedAt, DB::table('recipes')->where('id', $legacy->id)->value('updated_at'));

        // Running it again changes nothing.
        $this->migration('up');
        $this->assertSame([null, 90, null], $this->parts($legacy));

        // Edited later: a recipe with a preparation time now is no longer the migration's value.
        $short->refresh()->update(['prep_minutes' => 10]);

        $this->migration('down');

        $this->assertSame([null, null, null], $this->parts($legacy));
        $this->assertSame('01:30', $legacy->fresh()->preparation_time?->format('H:i'));
        $this->assertSame([10, 20, null], $this->parts($short));
        $this->assertSame([15, null, null], $this->parts($withPrep));
        $this->assertSame([null, 20, null], $this->parts($withCook), 'set by hand (not the total): kept');
        $this->assertSame([null, null, 60], $this->parts($withWait));
    }

    public function test_the_copied_cooking_time_is_the_sum_so_the_total_keeps_following_the_parts(): void
    {
        $recipe = $this->recipe(['preparation_time' => '01:00:00']);
        $this->migration('up');

        // Shorter cooking: the total follows (it equals the sum of the parts).
        $recipe->refresh()->update(['cook_minutes' => 45]);
        $this->assertSame(45, RecipeTimes::minutesFromTime($recipe->fresh()->preparation_time));

        // Adding a preparation time adds to the total.
        $recipe->refresh()->update(['prep_minutes' => 15]);
        $this->assertSame(60, RecipeTimes::minutesFromTime($recipe->fresh()->preparation_time));

        // A total set by hand (parallel phases) stays.
        $recipe->refresh()->update(['preparation_time' => '00:50']);
        $recipe->refresh()->update(['wait_minutes' => 30]);
        $this->assertSame(50, RecipeTimes::minutesFromTime($recipe->fresh()->preparation_time));

        // The editor behaves the same: «Kochen» shows the copied value, the total follows it live.
        $this->actingAs(User::factory()->admin()->create());
        $editor = $this->recipe(['preparation_time' => '00:40:00']);
        $this->migration('up');

        Livewire::test(EditRecipe::class, ['record' => $editor->getRouteKey()])
            ->assertFormSet(['prep_minutes' => null, 'cook_minutes' => 40, 'wait_minutes' => null])
            ->fillForm(['prep_minutes' => 10])
            ->assertFormSet(['preparation_time' => '00:50'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([10, 40, null], $this->parts($editor));
        $this->assertSame('00:50', $editor->fresh()->preparation_time?->format('H:i'));

        // New recipes: the total is the sum of the parts, nothing is copied.
        $new = Recipe::factory()->create(['is_public' => true, 'cookbook_id' => null, 'preparation_time' => null, 'prep_minutes' => 20, 'cook_minutes' => null, 'wait_minutes' => null]);
        $this->assertSame([20, null, null], $this->parts($new));
        $this->assertSame('00:20', $new->fresh()->preparation_time?->format('H:i'));
    }
}
