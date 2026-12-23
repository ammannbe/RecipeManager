<?php

namespace App\Services\RecipeImport;

use App\Enums\PhotoAiMark;
use App\Enums\ServingsKind;
use App\Rules\AgreesWithAiMark;
use App\Services\Servings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecipeJsonValidator
{
    /**
     * Decode and validate a raw JSON payload.
     *
     * @throws ValidationException
     */
    public function validate(string $json): ParsedRecipe
    {
        $decoded = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->fail(__('The file does not contain valid JSON: :error', [
                'error' => json_last_error_msg(),
            ]));
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            $this->fail(__('The JSON must contain a single recipe object, not a list.'));
        }

        /** @var array<string, mixed> $decoded */
        $validator = Validator::make($decoded, $this->rules(), $this->messages());

        if ($validator->fails()) {
            throw ValidationException::withMessages(['json' => $validator->errors()->all()]);
        }

        return ParsedRecipe::fromArray($decoded);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $ingredients = [
            '.amount' => ['nullable', 'numeric', 'min:0'],
            '.amount_max' => ['nullable', 'numeric', 'min:0'],
            '.unit' => ['nullable', 'string', 'max:'.RecipeJsonSchema::MAX_UNIT_NAME],
            '.food' => ['required', 'string', 'max:'.RecipeJsonSchema::MAX_FOOD_NAME],
            '.attributes' => ['nullable', 'array'],
            '.attributes.*' => ['string', 'max:'.RecipeJsonSchema::MAX_ATTRIBUTE_NAME],
        ];

        $rules = [
            'name' => ['required', 'string', 'max:'.RecipeJsonSchema::MAX_NAME],
            'category' => ['required', 'string', 'max:'.RecipeJsonSchema::MAX_CATEGORY_NAME],
            'author' => ['nullable', 'string', 'max:'.RecipeJsonSchema::MAX_AUTHOR_NAME],
            'cookbook' => ['nullable', 'string', 'max:'.RecipeJsonSchema::MAX_COOKBOOK_NAME],
            'servings' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'serving_type' => ['nullable', 'string', 'max:'.RecipeJsonSchema::MAX_SERVING_TYPE],
            'servings_kind' => ['nullable', Rule::enum(ServingsKind::class)],
            'portions_per_batch' => ['nullable', 'numeric', 'min:0.5', 'max:'.Servings::MAX_SERVINGS],
            'complexity' => ['required', 'string', 'in:'.implode(',', RecipeJsonSchema::complexities())],
            'preparation_time' => ['nullable', 'string', 'date_format:H:i'],
            'instructions' => ['required', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:'.RecipeJsonSchema::MAX_TAG_NAME],
            'ingredients' => ['nullable', 'array'],
            'ingredient_groups' => ['nullable', 'array'],
            'ingredient_groups.*.name' => ['required', 'string', 'max:'.RecipeJsonSchema::MAX_GROUP_NAME],
            'ingredient_groups.*.ingredients' => ['required', 'array', 'min:1'],
            'photos' => ['nullable', 'array', 'max:'.RecipeJsonSchema::MAX_PHOTOS],
            'photos.*.filename' => ['nullable', 'string', 'max:255'],
            'photos.*.data' => ['required_without:photos.*.url', 'nullable', 'string'],
            'photos.*.url' => ['required_without:photos.*.data', 'nullable', 'url'],
            'photos.*.source' => ['nullable', 'string', 'max:255'],
            'photos.*.ai_mark' => ['nullable', Rule::enum(PhotoAiMark::class)],
            // Legacy flag: may only agree with ai_mark (a photo is never AI enhanced and generated).
            'photos.*.is_ai_generated' => ['nullable', 'boolean', new AgreesWithAiMark],
        ];

        foreach ($ingredients as $suffix => $rule) {
            $rules['ingredients.*'.$suffix] = $rule;
            $rules['ingredients.*.alternatives.*'.$suffix] = $rule;
            $rules['ingredient_groups.*.ingredients.*'.$suffix] = $rule;
            $rules['ingredient_groups.*.ingredients.*.alternatives.*'.$suffix] = $rule;
        }

        $rules['ingredients.*.alternatives'] = ['nullable', 'array'];
        $rules['ingredient_groups.*.ingredients.*.alternatives'] = ['nullable', 'array'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'complexity.in' => __('The complexity must be one of: :values.', [
                'values' => implode(', ', RecipeJsonSchema::complexities()),
            ]),
            'preparation_time.date_format' => __('The preparation time must be formatted as HH:MM.'),
        ];
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['json' => $message]);
    }
}
