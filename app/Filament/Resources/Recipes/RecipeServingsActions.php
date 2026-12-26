<?php

namespace App\Filament\Resources\Recipes;

use App\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Models\Recipe;
use App\Services\Servings;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * "Confirm servings": the servings of a recipe the «Check servings» filter lists are right as
 * they are (24 portions for a buffet, 1 smoothie). Sets servings_checked_at without touching
 * updated_at; changing the servings later clears it (Recipe::booted()).
 */
class RecipeServingsActions
{
    public static function confirmAction(): Action
    {
        return Action::make('confirmServings')
            ->label(__('Confirm servings'))
            ->icon(Heroicon::CheckCircle)
            ->color('gray')
            ->authorize('update')
            ->visible(fn (Recipe $record): bool => ! $record->trashed() && Servings::needsReview($record))
            ->requiresConfirmation()
            ->modalDescription(fn (Recipe $record): string => __('«:servings» is right for this recipe. It no longer appears under «Check servings» until its servings change.', ['servings' => Servings::label($record) ?? '-']))
            ->action(function (Recipe $record): void {
                self::confirm([$record->id]);

                Notification::make()->success()->title(__('Servings confirmed'))->body($record->name)->send();
            });
    }

    public static function confirmBulkAction(): BulkAction
    {
        return BulkAction::make('confirmServings')
            ->label(__('Confirm servings'))
            ->icon(Heroicon::CheckCircle)
            ->color('gray')
            ->authorizeIndividualRecords('update')
            ->hidden(fn (ListRecipes $livewire): bool => $livewire->activeTab === ListRecipes::TRASH_TAB)
            ->requiresConfirmation()
            ->modalDescription(__('The servings of the selected recipes are right. They no longer appear under «Check servings» until their servings change.'))
            ->action(function (Collection $records): void {
                /** @var Collection<int, Recipe> $records */
                self::confirm($records->reject(fn (Recipe $recipe): bool => $recipe->trashed())->modelKeys());

                Notification::make()->success()->title(__('Servings confirmed'))->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    private static function confirm(array $ids): void
    {
        // Query builder: no updated_at, no model events.
        Recipe::query()->whereKey($ids)->toBase()->update(['servings_checked_at' => now()]);
    }
}
