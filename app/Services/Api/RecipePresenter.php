<?php

namespace App\Services\Api;

use App\Enums\ServingsKind;
use App\Models\Ingredient;
use App\Models\IngredientGroup;
use App\Models\Recipe;
use App\Services\RecipeTimes;
use App\Services\Servings;
use App\Services\UnitConverter;
use Illuminate\Support\Number;

/**
 * Turns recipes into the arrays of the companion app API. Ingredient order, scaling and
 * text follow the recipe page (recipes/show.blade.php and recipeServings in app.js).
 * Photos are deliberately never exposed.
 */
class RecipePresenter
{
    public function __construct(private UnitConverter $converter) {}

    /**
     * @param  array<int, int>  $foodIds  all distinct foods of the recipe
     * @param  array<int, int>  $matchedFoodIds
     * @return array<string, mixed>
     */
    public function summary(Recipe $recipe, array $foodIds, array $matchedFoodIds): array
    {
        return [
            'id' => $recipe->id,
            'name' => $recipe->name,
            'url' => route('recipes.show', $recipe),
            'servings' => $this->number($recipe->servings),
            'serving_type' => Servings::typeText($recipe),
            ...$this->servingsMeta($recipe),
            'preparation_time' => $recipe->preparation_time?->format('H:i'),
            ...$this->timesMeta($recipe),
            'matched_food_ids' => $matchedFoodIds,
            'food_ids' => $foodIds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Recipe $recipe, ?float $servings, string $locale): array
    {
        $relations = ['food.unitWeights', 'unit', 'ingredientAttributes', 'ingredients.food.unitWeights', 'ingredients.unit', 'ingredients.ingredientAttributes'];

        $recipe->load([
            ...array_map(fn (string $relation): string => 'ungroupedIngredients.'.$relation, $relations),
            ...array_map(fn (string $relation): string => 'ingredientGroups.topLevelIngredients.'.$relation, $relations),
        ]);

        $originalServings = $recipe->servings !== null && $recipe->servings > 0 ? $recipe->servings : null;

        // Like the recipe page: only recipes with servings can be scaled.
        $multiplier = $originalServings !== null && $servings !== null ? $servings / $originalServings : 1.0;

        $ingredients = [];

        foreach ($recipe->ungroupedIngredients as $ingredient) {
            $ingredients[] = $this->ingredient($ingredient, null, $multiplier, $locale);
        }

        foreach ($recipe->ingredientGroups as $group) {
            foreach ($group->topLevelIngredients as $ingredient) {
                $ingredients[] = $this->ingredient($ingredient, $group, $multiplier, $locale);
            }
        }

        return [
            'id' => $recipe->id,
            'name' => $recipe->name,
            'url' => route('recipes.show', $recipe),
            'servings' => $this->number($originalServings !== null ? ($servings ?? $originalServings) : null),
            'original_servings' => $this->number($originalServings),
            'serving_type' => Servings::typeText($recipe),
            ...$this->servingsMeta($recipe),
            ...$this->timesMeta($recipe),
            'ingredients' => $ingredients,
        ];
    }

    /**
     * Additive time fields (see AGENTS.md "Times"): active preparation, active cooking and waiting
     * time in minutes (null when not set) and `total_minutes` (the total `preparation_time`, or the
     * sum of the parts, also above 24 hours; null without any time).
     *
     * @return array{prep_minutes: ?int, cook_minutes: ?int, wait_minutes: ?int, total_minutes: ?int}
     */
    public function timesMeta(Recipe $recipe): array
    {
        return [
            'prep_minutes' => $recipe->prep_minutes,
            'cook_minutes' => $recipe->cook_minutes,
            'wait_minutes' => $recipe->wait_minutes,
            'total_minutes' => RecipeTimes::totalMinutes($recipe),
        ];
    }

    /**
     * Additive servings fields (see AGENTS.md "Servings"): `servings_unit` (= serving_type: the
     * unit's label or the legacy text), `servings_unit_key` (ServingUnit key, null while a legacy
     * recipe has none; list in /api/vocabulary `serving_units`),
     * `servings_kind` (portions|batch|yield; `yield` = pieces, jars, litres … one batch makes, never
     * scaled by persons) and `portions_per_batch` (portions one batch unit feeds).
     *
     * @return array{servings_unit: ?string, servings_unit_key: ?string, servings_kind: string, portions_per_batch: int|float|null}
     */
    public function servingsMeta(Recipe $recipe): array
    {
        return [
            'servings_unit' => Servings::typeText($recipe),
            'servings_unit_key' => $recipe->serving_unit?->value,
            'servings_kind' => ($recipe->servings_kind ?? ServingsKind::Portions)->value,
            'portions_per_batch' => $this->number($recipe->portions_per_batch),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ingredient(Ingredient $ingredient, ?IngredientGroup $group, float $multiplier, string $locale, bool $withAlternatives = true): array
    {
        $amount = $ingredient->amount !== null ? round((float) $ingredient->amount * $multiplier, 2) : null;
        $amountMax = $ingredient->amount_max !== null ? round((float) $ingredient->amount_max * $multiplier, 2) : null;
        $unit = $ingredient->unit?->getMatchingName($amountMax ?? $amount);
        $food = (string) $ingredient->food?->name;

        $amountText = implode(' - ', array_map(
            fn (float $value): string => (string) Number::format($value, maxPrecision: 2, locale: $locale),
            array_filter([$amount, $amountMax], fn (?float $value): bool => $value !== null),
        ));

        $text = implode(' ', array_filter([$amountText, $unit, $food], fn (?string $part): bool => $part !== null && $part !== ''));

        $attributes = $ingredient->ingredientAttributes->pluck('name')->implode(', ');

        if ($attributes !== '') {
            $text .= ' ('.$attributes.')';
        }

        $data = [
            'amount' => $this->number($amount),
            'amount_max' => $this->number($amountMax),
            'unit' => $unit,
            'food_id' => $ingredient->food_id,
            'food' => $food,
            'group' => $group?->name,
            'text' => $text,
            'converted' => $this->converted($ingredient, $amount, $amountMax),
        ];

        if ($withAlternatives) {
            // "or" alternatives (sub-ingredients via ingredient_id), shown indented on the recipe page.
            $data['alternatives'] = $ingredient->ingredients
                ->map(fn (Ingredient $alternative): array => $this->ingredient($alternative, $group, $multiplier, $locale, false))
                ->values()
                ->all();
        }

        return $data;
    }

    /**
     * The amount in the food's measure (g/kg or ml/dl/l, like the recipe page's "Convert"),
     * null without amount or conversion data.
     *
     * @return array{amount: int|float|null, amount_max: int|float|null, unit: string}|null
     */
    private function converted(Ingredient $ingredient, ?float $amount, ?float $amountMax): ?array
    {
        $conversion = $this->converter->factor($ingredient);

        if ($conversion === null || ($amount === null && $amountMax === null)) {
            return null;
        }

        $display = UnitConverter::display(
            $conversion['measure'],
            $amount !== null ? $amount * $conversion['factor'] : null,
            $amountMax !== null ? $amountMax * $conversion['factor'] : null,
        );

        return [
            'amount' => $this->number($display['amount']),
            'amount_max' => $this->number($display['amount_max']),
            'unit' => $display['unit'],
        ];
    }

    /**
     * Whole numbers as int, so 4.0 is rendered as 4 in JSON.
     */
    private function number(?float $value): int|float|null
    {
        if ($value === null) {
            return null;
        }

        return floor($value) === $value ? (int) $value : $value;
    }
}
