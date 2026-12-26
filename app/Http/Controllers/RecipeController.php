<?php

namespace App\Http\Controllers;

use App\Enums\Complexity;
use App\Models\Category;
use App\Models\Cookbook;
use App\Models\Food;
use App\Models\Recipe;
use App\Models\Tag;
use App\Services\CookingSteps;
use App\Services\Document;
use App\Services\RecipeTimes;
use App\Services\Season;
use App\Services\Servings;
use App\Services\UnitConverter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RecipeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($this->scalarQuery($request, 'search'));
        $quick = $request->boolean('quick');
        $seasonal = $request->boolean('seasonal');
        $complexity = $this->scalarQuery($request, 'complexity');
        $category = (int) $this->scalarQuery($request, 'category');
        $cookbook = (int) $this->scalarQuery($request, 'cookbook');
        $selectedSort = $this->scalarQuery($request, 'sort', 'created_at_desc');

        /** @var array<int, string> $selectedTagNames */
        $selectedTagNames = Tag::query()
            ->whereIn('id', array_map('intval', (array) $request->input('tags', [])))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, int|string $id): array => [(int) $id => $name])
            ->all();
        $selectedTags = array_keys($selectedTagNames);

        $sortOptions = [
            'created_at_desc' => ['created_at', 'desc'],
            'created_at_asc' => ['created_at', 'asc'],
            'name_asc' => ['name', 'asc'],
            'name_desc' => ['name', 'desc'],
            'complexity_asc' => ['complexity', 'asc'],
            'complexity_desc' => ['complexity', 'desc'],
        ];

        $sortLabels = [
            'created_at_desc' => __('Newest first'),
            'created_at_asc' => __('Oldest first'),
            'name_asc' => __('Name A-Z'),
            'name_desc' => __('Name Z-A'),
            'complexity_asc' => __('Difficulty low-high'),
            'complexity_desc' => __('Difficulty high-low'),
        ];

        if (! array_key_exists($selectedSort, $sortOptions)) {
            $selectedSort = 'created_at_desc';
        }

        [$sortBy, $sortDirection] = $sortOptions[$selectedSort];

        $complexityValues = array_map(
            static fn (Complexity $value): string => $value->value,
            Complexity::cases(),
        );

        if (! in_array($complexity, $complexityValues, true)) {
            $complexity = '';
        }

        $recipes = Recipe::query()
            ->with(['author', 'category', 'cookbook', 'tags'])
            ->visibleTo(user())
            // For the "Seasonal" badge of the cards (Recipe::isSeasonal()).
            ->addSelect([
                'season_foods_count' => Recipe::seasonFoodsCount(Season::currentMonth()),
                'season_data_foods_count' => Recipe::seasonFoodsCount(),
            ])
            ->search(['name', 'instructions'], $search)
            ->when($quick, fn (Builder $query): Builder => $query->where('preparation_time', '<=', '00:30:00'))
            ->when($seasonal, fn (Builder $query): Builder => $query->inSeason(Season::currentMonth()))
            ->when($complexity !== '', fn (Builder $query): Builder => $query->where('complexity', $complexity))
            ->when($category > 0, fn (Builder $query): Builder => $query->where('category_id', $category))
            ->when($cookbook > 0, fn (Builder $query): Builder => $query->where('cookbook_id', $cookbook))
            ->when(
                $selectedTags !== [],
                fn (Builder $query): Builder => $query->whereHas(
                    'tags',
                    fn (Builder $tags): Builder => $tags->whereIn('tags.id', $selectedTags),
                ),
            )
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $currentPage = $recipes->currentPage();
        $lastPage = $recipes->lastPage();
        $rawPages = collect([1, $currentPage - 2, $currentPage - 1, $currentPage, $currentPage + 1, $currentPage + 2, $lastPage])
            ->filter(static fn (int $page): bool => $page >= 1 && $page <= $lastPage)
            ->unique()
            ->sort()
            ->values();

        $paginationPages = [];
        $previousPage = null;

        foreach ($rawPages as $page) {
            if ($previousPage !== null && $page - $previousPage > 1) {
                $paginationPages[] = null;
            }

            $paginationPages[] = $page;
            $previousPage = $page;
        }

        $categories = Category::query()->orderBy('name')->get();
        $cookbooks = Cookbook::query()->visibleTo(user())->orderBy('name')->get();

        // Current filters as removable chips, each linking to the same URL without it.
        $query = array_filter([
            'search' => $search,
            'quick' => $quick ? 1 : null,
            'seasonal' => $seasonal ? 1 : null,
            'complexity' => $complexity,
            'category' => $category > 0 ? $category : null,
            'cookbook' => $cookbook > 0 ? $cookbook : null,
            'sort' => $selectedSort !== 'created_at_desc' ? $selectedSort : null,
            'tags' => $selectedTags,
        ], static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        $without = static fn (string $key): string => route('recipes.index', Arr::except($query, $key));
        $activeFilters = [];

        if ($search !== '') {
            $activeFilters[] = ['key' => 'search', 'label' => '«'.$search.'»', 'url' => $without('search')];
        }

        if ($quick) {
            $activeFilters[] = ['key' => 'quick', 'label' => __('Max. 30 min'), 'url' => $without('quick')];
        }

        if ($seasonal) {
            $activeFilters[] = ['key' => 'seasonal', 'label' => __('Seasonal'), 'url' => $without('seasonal')];
        }

        if ($complexity !== '') {
            $activeFilters[] = ['key' => 'complexity', 'label' => Complexity::from($complexity)->label(), 'url' => $without('complexity')];
        }

        if ($category > 0) {
            $activeFilters[] = ['key' => 'category', 'label' => $categories->firstWhere('id', $category)->name ?? __('Category'), 'url' => $without('category')];
        }

        if ($cookbook > 0) {
            $activeFilters[] = ['key' => 'cookbook', 'label' => $cookbooks->firstWhere('id', $cookbook)->name ?? __('Cookbook'), 'url' => $without('cookbook')];
        }

        foreach ($selectedTagNames as $tagId => $tagName) {
            $activeFilters[] = [
                'key' => 'tags',
                'label' => $tagName,
                'url' => route('recipes.index', [...Arr::except($query, 'tags'), 'tags' => array_values(array_diff($selectedTags, [$tagId]))]),
            ];
        }

        if ($selectedSort !== 'created_at_desc') {
            $activeFilters[] = ['key' => 'sort', 'label' => $sortLabels[$selectedSort], 'url' => $without('sort')];
        }

        return view('recipes.index', [
            'recipes' => $recipes,
            'categories' => $categories,
            'tags' => Tag::query()->visibleTo($request->user())->orderBy('name')->get(),
            'cookbooks' => $cookbooks,
            'search' => $search,
            'quick' => $quick,
            'seasonal' => $seasonal,
            'complexity' => $complexity,
            'selectedCategory' => $category > 0 ? $category : null,
            'selectedCookbook' => $cookbook > 0 ? $cookbook : null,
            'selectedTags' => $selectedTags,
            'selectedSort' => $selectedSort,
            'sortLabels' => $sortLabels,
            'activeFilters' => $activeFilters,
            'paginationPages' => $paginationPages,
            'currentPage' => $currentPage,
        ]);
    }

    public function show(Recipe $recipe, UnitConverter $converter): View
    {
        // 404 rather than 403 so a private recipe's existence is not leaked.
        abort_unless(user()?->can('view', $recipe) ?? $recipe->isPublished(), 404);

        $this->loadForPage($recipe);

        $month = Season::currentMonth();
        $seasonFoods = $recipe->ingredients
            ->pluck('food')
            ->filter(fn (?Food $food): bool => $food?->hasSeasonData() ?? false)
            ->unique('id')
            ->sortBy('name')
            ->values();

        $shareText = $this->shareText($recipe);
        $published = $recipe->isPublished();

        return view('recipes.show', [
            'recipe' => $recipe,
            'shareUrl' => route('recipes.show', $recipe),
            'shareText' => $shareText,
            'isPublished' => $published,
            // Link previews describe the recipe only when anyone may open it; crawlers get a 404 otherwise.
            'metaDescription' => $published && $shareText !== '' ? $shareText : null,
            'metaImage' => $published ? $recipe->photos->first()?->url() : null,
            'seasonFoods' => $seasonFoods,
            'inSeasonFoods' => $seasonFoods->filter(fn (Food $food): bool => $food->inSeason($month))->values(),
            ...$this->servingsData($recipe, $converter),
        ]);
    }

    /**
     * Cooking mode: one step at a time from the stored instructions (CookingSteps, no data change),
     * timers, the ingredient checklist with the recipe page's servings and unit modes. Same
     * visibility as the recipe page (guests: published recipes only). `?servings=` starts with the
     * amount chosen on the recipe page.
     */
    public function cook(Request $request, Recipe $recipe, UnitConverter $converter): View
    {
        abort_unless(user()?->can('view', $recipe) ?? $recipe->isPublished(), 404);

        $this->loadForPage($recipe);
        $start = $request->query('servings');

        return view('recipes.cook', [
            'recipe' => $recipe,
            'steps' => CookingSteps::fromHtml((string) $recipe->instructions),
            'startServings' => is_numeric($start) && (float) $start > 0 && (float) $start <= Servings::MAX_SERVINGS && $recipe->servings
                ? round((float) $start, 2)
                : null,
            ...$this->servingsData($recipe, $converter),
        ]);
    }

    private function loadForPage(Recipe $recipe): void
    {
        $recipe->load([
            'author',
            'category',
            'cookbook',
            'tags',
            'ingredients',
            'ingredients.ingredientGroup',
            'ingredients.food.unitWeights',
            'ingredients.unit',
            'ingredients.ingredientAttributes',
            'ingredients.ingredients.food.unitWeights',
            'ingredients.ingredients.unit',
            'ingredients.ingredients.ingredientAttributes',
            'ingredientGroups',
        ]);
    }

    /**
     * The servings stepper and unit modes of the recipe page (`recipeServings` in app.js).
     *
     * @return array{unitModes: list<string>, cupSystems: array<string, mixed>, servings: array<string, mixed>}
     */
    private function servingsData(Recipe $recipe, UnitConverter $converter): array
    {
        $cupSystems = $converter->cupSystems();

        return [
            // The mode choice only when a mode changes something (alternatives are in ingredients too).
            'unitModes' => $converter->pageModes($recipe->ingredients, $cupSystems),
            'cupSystems' => $cupSystems,
            'servings' => [
                'initial' => $recipe->servings,
                'batch' => $recipe->isBatch(),
                // Pieces, jars, litres … one batch makes: stepped as a multiple of the recipe (×½, ×2 …).
                'yield' => $recipe->isYield(),
                // Singular and plural of the unit (the selected unit, the legacy text or «Portion(en)»).
                'units' => [
                    Servings::unitLabelFor($recipe, 1),
                    Servings::unitLabelFor($recipe, 2),
                ],
                'perUnit' => $recipe->isBatch() ? $recipe->portions_per_batch : null,
                'portions' => [trans_choice('serving|servings', 1), trans_choice('serving|servings', 2)],
            ],
        ];
    }

    /**
     * Seasonal calendar: foods in season in a month and visible recipes using most of them.
     */
    public function season(Request $request): View
    {
        $month = Season::month($request->query('month'));

        $foods = Food::query()
            ->visibleTo(user())
            ->where(fn (Builder $query): Builder => $query->whereNotNull('season_months')->orWhereNotNull('storage_months'))
            ->orderBy('name')
            ->get();

        // Fresh in the month first, then from storage, then the rest; by name within (stable sort).
        $rank = fn (Food $food): int => $food->inSeason($month) ? 0 : (in_array($month, $food->storage_months ?? [], true) ? 1 : 2);

        return view('recipes.season', [
            'month' => $month,
            'months' => Season::monthNames(),
            'foods' => $foods->sortBy($rank)->values(),
            'freshCount' => $foods->filter(fn (Food $food): bool => $food->inSeason($month))->count(),
        ]);
    }

    /**
     * Serves a photo from the private disk, guarded by the same rule as the recipe itself.
     */
    public function photo(Recipe $recipe, string $filename): BinaryFileResponse
    {
        abort_unless(user()?->can('view', $recipe) ?? $recipe->isPublished(), 404);

        // Only filenames the recipe actually stores; blocks traversal and guessing.
        $document = $recipe->photos->first(
            fn (Document $photo): bool => $photo->name() === $filename
        );

        abort_if($document === null, 404);

        return $document->response() ?? abort(404);
    }

    /**
     * Short plain text for sharing and link previews: servings and preparation time, if set.
     */
    private function shareText(Recipe $recipe): string
    {
        $parts = [];

        $servings = Servings::label($recipe);

        if ($servings !== null) {
            $parts[] = $servings;
        }

        $total = RecipeTimes::format(RecipeTimes::totalMinutes($recipe));

        if ($total !== null) {
            $parts[] = $total;
        }

        return implode(' · ', $parts);
    }

    /**
     * A query value as string; arrays (e.g. `?search[]=x` from bots or broken links) count as missing
     * instead of failing with "Array to string conversion".
     */
    private function scalarQuery(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }
}
