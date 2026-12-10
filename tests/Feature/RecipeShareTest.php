<?php

namespace Tests\Feature;

use App\Models\Cookbook;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Tests\TestCase;

class RecipeShareTest extends TestCase
{
    public function test_a_public_recipe_has_the_share_and_copy_buttons_with_its_canonical_url(): void
    {
        $recipe = Recipe::factory()->create([
            'is_public' => true,
            'cookbook_id' => null,
            'name' => 'Apfelkuchen',
            'servings' => 4,
            'serving_type' => null,
            'preparation_time' => '01:30:00',
        ]);

        $url = route('recipes.show', $recipe);

        $this->get($url)
            ->assertOk()
            ->assertSee('data-recipe-share', false)
            ->assertSee('data-share-button', false)
            ->assertSee('data-copy-link-button', false)
            ->assertSee('x-data="recipeShare(', false)
            ->assertSee('aria-label="'.__('Share recipe').'"', false)
            ->assertSee('aria-label="'.__('Copy link to recipe').'"', false)
            ->assertSee('class="relative print:hidden"', false)
            ->assertSee(Js::from($url)->toHtml(), false)
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertDontSee('data-share-private-hint', false);
    }

    public function test_a_public_recipe_has_recipe_specific_link_preview_tags(): void
    {
        Storage::fake('recipes');

        $recipe = Recipe::factory()->create([
            'is_public' => true,
            'cookbook_id' => null,
            'name' => 'Apfelkuchen',
            'servings' => 4,
            'serving_type' => null,
            'preparation_time' => '01:30:00',
        ]);
        Storage::disk('recipes')->put($recipe->getKey().'/photo.jpg', 'binary');
        $recipe->photos = ['photo.jpg'];
        $recipe->save();

        $description = __(':count servings', ['count' => 4]).' · '.__(':hours h :minutes min', ['hours' => 1, 'minutes' => 30]);
        $photo = route('recipes.photo', ['recipe' => $recipe, 'filename' => 'photo.jpg']);

        $this->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('<meta property="og:title" content="Apfelkuchen">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<meta property="og:url" content="'.route('recipes.show', $recipe).'">', false)
            ->assertSee('<meta property="og:description" content="'.e($description).'">', false)
            ->assertSee('<meta property="og:image" content="'.$photo.'?v=', false)
            ->assertDontSee('og-image.png', false);
    }

    public function test_a_recipe_in_a_public_cookbook_counts_as_public(): void
    {
        $cookbook = Cookbook::factory()->create(['is_public' => true]);
        $recipe = Recipe::factory()->create(['is_public' => false, 'cookbook_id' => $cookbook->id]);

        $this->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('data-share-button', false)
            ->assertDontSee('data-share-private-hint', false);
    }

    public function test_a_public_recipe_without_servings_and_time_keeps_the_default_description(): void
    {
        $recipe = Recipe::factory()->create([
            'is_public' => true,
            'cookbook_id' => null,
            'servings' => null,
            'preparation_time' => null,
        ]);

        $this->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('<meta property="og:description" content="Rezepte sammeln', false)
            ->assertSee('text: \'\'', false);
    }

    public function test_a_private_recipe_shows_the_button_with_a_hint_and_no_recipe_preview(): void
    {
        Storage::fake('recipes');

        $user = User::factory()->create(['admin' => false]);
        $recipe = Recipe::factory()->create([
            'is_public' => false,
            'cookbook_id' => null,
            'author_id' => $user->author_id,
            'servings' => 2,
        ]);
        Storage::disk('recipes')->put($recipe->getKey().'/photo.jpg', 'binary');
        $recipe->photos = ['photo.jpg'];
        $recipe->save();

        $this->actingAs($user)
            ->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('data-share-button', false)
            ->assertSee('data-share-private-hint', false)
            ->assertSee(__('Private recipe: the link only works for signed-in people with access.'))
            // Neither the photo nor the servings end up in the link preview of a private recipe.
            ->assertSee('og-image.png', false)
            ->assertDontSee('<meta property="og:image" content="'.route('recipes.photo', ['recipe' => $recipe, 'filename' => 'photo.jpg']), false)
            ->assertSee('<meta property="og:description" content="Rezepte sammeln', false);
    }

    public function test_a_guest_gets_no_share_button_for_a_private_recipe(): void
    {
        $recipe = Recipe::factory()->create(['is_public' => false, 'cookbook_id' => null]);

        $this->get(route('recipes.show', $recipe))
            ->assertNotFound()
            ->assertDontSee('data-recipe-share', false);
    }

    public function test_the_index_and_season_pages_keep_the_default_link_preview(): void
    {
        $this->get(route('recipes.index'))
            ->assertOk()
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('og-image.png', false);

        $this->get(route('recipes.season'))
            ->assertOk()
            ->assertSee('og-image.png', false);
    }
}
