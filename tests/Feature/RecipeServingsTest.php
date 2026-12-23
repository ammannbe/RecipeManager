<?php

namespace Tests\Feature;

use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Models\Food;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Servings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

class RecipeServingsTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recipe(array $attributes = []): Recipe
    {
        return Recipe::factory()->create([
            'is_public' => true,
            'cookbook_id' => null,
            'servings' => 4,
            'serving_type' => null,
            ...$attributes,
        ]);
    }

    public function test_batch_units_are_recognized_and_stueck_counts_as_portions(): void
    {
        foreach (['Blech', 'Blech (18 x 27cm)', 'Backblech', 'Springform', 'Cakeform', 'Form', 'Gugelhopf', 'Laib', 'Kuchen', 'Zopf', 'Brote'] as $type) {
            $this->assertTrue(Servings::isBatchType($type), $type);
        }

        foreach (['Stück', 'stk.', 'Portionen', 'Personen', 'Gläser (à 250g)', 'Brötchen', 'Säckli à 20 Stk.', null] as $type) {
            $this->assertFalse(Servings::isBatchType($type), (string) $type);
        }
    }

    public function test_recipes_count_portions_by_default_and_batch_types_imply_batch(): void
    {
        $this->assertSame(ServingsKind::Portions, $this->recipe(['serving_type' => 'Stück'])->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Portions, (new Recipe)->servings_kind);
        $this->assertSame(ServingsKind::Batch, Servings::kindForType('Springform'));
        // Since the yield kind (2026-12) pieces imply a yield; portions imply nothing.
        $this->assertSame(ServingsKind::Yield, Servings::kindForType('Stück'));
        $this->assertNull(Servings::kindForType('Portionen'));
    }

    public function test_half_portions_are_stored(): void
    {
        $this->assertSame(1.5, $this->recipe(['servings' => 1.5])->fresh()->servings);
    }

    public function test_the_flag_command_marks_batch_types_once_without_touching_updated_at(): void
    {
        $tray = $this->recipe(['serving_type' => 'Blech']);
        $pieces = $this->recipe(['serving_type' => 'Stück']);
        DB::table('recipes')->update(['servings_kind' => 'portions', 'updated_at' => '2020-01-01 00:00:00']);

        $this->command('recipes:flag-batch-servings', ['--dry-run' => true])->expectsOutputToContain('Would mark 1 recipe(s)')->assertSuccessful();
        $this->assertSame(ServingsKind::Portions, $tray->fresh()->servings_kind);

        $this->command('recipes:flag-batch-servings')->expectsOutputToContain('Marked 1 recipe(s)')->assertSuccessful();
        $this->command('recipes:flag-batch-servings')->expectsOutputToContain('Marked 0 recipe(s)')->assertSuccessful();

        $this->assertSame(ServingsKind::Batch, $tray->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Portions, $pieces->fresh()->servings_kind);
        $this->assertSame('2020-01-01 00:00:00', $tray->fresh()->updated_at?->format('Y-m-d H:i:s'));
    }

    public function test_the_review_scope_and_the_audit_reasons_agree(): void
    {
        $ok = $this->recipe(['servings' => 4, 'serving_type' => 'Portionen']);
        $tray = $this->recipe(['servings' => 1, 'serving_type' => 'Blech', 'servings_kind' => ServingsKind::Batch, 'portions_per_batch' => 12]);
        $one = $this->recipe(['servings' => 1]);
        $missing = $this->recipe(['servings' => null]);
        $hundred = $this->recipe(['servings' => 100, 'serving_type' => 'Stück']);
        $mismatch = $this->recipe(['servings' => 2, 'serving_type' => 'Springform', 'servings_kind' => ServingsKind::Portions]);
        $batchWithoutUnit = $this->recipe(['servings' => 1, 'serving_type' => 'Portionen', 'servings_kind' => ServingsKind::Batch]);

        $flagged = Recipe::query()->needsServingsReview()->pluck('id')->sort()->values()->all();

        $this->assertSame([$one->id, $missing->id, $hundred->id, $mismatch->id, $batchWithoutUnit->id], $flagged);
        $this->assertSame([], Servings::reasons($ok));
        $this->assertSame([], Servings::reasons($tray));
        $this->assertSame(['servings_one'], Servings::reasons($one));
        $this->assertSame(['servings_missing'], Servings::reasons($missing));
        $this->assertSame(['servings_large', 'yield_type_as_portions'], Servings::reasons($hundred));
        $this->assertSame(['batch_type_as_portions'], Servings::reasons($mismatch));
        $this->assertSame(['batch_without_unit', 'batch_without_portions'], Servings::reasons($batchWithoutUnit));
    }

    public function test_the_filament_form_saves_kind_and_portions_per_unit_and_validates_servings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $recipe = $this->recipe(['servings' => 4, 'serving_type' => null]);

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->assertFormFieldHidden('portions_per_batch')
            ->fillForm(['servings' => 0])
            ->call('save')
            ->assertHasFormErrors(['servings']);

        // The unit from the list sets the kind: a tray is a batch with portions per unit.
        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->fillForm(['servings' => 1, 'serving_unit' => ServingUnit::Tray->value])
            ->assertFormFieldVisible('portions_per_batch')
            ->fillForm(['portions_per_batch' => 12])
            ->call('save')
            ->assertHasNoFormErrors();

        $recipe->refresh();
        $this->assertSame(ServingUnit::Tray, $recipe->serving_unit);
        $this->assertSame(ServingsKind::Batch, $recipe->servings_kind);
        $this->assertSame(12.0, $recipe->portions_per_batch);
        $this->assertNull($recipe->serving_type);

        // No free text any more and no unit outside the list; a chosen unit cannot be emptied.
        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->assertFormFieldDoesNotExist('serving_type')
            ->assertFormFieldDoesNotExist('servings_kind')
            ->fillForm(['serving_unit' => 'Blech'])
            ->call('save')
            ->assertHasFormErrors(['serving_unit']);

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->fillForm(['serving_unit' => null])
            ->call('save')
            ->assertHasFormErrors(['serving_unit' => 'required']);
    }

    public function test_the_check_servings_filter_lists_suspicious_recipes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $ok = $this->recipe(['servings' => 4]);
        $one = $this->recipe(['servings' => 1]);

        Livewire::test(ListRecipes::class)
            ->filterTable('check_servings')
            ->assertCanSeeTableRecords([$one])
            ->assertCanNotSeeTableRecords([$ok]);
    }

    public function test_the_api_adds_the_servings_fields_and_keeps_the_scaling(): void
    {
        Passport::actingAs(User::factory()->create());
        $food = Food::factory()->create(['name' => 'Mehl']);
        $tray = $this->recipe(['name' => 'Brownies', 'servings' => 1, 'serving_type' => 'Blech', 'servings_kind' => ServingsKind::Batch, 'portions_per_batch' => 12]);
        Ingredient::factory()->create(['recipe_id' => $tray->id, 'ingredient_group_id' => null, 'ingredient_id' => null, 'food_id' => $food->id, 'amount' => 200, 'amount_max' => null, 'unit_id' => null]);
        $soup = $this->recipe(['name' => 'Suppe', 'servings' => 4, 'serving_type' => null]);

        $this->getJson('/api/recipes/'.$tray->id.'?servings=2')
            ->assertOk()
            ->assertJsonPath('data.servings', 2)
            ->assertJsonPath('data.original_servings', 1)
            ->assertJsonPath('data.serving_type', 'Blech')
            ->assertJsonPath('data.servings_unit', 'Blech')
            ->assertJsonPath('data.servings_kind', 'batch')
            ->assertJsonPath('data.portions_per_batch', 12)
            ->assertJsonPath('data.ingredients.0.amount', 400);

        $this->getJson('/api/recipes/'.$soup->id)
            ->assertOk()
            ->assertJsonPath('data.servings_unit', null)
            ->assertJsonPath('data.servings_kind', 'portions')
            ->assertJsonPath('data.portions_per_batch', null);

        $this->postJson('/api/recipes/search', ['food_ids' => [$food->id]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $tray->id)
            ->assertJsonPath('data.0.servings', 1)
            ->assertJsonPath('data.0.servings_unit', 'Blech')
            ->assertJsonPath('data.0.servings_kind', 'batch')
            ->assertJsonPath('data.0.portions_per_batch', 12);
    }

    public function test_the_recipe_page_names_the_unit_and_steps_batches_in_whole_units(): void
    {
        app()->setLocale('de');
        $tray = $this->recipe(['servings' => 1, 'serving_type' => 'Blech', 'servings_kind' => ServingsKind::Batch, 'portions_per_batch' => 12]);
        $soup = $this->recipe(['servings' => 4, 'serving_type' => null]);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $tray))
            ->assertOk()
            ->assertSee('1 Blech')
            ->assertSee('batch: true', false)
            ->assertSee('perUnit: 12', false)
            ->assertSee('Bleche', false);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $soup))
            ->assertOk()
            ->assertSee('4 Portionen')
            ->assertSee('batch: false', false);
    }

    public function test_unit_labels(): void
    {
        $this->assertSame('Bleche', Servings::unitLabel('Blech', ServingsKind::Batch, 2));
        $this->assertSame('Blech', Servings::unitLabel('blech', ServingsKind::Batch, 1));
        $this->assertSame('Stück', Servings::unitLabel('Stück', ServingsKind::Portions, 3));
        $this->assertSame('Blech (18 x 27cm)', Servings::unitLabel('Blech (18 x 27cm)', ServingsKind::Batch, 2));
        $this->assertSame('servings', Servings::unitLabel(null, ServingsKind::Portions, 4));
    }

    public function test_the_audit_command_lists_reasons_and_exports_json_and_csv(): void
    {
        $one = $this->recipe(['name' => 'Eins', 'servings' => 1]);
        $this->recipe(['name' => 'Gut', 'servings' => 4]);
        $trashed = $this->recipe(['name' => 'Weg', 'servings' => 1]);
        $trashed->delete();

        $this->command('recipes:audit-servings')
            ->expectsOutputToContain('1 recipe(s) with suspicious servings.')
            ->assertSuccessful();

        $json = sys_get_temp_dir().'/servings-audit-'.uniqid().'.json';
        $this->command('recipes:audit-servings', ['--format' => 'json', '--output' => $json])->assertSuccessful();
        $rows = json_decode((string) file_get_contents($json), true);
        $this->assertSame([[
            'id' => $one->id, 'name' => 'Eins', 'url' => route('recipes.show', $one), 'servings' => 1, 'serving_type' => null,
            'servings_kind' => 'portions', 'portions_per_batch' => null, 'reasons' => ['servings_one'],
        ]], $rows);

        $csv = sys_get_temp_dir().'/servings-audit-'.uniqid().'.csv';
        $this->command('recipes:audit-servings', ['--format' => 'csv', '--output' => $csv, '--reason' => ['servings_one']])->assertSuccessful();
        $lines = file($csv, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines);
        $this->assertSame('id,name,url,servings,serving_type,servings_kind,portions_per_batch,reasons', $lines[0]);
        $this->assertStringEndsWith(',servings_one', $lines[1]);

        $this->command('recipes:audit-servings', ['--reason' => ['nope']])->assertFailed();

        unlink($json);
        unlink($csv);
    }

    /**
     * @param  list<array<string, mixed>>  $proposals
     */
    private function proposalsFile(array $proposals): string
    {
        $file = sys_get_temp_dir().'/servings-proposals-'.uniqid().'.json';
        file_put_contents($file, json_encode($proposals));
        $this->beforeApplicationDestroyed(fn () => @unlink($file));

        return $file;
    }

    public function test_apply_checks_the_before_values_logs_changes_and_reverts(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $brownies = $this->recipe(['name' => 'Brownies', 'servings' => 4, 'serving_type' => null]);
        $soup = $this->recipe(['name' => 'Suppe', 'servings' => 1]);
        $changed = $this->recipe(['name' => 'Geändert', 'servings' => 6]);
        $trashed = $this->recipe(['name' => 'Papierkorb', 'servings' => 1]);
        $trashed->delete();
        $other = $this->recipe(['name' => 'Unbeteiligt', 'servings' => 1]);
        $ingredient = Ingredient::factory()->create(['recipe_id' => $brownies->id, 'ingredient_group_id' => null, 'ingredient_id' => null]);
        $ingredientUpdatedAt = $ingredient->fresh()->updated_at?->toDateTimeString();

        $file = $this->proposalsFile([
            ['id' => $brownies->id, 'servings_before' => 4, 'servings_after' => 1, 'kind_after' => 'batch', 'type_after' => 'Blech', 'portions_per_batch_after' => 12, 'reason' => 'One tray of brownies'],
            ['id' => $soup->id, 'servings_before' => 1, 'servings_after' => 4, 'type_after' => 'Portionen', 'reason' => 'Soup for 4'],
            ['id' => $changed->id, 'servings_before' => 1, 'servings_after' => 4, 'reason' => 'Changed meanwhile'],
            ['id' => $trashed->id, 'servings_before' => 1, 'servings_after' => 4, 'reason' => 'Trashed'],
            ['id' => 999999, 'servings_before' => 1, 'servings_after' => 4, 'reason' => 'Gone'],
            ['id' => $soup->id, 'servings_before' => 1, 'servings_after' => 2, 'reason' => 'Duplicate'],
            ['id' => 'x', 'servings_after' => 2],
            ['id' => $other->id, 'servings_before' => 1, 'servings_after' => 0, 'reason' => 'Invalid'],
        ]);

        $this->command('recipes:apply-servings', ['file' => $file, '--dry-run' => true])
            ->expectsOutputToContain('8 proposal(s): 2 would apply')
            ->expectsOutputToContain('skipped: changed since proposal (servings is 6, expected 1)')
            ->assertSuccessful();
        $this->assertSame(4.0, $brownies->fresh()->servings);
        $this->assertSame(0, DB::table('recipe_servings_changes')->count());

        Carbon::setTestNow('2026-12-10 11:00:00');
        $this->command('recipes:apply-servings', ['file' => $file])
            ->expectsOutputToContain('8 proposal(s): 2 applied')
            ->expectsOutputToContain('Revert with: php artisan recipes:apply-servings --revert=')
            ->assertSuccessful();

        $brownies->refresh();
        $this->assertSame(1.0, $brownies->servings);
        $this->assertSame(ServingsKind::Batch, $brownies->servings_kind);
        $this->assertSame('Blech', $brownies->serving_type);
        $this->assertSame(12.0, $brownies->portions_per_batch);
        $this->assertSame(4.0, $soup->fresh()->servings);
        $this->assertSame('Portionen', $soup->fresh()->serving_type);
        $this->assertSame(6.0, $changed->fresh()->servings);
        $this->assertSame(1.0, Recipe::withTrashed()->find($trashed->id)?->servings);
        $this->assertSame(1.0, $other->fresh()->servings);

        // Only the changed recipes; no ingredient rows, no unrelated recipes.
        $this->assertSame('2026-12-10 10:00:00', $other->fresh()->updated_at?->toDateTimeString());
        $this->assertSame('2026-12-10 10:00:00', $changed->fresh()->updated_at?->toDateTimeString());
        $this->assertSame($ingredientUpdatedAt, $ingredient->fresh()->updated_at?->toDateTimeString());

        $log = DB::table('recipe_servings_changes')->where('recipe_id', $brownies->id)->first();
        $this->assertNotNull($log);
        $this->assertSame(['servings' => 4, 'servings_kind' => 'portions', 'serving_type' => null, 'serving_unit' => null, 'portions_per_batch' => null], json_decode($log->before, true));
        $this->assertSame(['servings' => 1, 'servings_kind' => 'batch', 'serving_type' => 'Blech', 'serving_unit' => null, 'portions_per_batch' => 12], json_decode($log->after, true));
        $this->assertSame('One tray of brownies', $log->reason);
        $this->assertSame(2, DB::table('recipe_servings_changes')->where('batch', $log->batch)->count());

        // Applying the same file again changes nothing: the before values no longer match.
        $this->command('recipes:apply-servings', ['file' => $file])->expectsOutputToContain('0 applied')->assertSuccessful();

        // Revert: the soup was edited by hand meanwhile and stays.
        $soup->update(['servings' => 5]);
        $this->command('recipes:apply-servings', ['--revert' => $log->batch])
            ->expectsOutputToContain('1 reverted')
            ->expectsOutputToContain('skipped: changed since apply')
            ->assertSuccessful();

        $brownies->refresh();
        $this->assertSame(4.0, $brownies->servings);
        $this->assertSame(ServingsKind::Portions, $brownies->servings_kind);
        $this->assertNull($brownies->serving_type);
        $this->assertNull($brownies->portions_per_batch);
        $this->assertSame(5.0, $soup->fresh()->servings);
        $this->assertNotNull(DB::table('recipe_servings_changes')->where('recipe_id', $brownies->id)->value('reverted_at'));
    }

    public function test_apply_refuses_a_missing_or_broken_file(): void
    {
        $this->command('recipes:apply-servings', ['file' => '/nonexistent.json'])->assertFailed();

        $file = sys_get_temp_dir().'/servings-proposals-'.uniqid().'.json';
        file_put_contents($file, '{"id": 1}');
        $this->command('recipes:apply-servings', ['file' => $file])->assertFailed();
        unlink($file);
    }

    public function test_yield_units_are_recognized_apart_from_batch_and_portion_units(): void
    {
        foreach (['Stück', 'stk.', 'Stücke', 'Gläser', 'Gläser (à 250g)', 'Glas', 'Tafeln', 'Tafel', 'Liter', 'l', 'dl', 'Flaschen', 'Brötchen', 'Guetzli', 'Säckli à 20 Stk.', 'kg'] as $type) {
            $this->assertTrue(Servings::isYieldType($type), $type);
            $this->assertSame(ServingsKind::Yield, Servings::kindForType($type), $type);
        }

        // Batch units stay batches (Brot, Zopf, Laib …), portions and persons stay portions.
        foreach (['Blech', 'Brote', 'Zopf', 'Laib', 'Stück (1 Blech)', 'Portionen', 'Personen', 'Portionen à 200 g', 'Pfannkuchen', '', null] as $type) {
            $this->assertFalse(Servings::isYieldType($type), (string) $type);
        }

        $this->assertSame(ServingsKind::Batch, Servings::kindForType('Brote'));
        $this->assertNull(Servings::kindForType('Personen'));
    }

    public function test_a_type_change_implies_the_kind_without_overriding_a_kind_chosen_by_hand(): void
    {
        $this->assertSame(ServingsKind::Yield, Servings::kindAfterTypeChange('Gläser', ServingsKind::Portions));
        $this->assertSame(ServingsKind::Yield, Servings::kindAfterTypeChange('Gläser', null));
        $this->assertSame(ServingsKind::Batch, Servings::kindAfterTypeChange('Gläser', ServingsKind::Batch));
        $this->assertSame(ServingsKind::Batch, Servings::kindAfterTypeChange('Blech', ServingsKind::Yield));
        $this->assertSame(ServingsKind::Yield, Servings::kindAfterTypeChange('Portionen', ServingsKind::Yield));
        $this->assertNull(Servings::kindAfterTypeChange('Portionen', null));
    }

    public function test_yield_labels_and_kind(): void
    {
        app()->setLocale('de');
        $cookies = $this->recipe(['servings' => 46, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield]);

        $this->assertTrue($cookies->isYield());
        $this->assertFalse(ServingsKind::Yield->scalesWithPersons());
        $this->assertFalse(ServingsKind::Batch->scalesWithPersons());
        $this->assertTrue(ServingsKind::Portions->scalesWithPersons());
        $this->assertSame('46 Stück', Servings::label($cookies, locale: 'de-CH'));
        $this->assertSame('Tafeln', Servings::unitLabel('Tafel', ServingsKind::Yield, 2));
        $this->assertSame('Stück', Servings::unitLabel(null, ServingsKind::Yield, 4));
    }

    public function test_the_review_filter_skips_yields_and_confirmed_recipes(): void
    {
        $cookies = $this->recipe(['servings' => 46, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield]);
        $cookiesAsPortions = $this->recipe(['servings' => 46, 'serving_type' => 'Stück']);
        $buffet = $this->recipe(['servings' => 30, 'serving_type' => 'Portionen']);
        $yieldWithoutUnit = $this->recipe(['servings' => 4, 'serving_type' => null, 'servings_kind' => ServingsKind::Yield]);
        $yieldPerPerson = $this->recipe(['servings' => 4, 'serving_type' => 'Personen', 'servings_kind' => ServingsKind::Yield]);
        $jam = $this->recipe(['servings' => 4, 'serving_type' => 'Gläser', 'servings_kind' => ServingsKind::Yield]);
        $missingYield = $this->recipe(['servings' => null, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield]);

        $flagged = fn (): array => Recipe::query()->needsServingsReview()->pluck('id')->sort()->values()->all();
        $expected = [$cookiesAsPortions->id, $buffet->id, $yieldWithoutUnit->id, $yieldPerPerson->id, $missingYield->id];

        $this->assertSame($expected, $flagged());
        $this->assertSame([], Servings::reasons($cookies));
        $this->assertSame([], Servings::reasons($jam));
        $this->assertSame(['yield_without_unit'], Servings::reasons($yieldWithoutUnit));
        $this->assertSame(['yield_without_unit'], Servings::reasons($yieldPerPerson));

        // The PHP mirror agrees with the query for every recipe.
        foreach (Recipe::all() as $recipe) {
            $this->assertSame(in_array($recipe->id, $expected, true), Servings::needsReview($recipe), $recipe->name);
        }

        // Confirmed: gone until the servings change; saveQuietly() (apply-servings) keeps it.
        $buffet->forceFill(['servings_checked_at' => now()])->save();
        $this->assertNotContains($buffet->id, $flagged());
        $this->assertFalse(Servings::needsReview($buffet->fresh()));

        $buffet->update(['name' => 'Buffet']);
        $this->assertNotNull($buffet->fresh()->servings_checked_at);

        $buffet->forceFill(['servings' => 40])->saveQuietly();
        $this->assertNotNull($buffet->fresh()->servings_checked_at);

        $buffet->update(['servings' => 32]);
        $this->assertNull($buffet->fresh()->servings_checked_at);
        $this->assertContains($buffet->id, $flagged());
    }

    public function test_the_list_confirms_servings_without_touching_updated_at(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $own = $this->recipe(['servings' => 30, 'serving_type' => 'Portionen', 'author_id' => $user->author_id]);
        $other = $this->recipe(['servings' => 1, 'author_id' => $user->author_id]);
        $cookies = $this->recipe(['servings' => 46, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield, 'author_id' => $user->author_id]);
        DB::table('recipes')->update(['updated_at' => '2020-01-01 00:00:00']);

        Livewire::test(ListRecipes::class)
            ->assertTableActionHidden('confirmServings', $cookies)
            ->assertTableActionVisible('confirmServings', $own);

        Livewire::test(ListRecipes::class)
            ->filterTable('check_servings')
            ->assertCanSeeTableRecords([$own, $other])
            ->assertCanNotSeeTableRecords([$cookies])
            ->callTableAction('confirmServings', $own)
            ->assertHasNoTableActionErrors()
            ->assertCanNotSeeTableRecords([$own]);

        Livewire::test(ListRecipes::class)
            ->filterTable('check_servings')
            ->callTableBulkAction('confirmServings', [$other])
            ->assertCanNotSeeTableRecords([$other]);

        $this->assertNotNull($own->fresh()->servings_checked_at);
        $this->assertNotNull($other->fresh()->servings_checked_at);
        $this->assertSame('2020-01-01 00:00:00', $own->fresh()->updated_at?->format('Y-m-d H:i:s'));
    }

    public function test_others_cannot_confirm_servings(): void
    {
        $owner = User::factory()->create();
        $recipe = $this->recipe(['servings' => 30, 'author_id' => $owner->author_id]);
        $this->actingAs(User::factory()->create());

        Livewire::test(ListRecipes::class)
            ->callTableBulkAction('confirmServings', [$recipe]);

        $this->assertNull($recipe->fresh()->servings_checked_at);
    }

    public function test_the_form_turns_a_yield_unit_into_a_yield_and_keeps_legacy_recipes_savable(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // A legacy recipe: free text, no unit yet. Other edits still save (the backfill decides).
        $recipe = $this->recipe(['servings' => 4, 'serving_type' => 'Gläser à 220 g']);

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->assertSee('Gläser à 220 g')
            ->fillForm(['servings' => 5])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($recipe->fresh()->serving_unit);
        $this->assertSame('Gläser à 220 g', $recipe->fresh()->serving_type);

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->fillForm(['servings' => 6, 'serving_unit' => ServingUnit::Jar->value])
            ->assertFormFieldHidden('portions_per_batch')
            ->call('save')
            ->assertHasNoFormErrors();

        $recipe->refresh();
        $this->assertSame(ServingUnit::Jar, $recipe->serving_unit);
        $this->assertSame(ServingsKind::Yield, $recipe->servings_kind);
        // The legacy text stays until the approved backfill is done (nothing is lost).
        $this->assertSame('Gläser à 220 g', $recipe->serving_type);

        // Back to portions only through a portions unit.
        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->fillForm(['serving_unit' => ServingUnit::Portion->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(ServingsKind::Portions, $recipe->fresh()->servings_kind);
    }

    public function test_the_recipe_page_shows_a_yield_and_steps_it_as_a_multiple(): void
    {
        app()->setLocale('de');
        $cookies = $this->recipe(['servings' => 46, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield]);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $cookies))
            ->assertOk()
            ->assertSee('ergibt')
            ->assertSee('46 Stück')
            ->assertSee('fixedYield: true', false)
            ->assertSee('batch: false', false)
            ->assertSee('Grössere Menge', false)
            ->assertDontSee('Portionen erhöhen', false);

        $soup = $this->recipe(['servings' => 4]);
        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $soup))
            ->assertOk()
            ->assertSee('fixedYield: false', false)
            ->assertSee('Portionen erhöhen', false);
    }

    public function test_the_api_sends_the_yield_kind_and_keeps_the_scaling(): void
    {
        Passport::actingAs(User::factory()->create());
        $food = Food::factory()->create(['name' => 'Mehl']);
        $cookies = $this->recipe(['name' => 'Guetzli', 'servings' => 46, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield]);
        Ingredient::factory()->create(['recipe_id' => $cookies->id, 'ingredient_group_id' => null, 'ingredient_id' => null, 'food_id' => $food->id, 'amount' => 300, 'amount_max' => null, 'unit_id' => null]);

        // Unchanged contract: ?servings= scales by wanted ÷ servings (a consumer asks for a multiple).
        $this->getJson('/api/recipes/'.$cookies->id.'?servings=92')
            ->assertOk()
            ->assertJsonPath('data.servings', 92)
            ->assertJsonPath('data.original_servings', 46)
            ->assertJsonPath('data.servings_unit', 'Stück')
            ->assertJsonPath('data.servings_kind', 'yield')
            ->assertJsonPath('data.portions_per_batch', null)
            ->assertJsonPath('data.ingredients.0.amount', 600);

        $this->postJson('/api/recipes/search', ['food_ids' => [$food->id]])
            ->assertOk()
            ->assertJsonPath('data.0.servings_kind', 'yield');
    }

    public function test_the_audit_writes_kind_proposals_that_apply_and_revert(): void
    {
        $cookies = $this->recipe(['name' => 'Guetzli', 'servings' => 46, 'serving_type' => 'Stück']);
        $jam = $this->recipe(['name' => 'Konfitüre', 'servings' => 4, 'serving_type' => 'Gläser']);
        $tray = $this->recipe(['name' => 'Brownies', 'servings' => 1, 'serving_type' => 'Blech']);
        $soup = $this->recipe(['name' => 'Suppe', 'servings' => 4, 'serving_type' => 'Portionen']);
        $done = $this->recipe(['name' => 'Schon', 'servings' => 24, 'serving_type' => 'Stück', 'servings_kind' => ServingsKind::Yield]);
        $changed = $this->recipe(['name' => 'Geändert', 'servings' => 12, 'serving_type' => 'Stück']);
        DB::table('recipes')->update(['servings_kind' => 'portions']);
        DB::table('recipes')->where('id', $done->id)->update(['servings_kind' => 'yield']);

        $file = sys_get_temp_dir().'/servings-kinds-'.uniqid().'.json';
        $this->beforeApplicationDestroyed(fn () => @unlink($file));

        $this->command('recipes:audit-servings', ['--reason' => ['yield_type_as_portions', 'batch_type_as_portions'], '--proposals' => $file])
            ->expectsOutputToContain('4 kind proposal(s)')
            ->assertSuccessful();

        /** @var list<array<string, mixed>> $proposals */
        $proposals = json_decode((string) file_get_contents($file), true);
        $this->assertSame([$cookies->id, $jam->id, $tray->id, $changed->id], array_column($proposals, 'id'));
        $this->assertSame(['yield', 'yield', 'batch', 'yield'], array_column($proposals, 'kind_after'));
        $this->assertSame([
            'id' => $cookies->id, 'name' => 'Guetzli', 'url' => route('recipes.show', $cookies), 'servings_before' => 46, 'servings_after' => 46,
            'kind_before' => 'portions', 'kind_after' => 'yield', 'type_before' => 'Stück', 'portions_per_batch_before' => null,
            'reason' => 'yield_type_as_portions',
        ], $proposals[0]);

        // Dry run: nothing changes.
        $this->command('recipes:apply-servings', ['file' => $file, '--dry-run' => true])
            ->expectsOutputToContain('4 would apply')
            ->assertSuccessful();
        $this->assertSame(ServingsKind::Portions, $cookies->fresh()->servings_kind);

        // Changed after the review: skipped by the before check.
        $changed->update(['serving_type' => 'Personen', 'servings_kind' => ServingsKind::Portions]);

        $this->command('recipes:apply-servings', ['file' => $file])
            ->expectsOutputToContain('3 applied')
            ->assertSuccessful();

        $this->assertSame(ServingsKind::Yield, $cookies->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Yield, $jam->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Batch, $tray->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Portions, $changed->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Portions, $soup->fresh()->servings_kind);
        $this->assertNotContains($cookies->id, Recipe::query()->needsServingsReview()->pluck('id')->all());

        $batch = (string) DB::table('recipe_servings_changes')->value('batch');
        $this->command('recipes:apply-servings', ['--revert' => $batch])
            ->expectsOutputToContain('3 reverted')
            ->assertSuccessful();

        $this->assertSame(ServingsKind::Portions, $cookies->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Portions, $tray->fresh()->servings_kind);

        // The written file can be applied again after a revert, and an unknown kind is refused.
        $bad = $this->proposalsFile([['id' => $soup->id, 'servings_before' => 4, 'servings_after' => 4, 'kind_after' => 'pieces']]);
        $this->command('recipes:apply-servings', ['file' => $bad])
            ->expectsOutputToContain('kind_after must be one of portions, batch, yield')
            ->assertSuccessful();
    }
}
