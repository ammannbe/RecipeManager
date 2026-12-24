<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reviewed servings change applied by recipes:apply-servings. `before`/`after` hold the
 * servings fields (servings, servings_kind, serving_type, serving_unit (missing in rows before the unit list), portions_per_batch); `batch` groups
 * one run, which `recipes:apply-servings --revert=<batch>` undoes.
 *
 * @property array{servings: int|float|null, servings_kind: string, serving_type: ?string, serving_unit?: ?string, portions_per_batch: int|float|null} $before
 * @property array{servings: int|float|null, servings_kind: string, serving_type: ?string, serving_unit?: ?string, portions_per_batch: int|float|null} $after
 */
class RecipeServingsChange extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'recipe_id',
        'batch',
        'before',
        'after',
        'reason',
        'source',
        'applied_at',
        'reverted_at',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'applied_at' => 'datetime',
        'reverted_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Recipe, $this>
     */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class)->withTrashed();
    }
}
