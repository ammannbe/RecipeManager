<?php

namespace App\Models;

use App\Casts\AsDocuments;
use App\Enums\Complexity;
use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Services\RecipeTimes;
use App\Services\Servings;
use App\Traits\Searchable;
use Database\Factories\RecipeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Recipe extends Model
{
    /** @use HasFactory<RecipeFactory> */
    use HasFactory;

    use Searchable;
    use SoftDeletes;

    protected $fillable = [
        'author_id',
        'cookbook_id',
        'category_id',
        'name',
        'source',
        'is_public',
        'servings',
        'serving_type',
        'serving_unit',
        'servings_kind',
        'portions_per_batch',
        'complexity',
        'instructions',
        'preparation_time',
        'prep_minutes',
        'cook_minutes',
        'wait_minutes',
        'photos',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'servings' => 'float',
        'serving_unit' => ServingUnit::class,
        'servings_kind' => ServingsKind::class,
        'portions_per_batch' => 'float',
        'servings_checked_at' => 'datetime',
        'complexity' => Complexity::class,
        'preparation_time' => 'datetime:H:i',
        'prep_minutes' => 'integer',
        'cook_minutes' => 'integer',
        'wait_minutes' => 'integer',
        'photos' => AsDocuments::class.':recipes',
    ];

    protected $attributes = [
        'servings_kind' => 'portions',
    ];

    /**
     * Servings fields whose change clears the confirmation (servings_checked_at).
     */
    public const SERVINGS_FIELDS = ['servings', 'serving_type', 'serving_unit', 'servings_kind', 'portions_per_batch'];

    protected static function booted(): void
    {
        // A confirmation covers the values that were confirmed (saveQuietly() skips this on purpose).
        static::saving(function (Recipe $recipe): void {
            // The kind always follows the unit (no inconsistent combination, whatever the source).
            if ($recipe->serving_unit !== null) {
                $recipe->servings_kind = $recipe->serving_unit->kind();
            }

            // The total defaults to the sum of the parts (only up to 23:59, the time column's limit)
            // and follows them while it still is that sum; a total set by hand stays.
            $sum = RecipeTimes::partsSum($recipe);
            $total = RecipeTimes::minutesFromTime($recipe->preparation_time);
            $previousSum = RecipeTimes::sum(...array_map(fn (string $field): ?int => $recipe->getOriginal($field), RecipeTimes::FIELDS));

            if ($sum !== null && ($total === null || ($recipe->exists && $recipe->isDirty(RecipeTimes::FIELDS) && ! $recipe->isDirty('preparation_time') && $total === $previousSum))) {
                // «HH:MM» goes through the datetime cast like the import's value.
                $recipe->setAttribute('preparation_time', RecipeTimes::toTime($sum));
            }

            if ($recipe->exists && $recipe->isDirty(self::SERVINGS_FIELDS) && ! $recipe->isDirty('servings_checked_at')) {
                $recipe->servings_checked_at = null;
            }
        });
    }

    public function isBatch(): bool
    {
        return $this->servings_kind === ServingsKind::Batch;
    }

    /**
     * Pieces, jars, bars, litres … one batch makes: never scaled by the number of persons.
     */
    public function isYield(): bool
    {
        return $this->servings_kind === ServingsKind::Yield;
    }

    /**
     * Recipes whose servings need a human look (the «Check servings» filter): no servings,
     * portions recipes with 1 or less, 20 or more (not for yields), or a kind that does not fit
     * the legacy serving type (only without a unit: a unit sets the kind); never once confirmed (servings_checked_at, cleared when the servings
     * change). Mirrors Servings::needsReview() (Servings::REVIEW_REASONS).
     *
     * @param  Builder<$this>  $query
     */
    public function scopeNeedsServingsReview(Builder $query): void
    {
        $portions = ServingsKind::Portions->value;
        $batch = ServingsKind::Batch->value;
        $yield = ServingsKind::Yield->value;

        $query->whereNull('recipes.servings_checked_at');

        $query->where(function (Builder $query) use ($portions, $batch, $yield): void {
            $query->whereNull('recipes.servings')
                ->orWhere('recipes.servings', '<=', 0)
                ->orWhere(fn (Builder $query) => $query->where('recipes.servings_kind', $portions)->where('recipes.servings', '<=', Servings::MIN_PORTIONS))
                ->orWhere(fn (Builder $query) => $query->where('recipes.servings_kind', '!=', $yield)->where('recipes.servings', '>=', Servings::LARGE_SERVINGS))
                ->orWhere(fn (Builder $query) => $query->whereNull('recipes.serving_unit')->where('recipes.servings_kind', $portions)->whereRaw('recipes.serving_type regexp ?', ['(?i)'.Servings::BATCH_PATTERN]))
                ->orWhere(fn (Builder $query) => $query->whereNull('recipes.serving_unit')->where('recipes.servings_kind', $batch)->where(
                    fn (Builder $query) => $query->whereNull('recipes.serving_type')
                        ->orWhere('recipes.serving_type', '')
                        ->orWhereRaw('recipes.serving_type regexp ?', ['(?i)'.Servings::PORTION_PATTERN]),
                ))
                ->orWhere(fn (Builder $query) => $query->whereNull('recipes.serving_unit')->where('recipes.servings_kind', $yield)->where(
                    fn (Builder $query) => $query->whereNull('recipes.serving_type')
                        ->orWhere('recipes.serving_type', '')
                        ->orWhereRaw('recipes.serving_type regexp ?', ['(?i)'.Servings::PERSONS_PATTERN]),
                ));
        });
    }

    /**
     * Visible to everyone, either on its own or through a published cookbook.
     * The record-level counterpart of the is_public half of scopeVisibleTo().
     */
    public function isPublished(): bool
    {
        return $this->is_public || (bool) $this->cookbook?->is_public;
    }

    /**
     * The single source of truth for who may see a recipe. RecipePolicy::view()
     * and isPublished() mirror this for individual records.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->isAdmin()) {
            return;
        }

        $query->where(function (Builder $query) use ($user): void {
            $query->where('recipes.is_public', true)
                ->orWhereHas('cookbook', fn (Builder $cookbook) => $cookbook->where('is_public', true));

            if ($user?->author_id) {
                $query->orWhere('recipes.author_id', $user->author_id);
            }

            if ($user !== null) {
                // Shared personally or with one of the user's households.
                $query->orWhereHas(
                    'cookbook',
                    fn (Builder $cookbook) => $cookbook->sharedWith($user, ['can_read', 'can_admin']),
                );
            }
        });
    }

    /**
     * Seasonal: at least one food is in season (fresh) and at least half of the foods with
     * season data are. Foods without season data (salt, flour …) are ignored.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeInSeason(Builder $query, int $month): void
    {
        $inSeason = 'count(distinct case when json_contains(foods.season_months, ?) then foods.id end)';

        $query->whereIn(
            'recipes.id',
            Ingredient::query()
                ->select('ingredients.recipe_id')
                ->join('foods', 'foods.id', '=', 'ingredients.food_id')
                ->whereNull('foods.deleted_at')
                ->whereNotNull('foods.season_months')
                ->groupBy('ingredients.recipe_id')
                ->havingRaw($inSeason.' >= 1', [(string) $month])
                ->havingRaw('2 * '.$inSeason.' >= count(distinct foods.id)', [(string) $month]),
        );
    }

    /**
     * Same rule as scopeInSeason(), from the counts selected with seasonFoodsCount()
     * (`season_foods_count` for the month, `season_data_foods_count`); false if not selected.
     */
    public function isSeasonal(): bool
    {
        $inSeason = (int) ($this->getAttribute('season_foods_count') ?? 0);
        $withData = (int) ($this->getAttribute('season_data_foods_count') ?? 0);

        return $inSeason >= 1 && 2 * $inSeason >= $withData;
    }

    /**
     * Correlated subquery (outer table recipes): distinct foods of the recipe with season data,
     * or only those in season in the given month. Alternatives count like their parents.
     *
     * @return Builder<Ingredient>
     */
    public static function seasonFoodsCount(?int $month = null): Builder
    {
        return Ingredient::query()
            ->selectRaw('count(distinct foods.id)')
            ->join('foods', 'foods.id', '=', 'ingredients.food_id')
            ->whereColumn('ingredients.recipe_id', 'recipes.id')
            ->whereNull('foods.deleted_at')
            ->whereNotNull('foods.season_months')
            ->when(
                $month !== null,
                fn (Builder $query): Builder => $query->whereRaw('json_contains(foods.season_months, ?)', [(string) $month]),
            );
    }

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Cookbook, $this>
     */
    public function cookbook(): BelongsTo
    {
        return $this->belongsTo(Cookbook::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * Unfiltered on purpose: the delete cascade has to reach alternatives too.
     *
     * @return HasMany<Ingredient, $this>
     */
    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class)->orderBy('position');
    }

    /**
     * Top-level ingredients without a group; alternatives hang off their parent instead.
     *
     * @return HasMany<Ingredient, $this>
     */
    public function ungroupedIngredients(): HasMany
    {
        return $this->hasMany(Ingredient::class)
            ->whereNull('ingredient_group_id')
            ->whereNull('ingredient_id')
            ->orderBy('position');
    }

    /**
     * @return HasMany<IngredientGroup, $this>
     */
    public function ingredientGroups(): HasMany
    {
        return $this->hasMany(IngredientGroup::class)->orderBy('position');
    }
}
