<?php

namespace App\Services\RecipeImport;

use App\Enums\PhotoAiMark;
use App\Enums\ServingsKind;
use App\Enums\ServingUnit;

class ParsedRecipe
{
    /**
     * @param  array<int, string>  $tags
     * @param  array<int, ParsedIngredient>  $ingredients
     * @param  array<int, ParsedGroup>  $groups
     * @param  array<int, array{filename: string, data: ?string, url: ?string, source: ?string, ai_mark: PhotoAiMark}>  $photos
     */
    public function __construct(
        public readonly string $name,
        public readonly string $category,
        public readonly ?string $author,
        public readonly ?string $cookbook,
        public readonly ?int $servings,
        public readonly ?string $servingType,
        public readonly string $complexity,
        public readonly ?string $preparationTime,
        public readonly string $instructions,
        public readonly array $tags,
        public readonly array $ingredients,
        public readonly array $groups,
        public readonly array $photos,
        // Optional (exports): null = by the serving type (Servings::kindForType()).
        public readonly ?ServingsKind $servingsKind = null,
        public readonly ?float $portionsPerBatch = null,
        // The key, otherwise an exact synonym of the older serving_type text (the validator refuses others).
        public readonly ?ServingUnit $servingUnit = null,
        // Active preparation, active cooking and waiting time in minutes (preparationTime is the total).
        public readonly ?int $prepMinutes = null,
        public readonly ?int $cookMinutes = null,
        public readonly ?int $waitMinutes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $ingredients = [];

        foreach (self::wrap($data['ingredients'] ?? []) as $ingredient) {
            if (is_array($ingredient)) {
                $ingredients[] = ParsedIngredient::fromArray($ingredient);
            }
        }

        $groups = [];

        foreach (self::wrap($data['ingredient_groups'] ?? []) as $group) {
            if (is_array($group)) {
                $groups[] = ParsedGroup::fromArray($group);
            }
        }

        $tags = [];

        foreach (self::wrap($data['tags'] ?? []) as $tag) {
            if (is_string($tag) && trim($tag) !== '') {
                $tags[] = trim($tag);
            }
        }

        $photos = [];

        foreach (self::wrap($data['photos'] ?? []) as $photo) {
            if (is_array($photo) && (is_string($photo['data'] ?? null) || is_string($photo['url'] ?? null))) {
                $photos[] = [
                    'filename' => trim((string) ($photo['filename'] ?? '')),
                    'data' => is_string($photo['data'] ?? null) ? $photo['data'] : null,
                    'url' => is_string($photo['url'] ?? null) ? $photo['url'] : null,
                    'source' => self::string($photo['source'] ?? null),
                    'ai_mark' => PhotoAiMark::fromArray($photo),
                ];
            }
        }

        return new self(
            name: trim((string) ($data['name'] ?? '')),
            category: trim((string) ($data['category'] ?? '')),
            author: self::string($data['author'] ?? null),
            cookbook: self::string($data['cookbook'] ?? null),
            servings: is_numeric($data['servings'] ?? null) ? (int) round((float) $data['servings']) : null,
            servingType: self::string($data['serving_type'] ?? null),
            complexity: trim((string) ($data['complexity'] ?? '')),
            preparationTime: self::string($data['preparation_time'] ?? null),
            instructions: trim((string) ($data['instructions'] ?? '')),
            tags: array_values(array_unique($tags)),
            ingredients: $ingredients,
            groups: $groups,
            photos: $photos,
            servingsKind: is_string($data['servings_kind'] ?? null) ? ServingsKind::tryFrom($data['servings_kind']) : null,
            portionsPerBatch: is_numeric($data['portions_per_batch'] ?? null) && (float) $data['portions_per_batch'] > 0 ? round((float) $data['portions_per_batch'], 1) : null,
            servingUnit: (is_string($data['serving_unit'] ?? null) ? ServingUnit::tryFrom($data['serving_unit']) : null)
                ?? ServingUnit::fromText(self::string($data['serving_type'] ?? null)),
            prepMinutes: self::minutes($data['prep_minutes'] ?? null),
            cookMinutes: self::minutes($data['cook_minutes'] ?? null),
            waitMinutes: self::minutes($data['wait_minutes'] ?? null),
        );
    }

    /**
     * The same recipe under another name, e.g. the one edited in the import wizard.
     */
    public function withName(string $name): self
    {
        return new self(
            name: trim($name),
            category: $this->category,
            author: $this->author,
            cookbook: $this->cookbook,
            servings: $this->servings,
            servingType: $this->servingType,
            complexity: $this->complexity,
            preparationTime: $this->preparationTime,
            instructions: $this->instructions,
            tags: $this->tags,
            ingredients: $this->ingredients,
            groups: $this->groups,
            photos: $this->photos,
            servingsKind: $this->servingsKind,
            portionsPerBatch: $this->portionsPerBatch,
            servingUnit: $this->servingUnit,
            prepMinutes: $this->prepMinutes,
            cookMinutes: $this->cookMinutes,
            waitMinutes: $this->waitMinutes,
        );
    }

    /**
     * Every ingredient of the recipe, grouped or not, including alternatives.
     *
     * @return array<int, ParsedIngredient>
     */
    public function allIngredients(): array
    {
        $all = [];

        foreach ($this->ingredients as $ingredient) {
            $all[] = $ingredient;
            $all = array_merge($all, $ingredient->alternatives);
        }

        foreach ($this->groups as $group) {
            foreach ($group->ingredients as $ingredient) {
                $all[] = $ingredient;
                $all = array_merge($all, $ingredient->alternatives);
            }
        }

        return $all;
    }

    private static function minutes(mixed $value): ?int
    {
        return is_numeric($value) && (float) $value >= 0 ? (int) round((float) $value) : null;
    }

    private static function string(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return trim($value) === '' ? null : trim($value);
    }

    /**
     * @return array<int, mixed>
     */
    private static function wrap(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
