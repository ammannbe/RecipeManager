<?php

namespace App\Filament\Resources\Authors\Pages;

use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Resources\Authors\DeleteAccountAction;
use App\Models\Author;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditAuthor extends EditRecord
{
    protected static string $resource = AuthorResource::class;

    public function getMaxContentWidth(): Width
    {
        return Width::TwoExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Soft delete (trash, reversible); the user account is deleted for good only by DeleteAccountAction.
            DeleteAction::make()
                ->label(__('Move to trash'))
                ->modalSubmitActionLabel(__('Move to trash'))
                ->modalHeading(fn (Author $record): string => __('Move :name to the trash?', ['name' => $record->name]))
                ->modalDescription(__('The author and their recipes go to the trash and can be restored. The user account is not deleted; use “Delete account permanently” for that.')),
            // A user keeps the author (users.author_id restricts the delete), so only authors without user are force deleted here.
            ForceDeleteAction::make()->visible(fn (Author $record): bool => DeleteAccountAction::user($record) === null),
            RestoreAction::make(),
            DeleteAccountAction::make(),
        ];
    }
}
