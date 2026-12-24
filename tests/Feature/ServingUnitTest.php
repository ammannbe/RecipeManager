<?php

namespace Tests\Feature;

use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Mcp\McpPermission;
use App\Mcp\Servers\RecipesServer;
use App\Mcp\Tools\ListVocabularyTool;
use App\Models\McpGrant;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Servings;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

class ServingUnitTest extends TestCase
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

    public function test_every_unit_has_labels_a_kind_and_a_scaling(): void
    {
        $catalog = collect(ServingUnit::catalog())->keyBy('key');

        $this->assertSame(ServingUnit::keys(), $catalog->keys()->all());
        $this->assertSame(['key' => 'tray', 'singular' => 'Blech', 'plural' => 'Bleche', 'kind' => 'batch', 'scaling' => 'whole_units'], $catalog['tray']);
        $this->assertSame(['key' => 'jar', 'singular' => 'Glas', 'plural' => 'Gläser', 'kind' => 'yield', 'scaling' => 'multiple'], $catalog['jar']);
        $this->assertSame(['key' => 'portion', 'singular' => 'Portion', 'plural' => 'Portionen', 'kind' => 'portions', 'scaling' => 'persons'], $catalog['portion']);

        foreach (ServingUnit::cases() as $unit) {
            $this->assertNotSame('', $unit->labels()[0]);
            $this->assertSame($unit->kind()->scalesWithPersons(), $unit->scaling() === 'persons');
        }

        $this->assertSame('1 Blech', '1 '.ServingUnit::Tray->label(1));
        $this->assertSame('Zöpfe', ServingUnit::Braid->label(2));
        $this->assertSame('Portionen', ServingUnit::Portion->label(0.5));
        $this->assertSame(['Portionen (skalierbar)', 'Ganze Einheiten (Blech, Form, Brot …)', 'Ausbeute (Stück, Gläser, Liter …)'], array_keys($this->withLocale('de', fn (): array => ServingUnit::groupedOptions())));
    }

    public function test_legacy_texts_map_exactly_or_loosely(): void
    {
        $exact = [
            'Portionen' => ServingUnit::Portion, 'Personen' => ServingUnit::Portion, 'pers.' => ServingUnit::Portion,
            'Stück' => ServingUnit::Piece, 'stk.' => ServingUnit::Piece, ' Gläser ' => ServingUnit::Jar,
            'Liter' => ServingUnit::Litre, 'dl' => ServingUnit::Decilitre, 'Cakeform' => ServingUnit::LoafTin,
            'Kastenform' => ServingUnit::LoafTin, 'Laib' => ServingUnit::Bread, 'Brot' => ServingUnit::Bread,
            'Zöpfe' => ServingUnit::Braid, 'tray' => ServingUnit::Tray,
        ];

        foreach ($exact as $text => $unit) {
            $this->assertSame($unit, ServingUnit::fromText($text), $text);
            $this->assertSame([$unit, 'exact'], ServingUnit::fromTextLoosely($text), $text);
        }

        // Extra text is never dropped silently: only the loose mapping (for the reviewed backfill) takes it.
        foreach (['Gläser à 220 g' => ServingUnit::Jar, 'Blech (18 x 27cm)' => ServingUnit::Tray, 'Fläschli à 3.5dl' => ServingUnit::Bottle, 'Guetzli' => ServingUnit::Piece, 'Stück (1 Blech)' => ServingUnit::Piece] as $text => $unit) {
            $this->assertNull(ServingUnit::fromText($text), $text);
            $this->assertSame([$unit, 'partial'], ServingUnit::fromTextLoosely($text), $text);
        }

        foreach (['Säckli à 20 Stk.', '100g-Säckli', 'Würste', 'Stollen', '', null] as $text) {
            $this->assertNull(ServingUnit::fromTextLoosely($text), (string) $text);
        }
    }

    public function test_the_unit_sets_the_kind_on_every_save_and_labels_the_recipe(): void
    {
        $recipe = $this->recipe(['servings' => 2, 'serving_unit' => ServingUnit::Tray, 'servings_kind' => ServingsKind::Portions]);
        $this->assertSame(ServingsKind::Batch, $recipe->fresh()->servings_kind);

        $recipe->update(['serving_unit' => ServingUnit::Jar, 'servings_kind' => ServingsKind::Batch]);
        $this->assertSame(ServingsKind::Yield, $recipe->fresh()->servings_kind);

        $this->assertSame('2 Gläser', Servings::label($recipe->fresh(), locale: 'de-CH'));
        $this->assertSame('1 Glas', Servings::label($recipe->fresh(), 1, 'de-CH'));
        // The unit wins over a legacy text that is still kept.
        $legacy = $this->recipe(['servings' => 3, 'serving_type' => 'Gläser à 220 g', 'servings_kind' => ServingsKind::Yield]);
        $this->assertSame('3 Gläser à 220 g', Servings::label($legacy, locale: 'de-CH'));
        $legacy->update(['serving_unit' => ServingUnit::Jar]);
        $this->assertSame('3 Gläser', Servings::label($legacy->fresh(), locale: 'de-CH'));
        $this->assertSame('Gläser', Servings::typeText($legacy->fresh()));
        $this->assertSame('Gläser à 220 g', $legacy->fresh()->serving_type);
    }

    public function test_a_unit_replaces_the_legacy_text_checks_of_the_review(): void
    {
        // «Stück (1 Blech)» as portions is a mismatch while there is no unit …
        $recipe = $this->recipe(['servings' => 24, 'serving_type' => 'Stück (1 Blech)']);
        $this->assertContains('batch_type_as_portions', Servings::reasons($recipe));
        $this->assertTrue(Recipe::query()->needsServingsReview()->whereKey($recipe->id)->exists());

        // … a unit from the list settles it (24 pieces are a yield, not 24 trays).
        $recipe->update(['serving_unit' => ServingUnit::Piece]);
        $this->assertSame([], Servings::reasons($recipe->fresh()));
        $this->assertFalse(Recipe::query()->needsServingsReview()->whereKey($recipe->id)->exists());
    }

    public function test_the_recipe_page_and_the_api_use_the_unit(): void
    {
        $user = User::factory()->create();
        $recipe = $this->recipe(['servings' => 2, 'serving_unit' => ServingUnit::Braid, 'portions_per_batch' => 8]);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('2 Zöpfe');

        Passport::actingAs($user);
        $this->getJson('/api/recipes/'.$recipe->id)
            ->assertOk()
            ->assertJsonPath('data.serving_type', 'Zöpfe')
            ->assertJsonPath('data.servings_unit', 'Zöpfe')
            ->assertJsonPath('data.servings_unit_key', 'braid')
            ->assertJsonPath('data.servings_kind', 'batch');

        $this->getJson('/api/vocabulary')
            ->assertOk()
            ->assertJsonPath('data.serving_units.0', ['key' => 'portion', 'singular' => 'Portion', 'plural' => 'Portionen', 'kind' => 'portions', 'scaling' => 'persons'])
            ->assertJsonCount(count(ServingUnit::cases()), 'data.serving_units');
    }

    public function test_mcp_lists_the_serving_units(): void
    {
        $user = User::factory()->create();
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude Code', ['http://localhost/callback'], confidential: false);
        McpGrant::query()->create(['user_id' => $user->id, 'oauth_client_id' => $client->getKey(), 'permissions' => [McpPermission::Read->value]]);
        Passport::actingAs($user, [Registrar::OAUTH_SCOPE], 'api', $client);

        RecipesServer::tool(ListVocabularyTool::class)
            ->assertOk()
            ->assertSee('"serving_units"')
            ->assertSee('"key":"loaf_tin"');
    }

    public function test_the_editor_shows_the_previous_text_only_without_a_unit(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $assigned = $this->recipe(['servings' => 1, 'serving_type' => 'Kuchen', 'serving_unit' => ServingUnit::Cake]);
        $legacy = $this->recipe(['servings' => 46, 'serving_type' => 'Stück']);

        Livewire::test(EditRecipe::class, ['record' => $assigned->getRouteKey()])
            ->assertFormSet(['serving_unit' => ServingUnit::Cake->value])
            ->assertDontSee('Previously:')
            ->assertDontSee('Kuchen (suggestion');

        Livewire::test(EditRecipe::class, ['record' => $legacy->getRouteKey()])
            ->assertSee('Previously: «Stück» (suggestion: Stück).');
    }

    public function test_the_unit_backfill_proposes_applies_and_reverts(): void
    {
        $soup = $this->recipe(['servings' => 4, 'serving_type' => null]);
        $cookies = $this->recipe(['servings' => 46, 'serving_type' => 'Stück']);
        $jam = $this->recipe(['servings' => 6, 'serving_type' => 'Gläser (à 250g)']);
        $tray = $this->recipe(['servings' => 1, 'serving_type' => 'Blech', 'servings_kind' => ServingsKind::Batch, 'portions_per_batch' => 12]);
        $bags = $this->recipe(['servings' => 8, 'serving_type' => 'Säckli à 20 Stk.']);
        $done = $this->recipe(['servings' => 2, 'serving_unit' => ServingUnit::Portion]);
        $file = sys_get_temp_dir().'/unit-proposals-'.uniqid().'.json';
        $unmappedFile = substr($file, 0, -5).'.unmapped.json';

        $this->command('recipes:audit-servings', ['--unit-proposals' => $file])
            ->expectsOutputToContain('4 unit proposal(s)')
            ->expectsOutputToContain('1 without a fitting unit')
            ->assertSuccessful();

        /** @var list<array<string, mixed>> $proposals */
        $proposals = json_decode((string) file_get_contents($file), true);
        $byId = collect($proposals)->keyBy('id');
        $this->assertSame([$soup->id, $cookies->id, $jam->id, $tray->id], $byId->keys()->all());
        $this->assertSame(['portion', 'empty', 'portions'], [$byId[$soup->id]['unit_after'], $byId[$soup->id]['match'], $byId[$soup->id]['kind_after']]);
        $this->assertSame(['piece', 'exact', 'portions', 'yield'], [$byId[$cookies->id]['unit_after'], $byId[$cookies->id]['match'], $byId[$cookies->id]['kind_before'], $byId[$cookies->id]['kind_after']]);
        $this->assertSame(['jar', 'partial'], [$byId[$jam->id]['unit_after'], $byId[$jam->id]['match']]);
        $this->assertSame('tray', $byId[$tray->id]['unit_after']);
        $this->assertSame([$bags->id], array_column(json_decode((string) file_get_contents($unmappedFile), true), 'id'));

        // The schema change and the audit changed nothing; a dry run neither.
        $this->command('recipes:apply-servings', ['file' => $file, '--dry-run' => true])->expectsOutputToContain('4 would apply')->assertSuccessful();
        $this->assertNull($cookies->fresh()->serving_unit);

        // Edited by hand since the proposal: skipped.
        $soup->update(['servings' => 5]);

        $this->command('recipes:apply-servings', ['file' => $file])->expectsOutputToContain('3 applied')->assertSuccessful();
        $this->assertSame(ServingUnit::Piece, $cookies->fresh()->serving_unit);
        $this->assertSame(ServingsKind::Yield, $cookies->fresh()->servings_kind);
        $this->assertSame('Stück', $cookies->fresh()->serving_type);
        $this->assertSame(ServingUnit::Jar, $jam->fresh()->serving_unit);
        $this->assertSame('Gläser (à 250g)', $jam->fresh()->serving_type);
        $this->assertSame(12.0, $tray->fresh()->portions_per_batch);
        $this->assertNull($soup->fresh()->serving_unit);
        $this->assertSame(ServingUnit::Portion, $done->fresh()->serving_unit);

        $batch = (string) DB::table('recipe_servings_changes')->where('recipe_id', $cookies->id)->value('batch');
        $this->command('recipes:apply-servings', ['--revert' => $batch])->expectsOutputToContain('3 reverted')->assertSuccessful();
        $this->assertNull($cookies->fresh()->serving_unit);
        $this->assertSame(ServingsKind::Portions, $cookies->fresh()->servings_kind);
        $this->assertSame(ServingsKind::Batch, $tray->fresh()->servings_kind);

        // A kind against the unit is refused.
        $bad = sys_get_temp_dir().'/unit-proposals-'.uniqid().'.json';
        file_put_contents($bad, json_encode([['id' => $cookies->id, 'servings_before' => 46, 'servings_after' => 46, 'unit_after' => 'piece', 'kind_after' => 'portions']]));
        $this->command('recipes:apply-servings', ['file' => $bad])->expectsOutputToContain('invalid: kind_after must be yield')->assertSuccessful();
        $this->assertNull($cookies->fresh()->serving_unit);

        @unlink($file);
        @unlink($unmappedFile);
        @unlink($bad);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLocale(string $locale, callable $callback): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }
}
