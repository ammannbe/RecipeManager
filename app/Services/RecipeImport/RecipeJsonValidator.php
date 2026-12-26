<?php

namespace App\Services\RecipeImport;

use App\Enums\PhotoAiMark;
use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Rules\AgreesWithAiMark;
use App\Services\RecipeTimes;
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
        $validator->after(fn (\Illuminate\Validation\Validator $validator) => $this->checkServingUnit($validator, $decoded));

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
            'serving_unit' => ['nullable', 'string', Rule::enum(ServingUnit::class)],
            'serving_type' => ['nullable', 'string', 'max:'.RecipeJsonSchema::MAX_SERVING_TYPE],
            'servings_kind' => ['nullable', Rule::enum(ServingsKind::class)],
            'portions_per_batch' => ['nullable', 'numeric', 'min:0.5', 'max:'.Servings::MAX_SERVINGS],
            'complexity' => ['required', 'string', 'in:'.implode(',', RecipeJsonSchema::complexities())],
            'preparation_time' => ['nullable', 'string', 'date_format:H:i'],
            'prep_minutes' => ['nullable', 'integer', 'min:0', 'max:'.RecipeTimes::MAX_MINUTES],
            'cook_minutes' => ['nullable', 'integer', 'min:0', 'max:'.RecipeTimes::MAX_MINUTES],
            'wait_minutes' => ['nullable', 'integer', 'min:0', 'max:'.RecipeTimes::MAX_MINUTES],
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
            'serving_unit.enum' => __('The serving unit must be one of: :values.', ['values' => implode(', ', ServingUnit::keys())]),
        ];
    }

    /**
     * Older JSON (exports, companion apps) may still send the unit as text (`serving_type`): only
     * exact synonyms of the fixed list are accepted, anything else is refused with the list (never
     * dropped silently). An explicit `servings_kind` must agree with the unit.
     *
     * @param  array<string, mixed>  $data
     */
    private function checkServingUnit(\Illuminate\Validation\Validator $validator, array $data): void
    {
        if ($validator->errors()->hasAny(['serving_unit', 'serving_type', 'servings_kind'])) {
            return;
        }

        $type = is_string($data['serving_type'] ?? null) ? trim($data['serving_type']) : '';
        $unit = is_string($data['serving_unit'] ?? null) && $data['serving_unit'] !== '' ? ServingUnit::tryFrom($data['serving_unit']) : null;

        if ($unit === null && $type !== '') {
            $unit = ServingUnit::fromText($type);

            if ($unit === null) {
                $suggestion = ServingUnit::fromTextLoosely($type);
                $validator->errors()->add('serving_type', $suggestion !== null
                    ? __('Unknown serving type «:type». Use "serving_unit" with one of: :values (maybe ":unit").', ['type' => $type, 'values' => implode(', ', ServingUnit::keys()), 'unit' => $suggestion[0]->value])
                    : __('Unknown serving type «:type». Use "serving_unit" with one of: :values.', ['type' => $type, 'values' => implode(', ', ServingUnit::keys())]));

                return;
            }
        }

        $kind = is_string($data['servings_kind'] ?? null) ? ServingsKind::tryFrom($data['servings_kind']) : null;
        $expected = ($unit ?? ServingUnit::Portion)->kind();

        if ($kind !== null && $kind !== $expected) {
            $validator->errors()->add('servings_kind', $unit !== null
                ? __('The servings kind ":kind" does not fit the serving unit ":unit" (:expected). Leave the kind out, it follows the unit.', ['kind' => $kind->value, 'unit' => $unit->value, 'expected' => $expected->value])
                : __('The servings kind ":kind" needs a serving unit ("serving_unit") of that kind.', ['kind' => $kind->value]));
        }
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['json' => $message]);
    }
}
