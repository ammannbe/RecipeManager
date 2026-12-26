<?php

namespace App\Filament\Resources\Recipes\Tables;

use App\Enums\Complexity;
use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Filament\Resources\Recipes\RecipeResource;
use App\Filament\Resources\Recipes\RecipeServingsActions;
use App\Filament\Resources\Recipes\RecipeTrashActions;
use App\Http\Middleware\SetLocale;
use App\Models\Author;
use App\Models\Category;
use App\Models\Cookbook;
use App\Models\Recipe;
use App\Services\Servings;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

class RecipesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('complexity')
                    ->label(__('Complexity'))
                    ->badge()
                    ->formatStateUsing(fn (?Complexity $state): string => $state?->label() ?? '-')
                    ->color(fn (?Complexity $state): string => $state?->color() ?? 'gray')
                    ->sortable(),
                TextColumn::make('author.name')
                    ->searchable()
                    ->sortable()
                    ->visible(fn (): bool => (bool) user()?->isAdmin()),
                TextColumn::make('cookbook.name')
                    ->label(__('Cookbook'))
                    ->placeholder('-')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label(__('Category'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('servings')
                    ->label(__('Servings'))
                    ->formatStateUsing(fn (Recipe $record): string => Servings::label($record) ?? '-')
                    ->placeholder('-')
                    ->description(fn (Recipe $record): ?string => match (true) {
                        $record->isBatch() && $record->portions_per_batch !== null => (string) __(':count portions per unit', ['count' => Number::format($record->portions_per_batch, maxPrecision: 1, locale: SetLocale::numberLocale())]),
                        $record->isYield() => (string) __('Yield, not per person'),
                        default => null,
                    })
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('preparation_time')
                    ->label(__('Time'))
                    ->time('H:i')
                    ->placeholder('-')
                    ->sortable(),
                IconColumn::make('is_public')
                    ->label(__('Public'))
                    ->boolean()
                    ->sortable(),
                TextColumn::make('tags.name')
                    ->label(__('Tags'))
                    ->badge()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                Filter::make('quick')
                    ->label(__('Max. 30 min'))
                    ->query(fn (Builder $query): Builder => $query->where('preparation_time', '<=', '00:30:00')),
                Filter::make('check_servings')
                    ->label(__('Check servings'))
                    ->query(fn (Builder $query): Builder => $query->scopes('needsServingsReview')),
                SelectFilter::make('servings_kind')
                    ->label(__('Kind of servings'))
                    ->options(ServingsKind::options()),
                SelectFilter::make('serving_unit')
                    ->label(__('Serving unit'))
                    ->options(['none' => __('Not chosen yet'), ...ServingUnit::options()])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'none' => $query->whereNull('serving_unit'),
                        default => $query->where('serving_unit', $data['value']),
                    }),
                SelectFilter::make('complexity')
                    ->label(__('Complexity'))
                    ->options([
                        Complexity::Simple->value => Complexity::Simple->label(),
                        Complexity::Normal->value => Complexity::Normal->label(),
                        Complexity::Difficult->value => Complexity::Difficult->label(),
                    ]),
                SelectFilter::make('category_id')
                    ->label(__('Category'))
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('tags')
                    ->label(__('Tags'))
                    ->relationship('tags', 'name', fn (Builder $query) => $query->scopes(['visibleTo' => [user()]]))
                    ->multiple()
                    ->preload(),
                TernaryFilter::make('is_public')
                    ->label(__('Public')),
                SelectFilter::make('author_id')
                    ->label(__('Author'))
                    ->visible(fn (): bool => (bool) user()?->isAdmin())
                    ->options(fn (): array => Author::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('cookbook_id')
                    ->label(__('Cookbook'))
                    ->options(fn (): array => Cookbook::query()->administeredBy(user())->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordUrl(fn (Recipe $record): string => RecipeResource::getUrl('edit', ['record' => $record]))
            // The "Trash" tab of ListRecipes lists trashed recipes, with their own actions.
            ->recordActions([
                ViewAction::make()
                    ->url(fn (Recipe $record): string => route('recipes.show', $record))
                    ->hidden(fn (Recipe $record): bool => $record->trashed()),
                EditAction::make()
                    ->hidden(fn (Recipe $record): bool => $record->trashed()),
                DeleteAction::make(),
                RecipeServingsActions::confirmAction(),
                RecipeTrashActions::restoreAction(),
                RecipeTrashActions::restoreUnderAnotherNameAction(),
                ForceDeleteAction::make()
                    ->modalDescription(__('The recipe and its photos are deleted permanently. This cannot be undone.')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    RecipeServingsActions::confirmBulkAction(),
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete')
                        ->hidden(fn (ListRecipes $livewire): bool => $livewire->activeTab === ListRecipes::TRASH_TAB),
                    ForceDeleteBulkAction::make()
                        ->authorizeIndividualRecords('forceDelete')
                        ->visible(fn (ListRecipes $livewire): bool => $livewire->activeTab === ListRecipes::TRASH_TAB),
                    RestoreBulkAction::make()
                        ->authorizeIndividualRecords('restore')
                        ->visible(fn (ListRecipes $livewire): bool => $livewire->activeTab === ListRecipes::TRASH_TAB),
                ]),
            ]);
    }
}
