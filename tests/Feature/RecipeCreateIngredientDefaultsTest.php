<?php

namespace Tests\Feature;

use App\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Models\Author;
use App\Models\Category;
use App\Models\Food;
use App\Models\Recipe;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class RecipeCreateIngredientDefaultsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function basics(): array
    {
        return [
            'author_id' => Author::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'name' => 'Holunderbeerenlikör',
            'complexity' => 'simple',
            'instructions' => 'Mischen.',
        ];
    }

    public function test_the_create_form_starts_without_empty_ingredient_rows(): void
    {
        $this->actingAs(User::factory()->create(['admin' => true]));

        $component = Livewire::test(CreateRecipe::class);

        $this->assertSame([], $component->get('data.ungroupedIngredients'));
        $this->assertSame([], $component->get('data.ingredientGroups'));
    }

    public function test_a_recipe_with_only_ingredient_groups_can_be_created_without_removing_an_empty_row(): void
    {
        $this->actingAs(User::factory()->create(['admin' => true]));
        $food = Food::factory()->create();

        Livewire::test(CreateRecipe::class)
            ->fillForm([
                ...$this->basics(),
                'ingredientGroups' => [
                    'group' => [
                        'name' => 'Likör',
                        'topLevelIngredients' => [
                            'row' => ['amount' => 500, 'food_id' => $food->id],
                        ],
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $recipe = Recipe::query()->where('name', 'Holunderbeerenlikör')->firstOrFail();

        $this->assertSame(0, $recipe->ungroupedIngredients()->count());
        $this->assertSame(1, $recipe->ingredientGroups()->count());
    }

    public function test_a_missing_food_in_a_group_row_is_fixed_by_choosing_it(): void
    {
        $this->actingAs(User::factory()->create(['admin' => true]));
        $food = Food::factory()->create();

        $component = Livewire::test(CreateRecipe::class)
            ->fillForm([
                ...$this->basics(),
                'ingredientGroups' => [
                    'group' => [
                        'name' => 'Likör',
                        'topLevelIngredients' => [
                            'row' => ['amount' => 500, 'food_id' => null],
                        ],
                    ],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $groupKey = array_key_first($component->get('data.ingredientGroups'));
        $rowKey = array_key_first($component->get("data.ingredientGroups.{$groupKey}.topLevelIngredients"));

        $component
            ->set("data.ingredientGroups.{$groupKey}.topLevelIngredients.{$rowKey}.food_id", $food->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Recipe::class, ['name' => 'Holunderbeerenlikör']);
    }
}
