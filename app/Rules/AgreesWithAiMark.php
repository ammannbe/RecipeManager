<?php

namespace App\Rules;

use App\Enums\PhotoAiMark;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * The legacy photo flag `is_ai_generated` may only agree with the `ai_mark` next to it, so a photo is
 * never marked as AI enhanced and AI generated at once. Without `ai_mark` the flag alone decides.
 */
class AgreesWithAiMark implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $mark = PhotoAiMark::tryFrom((string) data_get($this->data, Str::beforeLast($attribute, 'is_ai_generated').'ai_mark'));
        $generated = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($mark !== null && $generated !== null && $generated !== ($mark === PhotoAiMark::Generated)) {
            $fail(__('The :attribute field must agree with ai_mark.'));
        }
    }
}
