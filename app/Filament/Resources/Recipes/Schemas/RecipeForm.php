<?php

namespace App\Filament\Resources\Recipes\Schemas;

use App\Ai\AiException;
use App\Ai\RecipeAssistant;
use App\Enums\Complexity;
use App\Enums\PhotoAiMark;
use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Filament\Resources\Recipes\RecipeResource;
use App\Models\Author;
use App\Models\Category;
use App\Models\Cookbook;
use App\Models\Food;
use App\Models\Ingredient;
use App\Models\IngredientAttribute;
use App\Models\IngredientGroup;
use App\Models\Recipe;
use App\Models\Tag;
use App\Models\Unit;
use App\Services\Document;
use App\Services\RecipeImport\RecipeJsonSchema;
use App\Services\RecipeTimes;
use App\Services\Servings;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class RecipeForm
{
    /**
     * The kind follows the selected unit; a recipe without one yet (legacy text) keeps its kind.
     */
    private static function kind(Get $get, ?Recipe $record): ServingsKind
    {
        return ServingUnit::fromState($get('serving_unit'))?->kind()
            ?? $record->servings_kind
            ?? ServingsKind::Portions;
    }

    /**
     * What the selected unit means for scaling, plus the legacy text of a recipe without a unit
     * (kept until the backfill) with the unit it would map to.
     */
    private static function unitHelp(Get $get, ?Recipe $record): string
    {
        $help = match (self::kind($get, $record)) {
            ServingsKind::Batch => __('Whole units: scaled in whole units only (1, 2, 3 …).'),
            ServingsKind::Yield => __('Yield: what one batch makes, never scaled by persons, only as a multiple of the recipe.'),
            ServingsKind::Portions => __('Portions: scaled by the number of persons.'),
        };

        $legacy = $record !== null && $record->serving_unit === null ? trim((string) $record->serving_type) : '';

        if ($legacy === '') {
            return $help;
        }

        $proposal = ServingUnit::fromTextLoosely($legacy);

        return $help.' '.($proposal !== null
            ? __('Previously: «:text» (suggestion: :unit).', ['text' => $legacy, 'unit' => $proposal[0]->optionLabel()])
            : __('Previously: «:text» (no matching unit, please choose).', ['text' => $legacy]));
    }

    /**
     * Active preparation, active cooking and waiting time in minutes. While the total is empty or
     * still the sum of the parts it follows them (Recipe::booted() does the same on save).
     *
     * @return list<TextInput>
     */
    private static function timeFields(): array
    {
        $labels = [
            'prep_minutes' => [__('Prep time'), __('Active preparation: washing, cutting, mixing.')],
            'cook_minutes' => [__('Cooking'), __('Active cooking or baking at the stove.')],
            'wait_minutes' => [__('Waiting time'), __('Rest, bake unattended, chill, marinate.')],
        ];

        return array_map(fn (string $field): TextInput => TextInput::make($field)
            ->label($labels[$field][0])
            ->helperText(fn (?string $state): string => trim($labels[$field][1].' '.(is_numeric($state) && (int) $state >= 60 ? '= '.RecipeTimes::format((int) $state) : '')))
            ->numeric()
            ->integer()
            ->minValue(0)
            ->maxValue(RecipeTimes::MAX_MINUTES)
            ->suffix(__('min'))
            ->nullable()
            ->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set, mixed $old, mixed $state) use ($field): void {
                $parts = fn (array $values): ?int => RecipeTimes::sum(...array_map(fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null, $values));
                $current = [];

                foreach (RecipeTimes::FIELDS as $name) {
                    $current[$name] = $name === $field ? $state : $get($name);
                }

                $previous = $parts([...$current, $field => $old]);
                $total = RecipeTimes::minutesFromTime($get('preparation_time'));

                if ($total === null || $total === $previous) {
                    $set('preparation_time', RecipeTimes::toTime($parts($current)));
                }
            }), RecipeTimes::FIELDS);
    }

    private static function totalHelp(Get $get): string
    {
        $sum = RecipeTimes::sum(...array_map(fn (string $field): ?int => is_numeric($get($field)) ? (int) $get($field) : null, RecipeTimes::FIELDS));
        $help = __('Empty: the sum of preparation, cooking and waiting time. Change it when phases overlap.');

        if ($sum !== null && $sum > RecipeTimes::MAX_STORED_TOTAL) {
            return $help.' '.__('The parts add up to :total; a total above 23:59 is shown from the parts.', ['total' => RecipeTimes::format($sum)]);
        }

        return $help;
    }

    /**
     * The fields describing a single ingredient row.
     *
     * @param  bool  $withAttributeRelationship  False inside the alternatives modal, which
     *                                           is detached from any ingredient record.
     * @return array<int, Field>
     */
    private static function ingredientBaseFields(bool $withAttributeRelationship = true): array
    {
        return [
            TextInput::make('amount')
                ->label(__('Amount'))
                ->numeric()
                ->step(0.01)
                ->nullable(),
            TextInput::make('amount_max')
                ->label(__('Amount max'))
                ->numeric()
                ->step(0.01)
                ->nullable(),
            Select::make('unit_id')
                ->label(__('Unit'))
                ->searchable()
                ->preload()
                ->nullable()
                ->options(fn (mixed $state): array => self::lookupOptions(Unit::class, $state)),
            Select::make('food_id')
                ->label(__('Food'))
                ->required()
                ->searchable()
                ->preload()
                ->options(fn (mixed $state): array => self::lookupOptions(Food::class, $state)),
            Select::make('ingredientAttributes')
                ->label(__('Attributes'))
                ->when(
                    $withAttributeRelationship,
                    fn (Select $select): Select => $select->relationship('ingredientAttributes', 'name'),
                )
                ->multiple()
                ->searchable()
                ->preload()
                ->options(fn (mixed $state): array => self::lookupOptions(IngredientAttribute::class, $state)),
        ];
    }

    /**
     * @return array<int, Field>
     */
    private static function ingredientFields(): array
    {
        return [
            ...self::ingredientBaseFields(),
            // Carries the alternatives edited in the modal until the form is saved.
            // A table repeater gives every other component its own cell, so this has
            // to be a Hidden field, which it renders without consuming a column.
            Hidden::make('alternatives')
                ->dehydrated(false)
                ->afterStateHydrated(function (Hidden $component, ?Ingredient $record): void {
                    $component->state(self::alternativesOf($record));
                })
                ->saveRelationshipsUsing(function (Hidden $component, ?Ingredient $record): void {
                    if ($record === null) {
                        return;
                    }

                    $state = $component->getState();

                    if (! is_array($state)) {
                        return;
                    }

                    self::syncAlternatives($record, $state);
                }),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function alternativesOf(?Ingredient $ingredient): array
    {
        return $ingredient
            ?->ingredients()
            ->with('ingredientAttributes')
            ->get()
            ->map(fn (Ingredient $alternative): array => [
                'id' => $alternative->id,
                'amount' => $alternative->amount,
                'amount_max' => $alternative->amount_max,
                'unit_id' => $alternative->unit_id,
                'food_id' => $alternative->food_id,
                'ingredientAttributes' => $alternative->ingredientAttributes->pluck('id')->all(),
            ])
            ->all() ?? [];
    }

    /**
     * @return array<int, TableColumn>
     */
    private static function ingredientTableColumns(): array
    {
        return [
            TableColumn::make(__('Amount'))->width('6rem'),
            TableColumn::make(__('Amount max'))->width('6rem'),
            TableColumn::make(__('Unit'))->width('12rem'),
            TableColumn::make(__('Food'))->width('16rem'),
            TableColumn::make(__('Attributes'))->width('16rem'),
        ];
    }

    /**
     * Edits an ingredient's alternatives in a modal, because a nested repeater cannot
     * live inside a table repeater's cell. The modal only writes to the hidden
     * `alternatives` field, so nothing is persisted until the form is saved.
     */
    private static function alternativesAction(): Action
    {
        return Action::make('alternatives')
            ->label(__('Alternatives'))
            ->icon(Heroicon::OutlinedSwatch)
            ->modalHeading(__('Alternatives'))
            ->modalSubmitActionLabel(__('Apply'))
            ->modalWidth(Width::FiveExtraLarge)
            ->badge(function (Repeater $component, array $arguments): ?string {
                $count = count(self::pendingAlternatives($component, $arguments));

                return $count > 0 ? (string) $count : null;
            })
            ->fillForm(fn (Repeater $component, array $arguments): array => [
                'alternatives' => self::pendingAlternatives($component, $arguments),
            ])
            ->schema([
                Repeater::make('alternatives')
                    ->hiddenLabel()
                    ->addActionLabel(__('Add alternative'))
                    ->reorderable()
                    ->table(self::ingredientTableColumns())
                    ->schema([
                        ...self::ingredientBaseFields(withAttributeRelationship: false),
                        Hidden::make('id'),
                    ])
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, Repeater $component, array $arguments): void {
                $itemKey = $arguments['item'] ?? null;

                if (! is_string($itemKey)) {
                    return;
                }

                self::alternativesField($component, $itemKey)
                    ?->state(array_values($data['alternatives'] ?? []));
            });
    }

    /**
     * The hidden field holding a row's pending alternatives.
     */
    private static function alternativesField(Repeater $component, string $itemKey): ?Hidden
    {
        $field = $component->getChildSchema($itemKey)
            ?->getComponent(fn (Component $child): bool => $child instanceof Hidden
                && $child->getName() === 'alternatives');

        return $field instanceof Hidden ? $field : null;
    }

    /**
     * The alternatives currently held in the row's form state, which may differ from
     * the database until the form is saved.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, array<string, mixed>>
     */
    private static function pendingAlternatives(Repeater $component, array $arguments): array
    {
        $itemKey = $arguments['item'] ?? null;

        if (! is_string($itemKey)) {
            return [];
        }

        // Read the field itself: getRawItemState() dehydrates, which drops this field.
        $state = self::alternativesField($component, $itemKey)?->getState();

        return is_array($state) ? array_values($state) : [];
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     */
    private static function syncAlternatives(Ingredient $ingredient, array $rows): void
    {
        $keptIds = [];
        $position = 1;

        foreach ($rows as $row) {
            if (($row['food_id'] ?? null) === null) {
                continue;
            }

            $attributes = [
                'amount' => $row['amount'] ?? null,
                'amount_max' => $row['amount_max'] ?? null,
                'unit_id' => $row['unit_id'] ?? null,
                'food_id' => $row['food_id'],
                'position' => $position++,
            ];

            $id = $row['id'] ?? null;

            $alternative = $id
                ? $ingredient->ingredients()->whereKey($id)->first()
                : null;

            if ($alternative) {
                $alternative->update($attributes);
            } else {
                /** @var Ingredient $alternative */
                $alternative = $ingredient->ingredients()->create($attributes);
            }

            $alternative->ingredientAttributes()->sync($row['ingredientAttributes'] ?? []);

            $keptIds[] = $alternative->id;
        }

        $ingredient->ingredients()
            ->when($keptIds !== [], fn ($query) => $query->whereKeyNot($keptIds))
            ->each(fn (Ingredient $removed) => $removed->delete());
    }

    /**
     * Moves an ingredient between groups. Repeaters cannot hand items to each other in
     * form state, so the row is written straight to the database and the page reloaded.
     */
    private static function moveIngredientAction(): Action
    {
        return Action::make('moveToGroup')
            ->label(__('Move to group'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading(__('Move to group'))
            ->modalDescription(__('The recipe is reloaded afterwards. Save other changes first, they would be lost.'))
            ->visible(fn (array $arguments): bool => self::ingredientFromItemKey($arguments) !== null)
            ->schema(fn (Repeater $component, array $arguments): array => [
                Select::make('ingredient_group_id')
                    ->label(__('Ingredient group'))
                    ->placeholder(__('Ingredients without group'))
                    ->default(fn (): ?int => self::ingredientFromItemKey($arguments)?->ingredient_group_id)
                    ->options(fn (): array => self::recipeOf($component)
                        ?->ingredientGroups()
                        ->orderBy('position')
                        ->pluck('name', 'id')
                        ->all() ?? []),
            ])
            ->action(function (array $data, array $arguments, Repeater $component): void {
                $ingredient = self::ingredientFromItemKey($arguments);
                $recipe = self::recipeOf($component);

                if ($ingredient === null || $recipe === null) {
                    return;
                }

                $groupId = $data['ingredient_group_id'] ?? null;
                $groupId = $groupId === null || $groupId === '' ? null : (int) $groupId;

                if ($groupId !== null && ! $recipe->ingredientGroups()->whereKey($groupId)->exists()) {
                    return;
                }

                $ingredient->setAttribute('ingredient_group_id', $groupId);
                $ingredient->setAttribute('position', self::nextPositionIn($recipe, $groupId));
                $ingredient->save();

                // Alternatives follow their parent; the observer only syncs them on save.
                $ingredient->ingredients()->update(['ingredient_group_id' => $groupId]);

                Notification::make()
                    ->success()
                    ->title(__('Ingredient moved'))
                    ->send();

                redirect(RecipeResource::getUrl('edit', ['record' => $recipe]));
            });
    }

    /**
     * Lets the AI improve a stored photo; the result is added as another photo, the original
     * stays. Written straight to the recipe, so the page is reloaded like after "Create photo with AI".
     */
    private static function enhancePhotoAction(): Action
    {
        return Action::make('enhancePhoto')
            ->label(__('Enhance with AI'))
            ->icon(Heroicon::OutlinedSparkles)
            ->visible(fn (Repeater $component, array $arguments): bool => self::enhanceablePhoto($component, $arguments) !== null)
            ->modalHeading(__('Enhance photo with AI'))
            ->modalDescription(__('The AI creates an improved copy of the photo, added to the photos and marked as AI enhanced (a copy of an AI generated photo stays AI generated); the original stays. Unsaved changes are lost.'))
            ->modalSubmitActionLabel(__('Enhance'))
            ->schema([
                Textarea::make('instruction')
                    ->label(__('Instruction'))
                    ->default(__(RecipeAssistant::DEFAULT_ENHANCE_INSTRUCTION))
                    ->helperText(__('Only for a better photo of this dish: light, colors, sharpness, geometry, crop or a tidier background. Other requests are refused. Empty: the default.'))
                    ->rows(3)
                    ->maxLength(RecipeAssistant::MAX_INSTRUCTION_LENGTH),
            ])
            ->action(function (array $data, Repeater $component, array $arguments, RecipeAssistant $assistant): void {
                $filename = self::enhanceablePhoto($component, $arguments);
                $recipe = $component->getRecord();

                if ($filename === null || ! $recipe instanceof Recipe) {
                    abort(403);
                }

                set_time_limit(300);

                try {
                    $assistant->enhance(user(), $recipe, $filename, $data['instruction'] ?? null);
                } catch (AiException $exception) {
                    Notification::make()->danger()->title(__($exception->getMessage()))->send();

                    return;
                }

                Notification::make()->success()->title(__('Enhanced photo added'))->send();

                redirect(RecipeResource::getUrl('edit', ['record' => $recipe]));
            });
    }

    /**
     * The stored photo of a repeater item the user may let the AI enhance (not a new upload).
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function enhanceablePhoto(Repeater $component, array $arguments): ?string
    {
        $recipe = $component->getRecord();
        $item = $arguments['item'] ?? null;

        if (! $recipe instanceof Recipe || $recipe->trashed() || ! is_string($item) || ! RecipeAssistant::allows(user()) || ! user()?->can('update', $recipe)) {
            return null;
        }

        $path = $component->getRawItemState($item)['path'] ?? null;
        $path = is_array($path) ? reset($path) : $path;

        if (! is_string($path) || $path === '') {
            return null;
        }

        $filename = basename($path);

        return $recipe->photos->contains(fn (Document $photo): bool => $photo->name() === $filename) ? $filename : null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function ingredientFromItemKey(array $arguments): ?Ingredient
    {
        $item = $arguments['item'] ?? null;

        // Unsaved repeater items use a uuid key and have no row to move yet.
        if (! is_string($item) || ! str_starts_with($item, 'record-')) {
            return null;
        }

        return Ingredient::query()->find((int) substr($item, strlen('record-')));
    }

    private static function recipeOf(Repeater $component): ?Recipe
    {
        $record = $component->getRecord();

        return match (true) {
            $record instanceof Recipe => $record,
            $record instanceof IngredientGroup => $record->recipe,
            default => null,
        };
    }

    private static function nextPositionIn(Recipe $recipe, ?int $groupId): int
    {
        return (int) $recipe->ingredients()
            ->whereNull('ingredient_id')
            ->where('ingredient_group_id', $groupId)
            ->max('position') + 1;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Select::make('author_id')
                    ->label(__('Author'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => (bool) user()?->isAdmin())
                    ->options(fn (): array => Author::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('cookbook_id')
                    ->label(__('Cookbook'))
                    ->nullable()
                    ->searchable()
                    ->preload()
                    ->live()
                    ->options(fn (): array => Cookbook::query()->administeredBy(user())->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(100),
                    ])
                    ->createOptionUsing(function (array $data): int {
                        return Cookbook::query()->create([
                            'name' => $data['name'],
                            'author_id' => user()->author_id,
                        ])->id;
                    })
                    ->afterStateUpdated(function (Set $set, ?string $state, ?Recipe $record): void {
                        if ($record !== null) {
                            return;
                        }

                        $cookbook = $state ? Cookbook::query()->find($state) : null;
                        $set('is_public', $cookbook === null || $cookbook->is_public);
                    }),
                Select::make('category_id')
                    ->label(__('Category'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(100),
                    ])
                    ->createOptionUsing(function (array $data): int {
                        return Category::query()->create([
                            'name' => $data['name'],
                        ])->id;
                    }),
                TextInput::make('name')
                    ->required()
                    ->maxLength(100),
                TextInput::make('source')
                    ->label(__('Source'))
                    ->helperText(__('Where the recipe originally comes from, e.g. a website name or URL.'))
                    ->maxLength(255)
                    ->nullable(),
                TextInput::make('servings')
                    ->label(fn (Get $get, ?Recipe $record): string => self::kind($get, $record) === ServingsKind::Yield ? __('Yield') : __('Servings'))
                    ->helperText(fn (Get $get, ?Recipe $record): string => match (self::kind($get, $record)) {
                        ServingsKind::Batch => __('Number of units, e.g. 1 tray.'),
                        ServingsKind::Yield => __('What the recipe makes, e.g. 24 (Stück) or 4 (Gläser).'),
                        default => __('Number of portions. Half portions are allowed.'),
                    })
                    ->numeric()
                    ->minValue(0.5)
                    ->maxValue(Servings::MAX_SERVINGS)
                    ->step(0.5)
                    ->nullable(),
                // A fixed list (no free text): the unit sets the kind and with it the scaling.
                Select::make('serving_unit')
                    ->label(__('Serving unit'))
                    ->options(ServingUnit::groupedOptions())
                    ->default(ServingUnit::Portion->value)
                    ->native(false)
                    // Legacy recipes (free text, no unit yet) stay savable until the reviewed backfill;
                    // once chosen the unit cannot be emptied again.
                    ->required(fn (?Recipe $record): bool => $record === null || $record->serving_unit !== null)
                    ->live()
                    ->helperText(fn (Get $get, ?Recipe $record): string => self::unitHelp($get, $record)),
                TextInput::make('portions_per_batch')
                    ->label(__('Portions per unit'))
                    ->helperText(__('How many people one unit feeds, e.g. 12 pieces per tray.'))
                    ->numeric()
                    ->minValue(0.5)
                    ->maxValue(Servings::MAX_SERVINGS)
                    ->step(0.5)
                    ->nullable()
                    ->visible(fn (Get $get, ?Recipe $record): bool => self::kind($get, $record) === ServingsKind::Batch),
                Select::make('complexity')
                    ->label(__('Complexity'))
                    ->required()
                    ->options([
                        Complexity::Simple->value => Complexity::Simple->label(),
                        Complexity::Normal->value => Complexity::Normal->label(),
                        Complexity::Difficult->value => Complexity::Difficult->label(),
                    ]),
                ...self::timeFields(),
                TimePicker::make('preparation_time')
                    ->label(__('Preparation time (total)'))
                    ->helperText(fn (Get $get): string => self::totalHelp($get))
                    ->seconds(false)
                    ->live(onBlur: true)
                    ->nullable(),
                Toggle::make('is_public')
                    ->label(__('Public'))
                    ->helperText(__('Public recipes and their images are visible to everyone, including visitors who are not logged in.'))
                    ->live()
                    ->default(function (Get $get): bool {
                        /** @var Cookbook|null $cookbook */
                        $cookbook = Cookbook::query()->find($get('cookbook_id'));

                        return $cookbook === null || $cookbook->is_public;
                    }),
                Select::make('tags')
                    ->label(__('Tags'))
                    ->relationship('tags', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->options(fn (mixed $state): array => self::lookupOptions(Tag::class, $state))
                    // Mirrors LookupType::canBeCreatedBy(): only admins add new tags.
                    ->createOptionForm(fn (): ?array => user()?->isAdmin() ? [
                        TextInput::make('name')
                            ->required()
                            ->maxLength(RecipeJsonSchema::MAX_TAG_NAME)
                            ->unique(Tag::class, 'name'),
                    ] : null)
                    ->createOptionUsing(function (array $data): int {
                        abort_unless((bool) user()?->isAdmin(), 403);

                        return Tag::query()->create(['name' => $data['name']])->id;
                    })
                    ->columnSpanFull(),
                RichEditor::make('instructions')
                    ->label(__('Instructions'))
                    ->stateCast(new ListItemParagraphs)
                    ->required()
                    ->columnSpanFull(),
                Repeater::make('photos')
                    ->label(__('Images'))
                    ->addActionLabel(__('Add image'))
                    ->reorderable()
                    ->visibleOn('edit')
                    ->extraItemActions([self::enhancePhotoAction()])
                    ->grid(['default' => 1, 'md' => 3])
                    ->schema([
                        FileUpload::make('path')
                            ->label(__('Image'))
                            ->image()
                            ->disk('recipes')
                            ->directory(fn ($record): ?string => $record ? (string) $record->getKey() : null)
                            ->visibility('private')
                            ->required(),
                        TextInput::make('source')
                            ->label(__('Source'))
                            ->maxLength(255)
                            ->nullable(),
                        // One choice, so a photo is never both AI enhanced and AI generated.
                        ToggleButtons::make('ai_mark')
                            ->label(__('AI label'))
                            ->options(PhotoAiMark::class)
                            ->default(PhotoAiMark::Original->value)
                            ->required()
                            ->inline()
                            ->grouped()
                            ->size(Size::Small),
                    ])
                    ->columnSpanFull(),
                Repeater::make('ungroupedIngredients')
                    ->label(__('Ingredients without group'))
                    ->relationship('ungroupedIngredients')
                    ->defaultItems(0)
                    ->addActionLabel(__('Add ingredient'))
                    ->orderColumn('position')
                    ->mutateRelationshipDataBeforeCreateUsing(function (array $data): array {
                        $data['ingredient_group_id'] = null;

                        return $data;
                    })
                    ->mutateRelationshipDataBeforeSaveUsing(function (array $data): array {
                        $data['ingredient_group_id'] = null;

                        return $data;
                    })
                    ->reorderable()
                    ->extraItemActions([self::alternativesAction(), self::moveIngredientAction()])
                    ->table(self::ingredientTableColumns())
                    ->schema(self::ingredientFields())
                    ->columnSpanFull(),
                Section::make(__('Ingredient groups'))
                    ->schema([
                        Repeater::make('ingredientGroups')
                            ->label(__('Ingredient groups'))
                            ->relationship()
                            ->defaultItems(0)
                            ->addActionLabel(__('Add ingredient group'))
                            ->orderColumn('position')
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(20),
                                Repeater::make('topLevelIngredients')
                                    ->label(__('Ingredients'))
                                    ->relationship('topLevelIngredients')
                                    ->addActionLabel(__('Add ingredient'))
                                    ->orderColumn('position')
                                    ->reorderable()
                                    ->extraItemActions([self::alternativesAction(), self::moveIngredientAction()])
                                    ->table(self::ingredientTableColumns())
                                    ->schema(self::ingredientFields())
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Options of a lookup select: approved entries and the user's own requests, plus the
     * selected ones (a recipe may use someone else's pending request).
     *
     * @param  class-string<Food|Unit|IngredientAttribute|Tag>  $model
     * @return array<int, string>
     */
    private static function lookupOptions(string $model, mixed $selected): array
    {
        $selected = array_values(array_filter(array_map('intval', (array) $selected)));

        // visibleTo() adds no condition for admins, and an empty nested orWhere is dropped,
        // which would leave only the selected entries.
        return $model::query()
            ->when(! user()?->isAdmin(), fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereIn('id', $selected)
                ->orWhere(fn (Builder $query) => $query->visibleTo(user()))))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
