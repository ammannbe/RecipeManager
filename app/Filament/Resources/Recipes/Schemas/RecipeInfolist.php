<?php

namespace App\Filament\Resources\Recipes\Schemas;

use App\Enums\ServingsKind;
use App\Models\Recipe;
use App\Services\RecipeTimes;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class RecipeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('cookbook.name')
                    ->label(__('Cookbook'))
                    ->placeholder('-'),
                TextEntry::make('category.name')
                    ->label(__('Category')),
                TextEntry::make('author.name')
                    ->label(__('Author')),
                TextEntry::make('name'),
                TextEntry::make('source')
                    ->label(__('Source'))
                    ->placeholder('-'),
                TextEntry::make('servings')
                    ->label(__('Servings'))
                    ->numeric()
                    ->placeholder('-'),
                TextEntry::make('serving_unit')
                    ->label(__('Serving unit'))
                    ->state(fn (Recipe $record): ?string => $record->serving_unit?->optionLabel())
                    ->placeholder('-'),
                // Legacy free text, shown until the backfill selected a unit.
                TextEntry::make('serving_type')
                    ->label(__('Previous serving type'))
                    ->visible(fn (Recipe $record): bool => $record->serving_unit === null && filled($record->serving_type)),
                TextEntry::make('servings_kind')
                    ->label(__('Kind of servings'))
                    ->formatStateUsing(fn (?ServingsKind $state): string => $state?->label() ?? '-'),
                TextEntry::make('portions_per_batch')
                    ->label(__('Portions per unit'))
                    ->numeric()
                    ->placeholder('-')
                    ->visible(fn (Recipe $record): bool => $record->isBatch()),
                TextEntry::make('servings_checked_at')
                    ->label(__('Servings confirmed'))
                    ->dateTime()
                    ->visible(fn (Recipe $record): bool => $record->servings_checked_at !== null),
                TextEntry::make('complexity')
                    ->label(__('Complexity'))
                    ->badge(),
                IconEntry::make('is_public')
                    ->label(__('Public'))
                    ->boolean(),
                TextEntry::make('tags.name')
                    ->label(__('Tags'))
                    ->badge()
                    ->placeholder('-'),
                TextEntry::make('instructions')
                    ->label(__('Instructions'))
                    ->columnSpanFull(),
                TextEntry::make('photos')
                    ->formatStateUsing(fn ($state) => $state->map(fn ($document) => $document->name())->implode(', '))
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('preparation_time')
                    ->label(__('Preparation time (total)'))
                    ->state(fn (Recipe $record): ?string => RecipeTimes::format(RecipeTimes::totalMinutes($record)))
                    ->placeholder('-'),
                TextEntry::make('prep_minutes')
                    ->label(__('Prep time'))
                    ->formatStateUsing(fn (?int $state): ?string => RecipeTimes::format($state))
                    ->placeholder('-'),
                TextEntry::make('cook_minutes')
                    ->label(__('Cooking'))
                    ->formatStateUsing(fn (?int $state): ?string => RecipeTimes::format($state))
                    ->placeholder('-'),
                TextEntry::make('wait_minutes')
                    ->label(__('Waiting time'))
                    ->formatStateUsing(fn (?int $state): ?string => RecipeTimes::format($state))
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('deleted_at')
                    ->dateTime()
                    ->visible(fn (Recipe $record): bool => $record->trashed()),
            ]);
    }
}
