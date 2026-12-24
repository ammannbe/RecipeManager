<?php

namespace Tests\Feature;

use App\Filament\Pages\ImportRecipe;
use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Mcp\McpPermission;
use App\Mcp\Servers\RecipesServer;
use App\Mcp\Tools\UpdateRecipeTool;
use App\Models\Category;
use App\Models\Cookbook;
use App\Models\Food;
use App\Models\IngredientAttribute;
use App\Models\McpGrant;
use App\Models\Recipe;
use App\Models\Tag;
use App\Models\Unit;
use App\Models\User;
use App\Services\RecipeImport\RecipeImporter;
use App\Services\RecipeImport\RecipeJsonExporter;
use App\Services\RecipeImport\RecipeJsonSchema;
use App\Services\RecipeImport\RecipeJsonValidator;
use App\Services\RecipeTimes;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

class RecipeTimesTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recipe(array $attributes = []): Recipe
    {
        return Recipe::factory()->create(['is_public' => true, 'cookbook_id' => null, 'preparation_time' => null, ...$attributes]);
    }

    public function test_durations_are_formatted_and_parsed(): void
    {
        app()->setLocale('de');

        $this->assertSame('45 Min.', RecipeTimes::format(45));
        $this->assertSame('2 Std.', RecipeTimes::format(120));
        $this->assertSame('1 Std. 30 Min.', RecipeTimes::format(90));
        $this->assertSame('26 Std.', RecipeTimes::format(1560));
        $this->assertNull(RecipeTimes::format(null));

        $this->assertSame(90, RecipeTimes::fromIso8601('PT1H30M'));
        $this->assertSame(45, RecipeTimes::fromIso8601('P0DT0H45M'));
        $this->assertSame(90, RecipeTimes::fromIso8601('PT90M'));
        $this->assertSame(1440, RecipeTimes::fromIso8601('P1D'));
        $this->assertSame(30, RecipeTimes::fromIso8601('PT0.5H'));
        $this->assertNull(RecipeTimes::fromIso8601('PT'));
        $this->assertNull(RecipeTimes::fromIso8601('30 Minuten'));
        $this->assertNull(RecipeTimes::fromIso8601(null));

        $this->assertSame('01:30', RecipeTimes::toTime(90));
        $this->assertNull(RecipeTimes::toTime(1440));
        $this->assertSame(75, RecipeTimes::minutesFromTime('01:15:00'));
    }

    public function test_schema_org_times_map_to_the_three_parts_and_the_total(): void
    {
        $page = ['@context' => 'https://schema.org', '@graph' => [['@type' => 'WebPage'], ['@type' => ['Recipe'], 'prepTime' => 'PT20M', 'cookTime' => 'PT45M', 'totalTime' => 'PT2H']]];
        $this->assertSame(['prep_minutes' => 20, 'cook_minutes' => 45, 'wait_minutes' => 55, 'preparation_time' => '02:00'], RecipeTimes::fromSchemaOrg($page));

        // No waiting time without parts or when the total is not larger.
        $this->assertSame(['preparation_time' => '00:30'], RecipeTimes::fromSchemaOrg(['@type' => 'Recipe', 'totalTime' => 'PT30M']));
        $this->assertSame(['prep_minutes' => 20, 'cook_minutes' => 20, 'preparation_time' => '00:30'], RecipeTimes::fromSchemaOrg([['@type' => 'Recipe', 'prepTime' => 'PT20M', 'cookTime' => 'PT20M', 'totalTime' => 'PT30M']]));
        // A total above 23:59 only gives the waiting time.
        $this->assertSame(['prep_minutes' => 30, 'wait_minutes' => 2850], RecipeTimes::fromSchemaOrg(['@type' => 'Recipe', 'prepTime' => 'PT30M', 'totalTime' => 'P2D']));
        $this->assertSame([], RecipeTimes::fromSchemaOrg(['@type' => 'Article']));
        $this->assertSame([], RecipeTimes::fromSchemaOrg(null));
    }

    public function test_the_total_defaults_to_the_sum_and_stays_when_set_by_hand(): void
    {
        $recipe = $this->recipe(['prep_minutes' => 20, 'cook_minutes' => 45, 'wait_minutes' => 60]);
        $this->assertSame('02:05', $recipe->fresh()->preparation_time?->format('H:i'));

        // While the total is the sum, it follows the parts.
        $recipe->update(['wait_minutes' => 30]);
        $this->assertSame(95, RecipeTimes::minutesFromTime($recipe->fresh()->preparation_time));

        // Parallel phases: a total set by hand stays when the parts change.
        $recipe->update(['preparation_time' => '01:00']);
        $recipe->update(['cook_minutes' => 50]);
        $this->assertSame(60, RecipeTimes::minutesFromTime($recipe->fresh()->preparation_time));
        $this->assertSame(60, RecipeTimes::totalMinutes($recipe->fresh()));

        // Legacy recipes keep only the total; a sum above 23:59 is not stored but shown.
        $legacy = $this->recipe(['preparation_time' => '00:25']);
        $this->assertSame(25, RecipeTimes::totalMinutes($legacy->fresh()));
        $long = $this->recipe(['prep_minutes' => 30, 'wait_minutes' => 1440]);
        $this->assertNull($long->fresh()->preparation_time);
        $this->assertSame(1470, RecipeTimes::totalMinutes($long->fresh()));
    }

    public function test_the_recipe_page_and_the_share_text_show_the_times(): void
    {
        $recipe = $this->recipe(['prep_minutes' => 20, 'cook_minutes' => 45, 'wait_minutes' => 90]);
        $legacy = $this->recipe(['preparation_time' => '00:25']);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSeeInOrder(['Vorbereiten', '20 Min.', 'Kochen', '45 Min.', 'Wartezeit', '1 Std. 30 Min.', 'Total', '2 Std. 35 Min.'])
            ->assertSee('2 Std. 35 Min.', false);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.show', $legacy))
            ->assertOk()
            ->assertSee('25 Min.')
            ->assertDontSee('Wartezeit');

        // The «quick» filter still uses the total (≤ 30 min).
        $quick = $this->recipe(['name' => 'Schnell', 'prep_minutes' => 10, 'cook_minutes' => 15]);
        $this->get(route('recipes.index', ['quick' => 1]))->assertSee('Schnell')->assertDontSee($recipe->name);
        $this->assertSame('00:25', $quick->fresh()->preparation_time?->format('H:i'));
    }

    public function test_the_editor_has_three_minute_fields_and_fills_the_total(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $recipe = $this->recipe(['serving_type' => null]);

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->fillForm(['prep_minutes' => 15])
            ->assertFormSet(['preparation_time' => '00:15'])
            ->fillForm(['cook_minutes' => 30, 'wait_minutes' => 60])
            ->assertFormSet(['preparation_time' => '01:45'])
            ->call('save')
            ->assertHasNoFormErrors();

        $recipe->refresh();
        $this->assertSame([15, 30, 60], [$recipe->prep_minutes, $recipe->cook_minutes, $recipe->wait_minutes]);
        $this->assertSame('01:45', $recipe->preparation_time?->format('H:i'));

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->fillForm(['preparation_time' => '01:00'])
            ->fillForm(['wait_minutes' => 90])
            ->assertFormSet(['preparation_time' => '01:00'])
            ->fillForm(['prep_minutes' => -5])
            ->call('save')
            ->assertHasFormErrors(['prep_minutes']);
    }

    public function test_the_json_format_api_and_mcp_carry_the_times(): void
    {
        $this->seedLookups();
        $user = User::factory()->admin()->create();
        Cookbook::factory()->create(['name' => 'Omas Backbuch', 'author_id' => $user->author_id]);
        $recipe = app(RecipeImporter::class)->import(app(RecipeJsonValidator::class)->validate((string) json_encode(RecipeJsonSchema::example())), $user);

        $this->assertSame([20, 45, 10], [$recipe->prep_minutes, $recipe->cook_minutes, $recipe->wait_minutes]);
        $exported = app(RecipeJsonExporter::class)->toArray($recipe);
        $this->assertSame([20, 45, 10, '01:15'], [$exported['prep_minutes'], $exported['cook_minutes'], $exported['wait_minutes'], $exported['preparation_time']]);
        $this->assertSame(['integer', 'null'], RecipeJsonSchema::aiSchema()['properties']['wait_minutes']['type']);

        // Older JSON without parts still imports; a total from the parts when it is missing.
        $older = $this->importArray([...RecipeJsonSchema::example(), 'name' => 'Alt', 'prep_minutes' => null, 'cook_minutes' => null, 'wait_minutes' => null], $user);
        $this->assertNull($older->prep_minutes);
        $this->assertSame('01:15', $older->preparation_time?->format('H:i'));
        $parts = $this->importArray([...RecipeJsonSchema::example(), 'name' => 'Teile', 'preparation_time' => null], $user);
        $this->assertSame('01:15', $parts->preparation_time?->format('H:i'));

        $this->expectException(ValidationException::class);
        app(RecipeJsonValidator::class)->validate((string) json_encode([...RecipeJsonSchema::example(), 'cook_minutes' => '10-12']));
    }

    public function test_the_api_and_mcp_read_and_write_the_times(): void
    {
        $user = User::factory()->create();
        $recipe = $this->recipe(['author_id' => $user->author_id, 'prep_minutes' => 10, 'wait_minutes' => 1440]);

        Passport::actingAs($user);
        $this->getJson('/api/recipes/'.$recipe->id)
            ->assertOk()
            ->assertJsonPath('data.prep_minutes', 10)
            ->assertJsonPath('data.cook_minutes', null)
            ->assertJsonPath('data.wait_minutes', 1440)
            ->assertJsonPath('data.total_minutes', 1450);

        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude Code', ['http://localhost/callback'], confidential: false);
        McpGrant::query()->create(['user_id' => $user->id, 'oauth_client_id' => $client->getKey(), 'permissions' => [McpPermission::Update->value]]);
        Passport::actingAs($user, [Registrar::OAUTH_SCOPE], 'api', $client);

        RecipesServer::tool(UpdateRecipeTool::class, ['id' => $recipe->id, 'cook_minutes' => 20, 'wait_minutes' => 30])->assertOk();
        $this->assertSame('01:00', $recipe->fresh()->preparation_time?->format('H:i'));
        RecipesServer::tool(UpdateRecipeTool::class, ['id' => $recipe->id, 'wait_minutes' => 99999])->assertHasErrors();
    }

    public function test_a_web_address_takes_the_schema_org_times(): void
    {
        config(['services.openai.key' => 'test-key', 'services.openai.url' => 'https://openai.test/v1']);
        $this->fakeDns();
        $ai = [...RecipeJsonSchema::example(), 'prep_minutes' => 5, 'cook_minutes' => null, 'wait_minutes' => null, 'preparation_time' => null];
        $ai['ingredient_groups'][0]['ingredients'][1]['alternatives'][0] += ['alternatives' => []];
        $page = '<html><head><script type="application/ld+json">{"@type":"Recipe","name":"Rösti","prepTime":"PT15M","cookTime":"PT25M","totalTime":"PT1H"}</script></head><body><h1>Rösti</h1></body></html>';

        Http::fake([
            'rezepte.test/*' => Http::response($page),
            'openai.test/*' => Http::response(['model' => 'test', 'usage' => ['input_tokens' => 1, 'output_tokens' => 1], 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($ai)]]]]]),
        ]);
        $this->actingAs(User::factory()->create());

        $component = Livewire::test(ImportRecipe::class)
            ->fillForm(['ai_text' => 'https://rezepte.test/roesti'])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertWizardCurrentStep(2);

        $json = json_decode((string) $component->get('data.json'), true);
        $this->assertSame([15, 25, 20, '01:00'], [$json['prep_minutes'], $json['cook_minutes'], $json['wait_minutes'], $json['preparation_time']]);
    }

    private function seedLookups(): void
    {
        Category::factory()->create(['name' => 'Dessert']);
        Unit::factory()->create(['name' => 'g', 'name_shortcut' => 'g']);
        Unit::factory()->create(['name' => 'Prise', 'name_shortcut' => null]);

        foreach (['Mehl', 'Butter', 'Margarine', 'Apfel', 'Salz'] as $food) {
            Food::factory()->create(['name' => $food]);
        }

        foreach (['gesiebt', 'weich', 'säuerlich', 'geschält'] as $attribute) {
            IngredientAttribute::factory()->create(['name' => $attribute]);
        }

        foreach (['Kuchen', 'Herbst'] as $tag) {
            Tag::factory()->create(['name' => $tag]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function importArray(array $data, User $user): Recipe
    {
        return app(RecipeImporter::class)->import(app(RecipeJsonValidator::class)->validate((string) json_encode($data)), $user);
    }
}
