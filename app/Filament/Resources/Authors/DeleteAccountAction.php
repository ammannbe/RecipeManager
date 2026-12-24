<?php

namespace App\Filament\Resources\Authors;

use App\Auth\OidcLabel;
use App\Models\Author;
use App\Models\User;
use App\Services\UserDeletion;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * "Delete account permanently" on the author page (admins only): the same App\Services\UserDeletion as the
 * AccountManager's user.deleted, with the admin's choice for the shared cookbooks (default = the setting
 * USER_DELETION_SHARED_HANDOVER). Unlike "Move to trash" (soft delete of the author) nothing can be restored.
 */
class DeleteAccountAction
{
    public static function make(): Action
    {
        return Action::make('deleteAccount')
            ->label(__('Delete account permanently'))
            ->color('danger')
            ->icon(Heroicon::OutlinedUserMinus)
            ->visible(fn (Author $record): bool => self::deletable($record))
            ->requiresConfirmation()
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading(fn (Author $record): string => __('Delete the account of :name permanently?', ['name' => $record->name]))
            ->modalDescription(__('The user, the author and the contents listed below are deleted for good. Unlike “Move to trash”, nothing can be restored.'))
            ->modalSubmitActionLabel(__('Delete permanently'))
            ->schema([
                Radio::make('shared_cookbooks')
                    ->label(__('Shared cookbooks'))
                    ->options([
                        UserDeletion::TRANSFER => __('Hand over'),
                        UserDeletion::DELETE => __('Delete'),
                    ])
                    ->descriptions([
                        UserDeletion::TRANSFER => __('Cookbooks shared with other users or households go to the member with the most rights; without such a member they are deleted.'),
                        UserDeletion::DELETE => __('Shared cookbooks are deleted with all their recipes; the other members lose them.'),
                    ])
                    ->default(fn (): string => UserDeletion::mode())
                    ->helperText(fn (): string => __('Default of this app (USER_DELETION_SHARED_HANDOVER): :mode', [
                        'mode' => UserDeletion::mode() === UserDeletion::TRANSFER ? __('Hand over') : __('Delete'),
                    ]))
                    ->required()
                    ->live(),
                TextEntry::make('deletionSummary')
                    ->label(__('What happens'))
                    ->state(fn (Author $record, Get $get): array => self::lines($record, (string) $get('shared_cookbooks')))
                    ->bulleted(),
            ])
            ->action(function (Author $record, array $data, Action $action): void {
                $user = self::user($record);

                if ($user === null) {
                    $action->failure();

                    return;
                }

                app(UserDeletion::class)->delete($user, is_string($data['shared_cookbooks'] ?? null) ? $data['shared_cookbooks'] : null);

                $action->success();
            })
            ->successNotificationTitle(__('Account deleted.'))
            ->failureNotificationTitle(__('This author has no user account.'))
            ->successRedirectUrl(fn (): string => AuthorResource::getUrl('index'));
    }

    /**
     * The user of the author, also when the user or the author is in the trash.
     */
    public static function user(Author $author): ?User
    {
        return User::withTrashed()->where('author_id', $author->getKey())->first();
    }

    private static function deletable(Author $author): bool
    {
        $admin = user();
        $user = self::user($author);

        return $admin !== null && $admin->isAdmin() && $user !== null && $user->getKey() !== $admin->getKey();
    }

    /**
     * @return list<string>
     */
    private static function lines(Author $author, string $mode): array
    {
        $user = self::user($author);

        if ($user === null) {
            return [];
        }

        $summary = app(UserDeletion::class)->summary($user);
        $lines = [];

        $cookbooks = fn (int $count): string => trans_choice(':count cookbook|:count cookbooks', $count);
        $recipes = fn (int $count): string => trans_choice(':count recipe|:count recipes', $count);

        if (UserDeletion::mode($mode) === UserDeletion::TRANSFER) {
            $lines[] = __('Handed over to another member: :cookbooks :recipes', [
                'cookbooks' => trans_choice(':count shared cookbook|:count shared cookbooks', $summary['transfer']['cookbooks_transferred']),
                'recipes' => trans_choice('with :count recipe|with :count recipes', $summary['transfer']['recipes_transferred']),
            ]);
            $lines[] = __('Deleted permanently with their photos: :cookbooks and :recipes', [
                'cookbooks' => $cookbooks($summary['transfer']['cookbooks_deleted']),
                'recipes' => $recipes($summary['transfer']['recipes_deleted']),
            ]);
        } else {
            $lines[] = __('Deleted permanently with their photos: :cookbooks and :recipes', [
                'cookbooks' => $cookbooks($summary['delete']['cookbooks_deleted']),
                'recipes' => $recipes($summary['delete']['recipes_deleted']),
            ]);
            $lines[] = __('Of these shared with other users or households: :cookbooks', ['cookbooks' => $cookbooks($summary['shared_cookbooks'])]);
        }

        $lines[] = __('Moved to the cookbook owner: :recipes of the user in cookbooks of others', ['recipes' => $recipes($summary['recipes_moved'])]);
        $lines[] = __('Always deleted: memberships in cookbooks and households, connected apps and AI clients, sessions, drafts and import photos.');

        if ($user->oidc_sub !== null) {
            $lines[] = __('The account at :provider stays; signing in again can create a new, empty account here.', ['provider' => OidcLabel::get()]);
        }

        return $lines;
    }
}
