<?php

namespace App\Services;

use App\Models\Cookbook;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

/**
 * Deletes a user for good (webhook user.deleted of the AccountManager, docs/ENTITLEMENTS-API.md 5.2), like
 * users:prune-unverified but with contents:
 *
 * - the user's cookbooks with all their recipes and the user's recipes without cookbook, permanently with
 *   their photos. Cookbooks shared with other users or households follow the mode of this deletion
 *   (mode(): the choice of the deleting admin, i.e. `shared_content` of user.deleted or the panel's
 *   "Delete account permanently", otherwise USER_DELETION_SHARED_HANDOVER, config
 *   users.deletion.shared_cookbooks): "delete" (default) deletes them too, "transfer" hands them over to
 *   another member with access (see heir()), the user's recipes in them move to the new owner;
 * - recipes the user added to cookbooks of others stay in those cookbooks and move to the cookbook's
 *   author, so the author of the deleted user can go;
 * - memberships in cookbooks and households (UserObserver: admin-less local households go to their
 *   longest member), OAuth tokens, clients and MCP grants, sessions, drafts and import photos.
 *
 * AI usage rows stay without user (statistics). Idempotent: an already deleted user is not found again.
 */
class UserDeletion
{
    public const DELETE = 'delete';

    public const TRANSFER = 'transfer';

    /**
     * The mode for shared cookbooks: a valid choice ("transfer" or "delete") wins, anything else (null, unknown
     * values of later extensions) falls back to the setting, where anything but "transfer" deletes (the default).
     */
    public static function mode(?string $choice = null): string
    {
        if ($choice === self::TRANSFER || $choice === self::DELETE) {
            return $choice;
        }

        return config('users.deletion.shared_cookbooks') === self::TRANSFER ? self::TRANSFER : self::DELETE;
    }

    /**
     * Whether shared cookbooks are handed over instead of deleted (see mode()).
     */
    public static function transfersSharedCookbooks(?string $choice = null): bool
    {
        return self::mode($choice) === self::TRANSFER;
    }

    /**
     * @param  string|null  $sharedCookbooks  "transfer" | "delete" chosen for this deletion; null = the setting
     */
    public function delete(User $user, ?string $sharedCookbooks = null): void
    {
        $transfer = self::transfersSharedCookbooks($sharedCookbooks);

        DB::transaction(function () use ($user, $transfer): void {
            $author = $user->author()->withTrashed()->first();

            if ($author !== null) {
                Cookbook::withTrashed()->where('author_id', $author->getKey())->get()->each(function (Cookbook $cookbook) use ($user, $transfer): void {
                    $heir = $transfer && ! $cookbook->trashed() ? $this->heir($cookbook, $user) : null;

                    if ($heir !== null) {
                        $this->transfer($cookbook, $heir);

                        return;
                    }

                    Recipe::withTrashed()->where('cookbook_id', $cookbook->getKey())->get()->each(fn (Recipe $recipe) => $recipe->forceDelete());
                    $cookbook->forceDelete();
                });

                // Also moves the user's recipes in handed over cookbooks to their new owner.
                Recipe::withTrashed()->where('author_id', $author->getKey())->get()->each(function (Recipe $recipe): void {
                    $cookbookAuthor = Cookbook::withTrashed()->whereKey($recipe->cookbook_id)->value('author_id');

                    if ($cookbookAuthor === null) {
                        $recipe->forceDelete();

                        return;
                    }

                    $recipe->forceFill(['author_id' => $cookbookAuthor])->saveQuietly();
                });
            }

            $user->tokens()->get()->each(function ($token): void {
                DB::table('oauth_refresh_tokens')->where('access_token_id', $token->getKey())->delete();
                $token->delete();
            });
            DB::table('oauth_auth_codes')->where('user_id', $user->getKey())->delete();
            Passport::clientModel()::query()->where('owner_type', $user->getMorphClass())->where('owner_id', $user->getKey())->delete();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->getKey())
                    ->delete();
            }

            // UserObserver::deleting drops cookbook and household memberships; drafts and MCP grants cascade.
            $user->forceDelete();

            if ($author !== null && ! $author->recipes()->withTrashed()->exists() && ! $author->cookbooks()->withTrashed()->exists()) {
                $author->forceDelete();
            }
        });

        Storage::disk('local')->deleteDirectory(RecipePhotos::IMPORT_DIRECTORY.'/'.$user->getKey());
    }

    /**
     * What delete() would do in each mode, for the confirmation in the panel: the user's cookbooks (also trashed)
     * deleted or handed over, the recipes in them (any author, also trashed) and the user's recipes without
     * cookbook deleted or handed over, and the user's recipes in other users' cookbooks (always moved to that
     * cookbook's author).
     *
     * @return array{cookbooks: int, shared_cookbooks: int, transfer: array{cookbooks_transferred: int, cookbooks_deleted: int, recipes_transferred: int, recipes_deleted: int}, delete: array{cookbooks_deleted: int, recipes_deleted: int}, recipes_moved: int}
     */
    public function summary(User $user): array
    {
        $author = $user->author()->withTrashed()->first();
        $cookbooks = $author === null ? new Collection : Cookbook::withTrashed()->where('author_id', $author->getKey())->get();
        $cookbookIds = $cookbooks->modelKeys();
        $heirs = $cookbooks->reject(fn (Cookbook $cookbook): bool => $cookbook->trashed())
            ->filter(fn (Cookbook $cookbook): bool => $this->heir($cookbook, $user) !== null)
            ->modelKeys();

        $inCookbooks = fn (array $ids): int => $ids === [] ? 0 : Recipe::withTrashed()->whereIn('cookbook_id', $ids)->count();
        $loose = $author === null ? 0 : Recipe::withTrashed()->where('author_id', $author->getKey())->whereNull('cookbook_id')->count();
        $moved = $author === null ? 0 : Recipe::withTrashed()
            ->where('author_id', $author->getKey())
            ->whereNotNull('cookbook_id')
            ->whereNotIn('cookbook_id', $cookbookIds)
            ->count();
        $all = $inCookbooks($cookbookIds);
        $transferred = $inCookbooks($heirs);
        $shared = $cookbooks->filter(fn (Cookbook $cookbook): bool => $cookbook->members()->exists() || $cookbook->households()->exists())->count();

        return [
            'cookbooks' => $cookbooks->count(),
            'shared_cookbooks' => $shared,
            'transfer' => [
                'cookbooks_transferred' => count($heirs),
                'cookbooks_deleted' => $cookbooks->count() - count($heirs),
                'recipes_transferred' => $transferred,
                'recipes_deleted' => $all - $transferred + $loose,
            ],
            'delete' => [
                'cookbooks_deleted' => $cookbooks->count(),
                'recipes_deleted' => $all + $loose,
            ],
            'recipes_moved' => $moved,
        ];
    }

    /**
     * The member who takes over a shared cookbook, or null when nobody else has access (public alone does not
     * count). Candidates: personal members (cookbook_user) and members of the households it is shared with
     * (cookbook_household), except the deleted user and trashed users or users without author. Ranked by
     * 1. the highest grant (admin, delete, update, create, read; grants of several shares add up),
     * 2. personal membership before household access, 3. the longest access (membership created, or the later of
     * household share and joining the household; unknown times count as oldest), 4. the lowest user id.
     */
    public function heir(Cookbook $cookbook, User $user): ?User
    {
        /** @var array<int, array{level: int, direct: bool, since: string}> $candidates */
        $candidates = [];

        $consider = function (int $userId, int $level, bool $direct, string $since) use (&$candidates): void {
            $current = $candidates[$userId] ?? null;

            $candidates[$userId] = [
                'level' => max($level, $current['level'] ?? 0),
                'direct' => $direct || ($current['direct'] ?? false),
                'since' => $current === null ? $since : min($since, $current['since']),
            ];
        };

        DB::table('cookbook_user')
            ->where('cookbook_id', $cookbook->getKey())
            ->where('user_id', '!=', $user->getKey())
            ->get()
            ->each(fn (object $row) => $consider((int) $row->user_id, self::level((array) $row), true, (string) $row->created_at));

        DB::table('cookbook_household')
            ->join('household_user', 'household_user.household_id', '=', 'cookbook_household.household_id')
            ->where('cookbook_household.cookbook_id', $cookbook->getKey())
            ->where('household_user.user_id', '!=', $user->getKey())
            ->select('cookbook_household.*', 'household_user.user_id', 'household_user.joined_at')
            ->get()
            ->each(fn (object $row) => $consider(
                (int) $row->user_id,
                self::level((array) $row),
                false,
                max((string) $row->created_at, (string) $row->joined_at),
            ));

        $eligible = User::query()->whereKey(array_keys($candidates))->whereNotNull('author_id')->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $ranked = collect($candidates)
            ->only($eligible)
            ->filter(fn (array $candidate): bool => $candidate['level'] > 0)
            ->map(fn (array $candidate, int $userId): array => [...$candidate, 'id' => $userId])
            ->sort(fn (array $a, array $b): int => [$b['level'], $b['direct'], $a['since'], $a['id']] <=> [$a['level'], $a['direct'], $b['since'], $b['id']]);

        $first = $ranked->first();

        return $first === null ? null : User::query()->find($first['id']);
    }

    /**
     * The new owner holds every grant, so their own membership row goes (like CookbookSharing::addMember()).
     * Other members, household shares, pending invitations and the visibility stay. A name the new owner
     * already uses gets a number ("Desserts (2)").
     */
    private function transfer(Cookbook $cookbook, User $heir): void
    {
        $cookbook->forceFill([
            'author_id' => $heir->author_id,
            'name' => $this->availableName($cookbook, (int) $heir->author_id),
        ])->save();

        $cookbook->members()->detach($heir->getKey());
    }

    private function availableName(Cookbook $cookbook, int $authorId): string
    {
        $taken = fn (string $name): bool => Cookbook::query()
            ->withoutGlobalScope('author_name')
            ->where('author_id', $authorId)
            ->where('name', $name)
            ->whereKeyNot($cookbook->getKey())
            ->exists();

        $name = (string) $cookbook->name;

        for ($number = 2; $taken($name); $number++) {
            $suffix = " ({$number})";
            $name = mb_substr((string) $cookbook->name, 0, 100 - mb_strlen($suffix)).$suffix;
        }

        return $name;
    }

    /**
     * 5 admin, 4 delete, 3 update, 2 create, 1 read, 0 none (a share without any grant gives no access).
     *
     * @param  array<string, mixed>  $share  a cookbook_user or cookbook_household row
     */
    private static function level(array $share): int
    {
        return match (true) {
            ! empty($share['can_admin']) => 5,
            ! empty($share['can_delete']) => 4,
            ! empty($share['can_update']) => 3,
            ! empty($share['can_create']) => 2,
            ! empty($share['can_read']) => 1,
            default => 0,
        };
    }
}
