<?php

namespace Tests\Feature;

use App\Enums\HouseholdRole;
use App\Mcp\McpPermission;
use App\Mcp\Servers\RecipesServer;
use App\Mcp\Tools\GetRecipeTool;
use App\Models\Author;
use App\Models\Cookbook;
use App\Models\CookbookInvitation;
use App\Models\Household;
use App\Models\McpGrant;
use App\Models\Recipe;
use App\Models\User;
use App\Services\CookbookSharing;
use App\Services\UserDeletion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * App\Services\UserDeletion with USER_DELETION_SHARED_HANDOVER (users.deletion.shared_cookbooks).
 * The user.deleted webhook path is covered in AccountManagerEntitlementsTest.
 */
class UserDeletionTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('recipes');
        Carbon::setTestNow('2026-12-01 10:00');

        $this->user = User::factory()->create(['admin' => false]);
    }

    /**
     * @param  array<string, bool>  $grants
     */
    private function member(Cookbook $cookbook, array $grants, ?User $user = null): User
    {
        $user ??= User::factory()->create(['admin' => false]);
        app(CookbookSharing::class)->addMember($cookbook, $user, $grants);

        return $user;
    }

    private function cookbook(string $name = 'Familie', bool $public = false): Cookbook
    {
        return Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => $name, 'is_public' => $public]);
    }

    private function recipe(?Cookbook $cookbook, ?int $authorId = null, string $name = 'Zopf'): Recipe
    {
        $recipe = Recipe::factory()->create([
            'cookbook_id' => $cookbook?->id,
            'author_id' => $authorId ?? $this->user->author_id,
            'name' => $name,
            'is_public' => false,
        ]);
        Storage::disk('recipes')->put($recipe->id.'/photo.jpg', 'binary');

        return $recipe;
    }

    private function deleteUser(): void
    {
        app(UserDeletion::class)->delete($this->user);
    }

    public function test_by_default_shared_cookbooks_are_deleted_with_their_recipes_and_photos(): void
    {
        $this->assertSame('delete', config('users.deletion.shared_cookbooks'));
        $shared = $this->cookbook();
        $member = $this->member($shared, ['can_admin' => true, 'can_read' => true]);
        Household::factory()->administeredBy($this->user)->withMember($member)->create()->cookbooks()->attach($shared->id, ['can_read' => true]);
        $own = $this->recipe($shared);
        $guest = $this->recipe($shared, $member->author_id, 'Gast');

        $this->deleteUser();

        $this->assertNull(Cookbook::withTrashed()->find($shared->id));
        $this->assertSame(0, Recipe::withTrashed()->whereKey([$own->id, $guest->id])->count());
        Storage::disk('recipes')->assertMissing((string) $own->id);
        Storage::disk('recipes')->assertMissing((string) $guest->id);
        $this->assertNotNull($member->fresh());
    }

    public function test_an_unknown_setting_deletes_like_the_default(): void
    {
        config(['users.deletion.shared_cookbooks' => 'keep']);
        $shared = $this->cookbook();
        $this->member($shared, ['can_admin' => true]);

        $this->deleteUser();

        $this->assertNull(Cookbook::withTrashed()->find($shared->id));
    }

    public function test_the_choice_of_this_deletion_wins_over_the_setting(): void
    {
        $this->assertSame('delete', UserDeletion::mode());
        $this->assertSame('transfer', UserDeletion::mode('transfer'));
        $this->assertSame('delete', UserDeletion::mode('archive'));
        config(['users.deletion.shared_cookbooks' => 'transfer']);
        $this->assertSame('transfer', UserDeletion::mode());
        $this->assertSame('delete', UserDeletion::mode('delete'));
        $this->assertSame('transfer', UserDeletion::mode('archive'));

        // Setting transfer, chosen delete: deleted.
        $shared = $this->cookbook();
        $this->member($shared, ['can_admin' => true]);
        app(UserDeletion::class)->delete($this->user, UserDeletion::DELETE);
        $this->assertNull(Cookbook::withTrashed()->find($shared->id));

        // Setting delete, chosen transfer: handed over.
        config(['users.deletion.shared_cookbooks' => 'delete']);
        $this->user = User::factory()->create(['admin' => false]);
        $shared = $this->cookbook();
        $heir = $this->member($shared, ['can_read' => true]);
        app(UserDeletion::class)->delete($this->user, UserDeletion::TRANSFER);
        $this->assertSame($heir->author_id, $shared->fresh()?->author_id);
    }

    public function test_the_summary_counts_what_each_mode_does(): void
    {
        $shared = $this->cookbook();
        $heir = $this->member($shared, ['can_read' => true]);
        $this->recipe($shared);
        $this->recipe($shared, $heir->author_id, 'Gast');
        $nobody = $this->cookbook('Ohne Rechte');
        $this->member($nobody, []);
        $this->recipe($nobody, name: 'Allein');
        $private = $this->cookbook('Privat');
        $this->recipe($private, name: 'Geheim')->delete();
        $this->recipe(null, name: 'Ohne Kochbuch');
        $foreign = Cookbook::factory()->create(['author_id' => $heir->author_id, 'name' => 'Fremd']);
        $this->recipe($foreign, name: 'Beitrag');

        $this->assertSame([
            'cookbooks' => 3,
            'shared_cookbooks' => 2,
            'transfer' => ['cookbooks_transferred' => 1, 'cookbooks_deleted' => 2, 'recipes_transferred' => 2, 'recipes_deleted' => 3],
            'delete' => ['cookbooks_deleted' => 3, 'recipes_deleted' => 5],
            'recipes_moved' => 1,
        ], app(UserDeletion::class)->summary($this->user));
    }

    public function test_the_contents_of_a_trashed_author_are_deleted_too(): void
    {
        $private = $this->cookbook('Privat');
        $recipe = $this->recipe($private);
        $authorId = $this->user->author_id;
        $this->user->author->delete();

        app(UserDeletion::class)->delete($this->user->fresh());

        $this->assertNull(Cookbook::withTrashed()->find($private->id));
        $this->assertNull(Recipe::withTrashed()->find($recipe->id));
        $this->assertNull(Author::withTrashed()->find($authorId));
    }

    public function test_transfer_hands_shared_cookbooks_over_and_deletes_private_data(): void
    {
        config(['users.deletion.shared_cookbooks' => 'transfer']);
        $shared = $this->cookbook('Familie', public: true);
        $reader = $this->member($shared, ['can_read' => true]);
        Carbon::setTestNow('2026-12-02 10:00');
        $heir = $this->member($shared, ['can_admin' => true, 'can_read' => true]);
        $household = Household::factory()->administeredBy($this->user)->withMember($reader)->create();
        $shared->households()->attach($household->id, ['can_read' => true]);
        $invitation = CookbookInvitation::factory()->create(['cookbook_id' => $shared->id, 'invited_by_user_id' => $this->user->id]);
        $own = $this->recipe($shared);
        $ownTrashed = $this->recipe($shared, name: 'Alt');
        $ownTrashed->delete();
        $guest = $this->recipe($shared, $reader->author_id, 'Gast');

        $private = $this->cookbook('Privat');
        $privateRecipe = $this->recipe($private, name: 'Geheim');
        $loose = $this->recipe(null, name: 'Ohne Kochbuch');
        $foreign = Cookbook::factory()->create(['author_id' => $reader->author_id, 'name' => 'Fremd']);
        $this->member($foreign, ['can_read' => true, 'can_create' => true], $this->user);
        $contribution = $this->recipe($foreign, name: 'Beitrag');
        $authorId = $this->user->author_id;

        $this->deleteUser();

        $shared->refresh();
        $this->assertSame($heir->author_id, $shared->author_id);
        $this->assertSame('Familie', $shared->name);
        $this->assertTrue($shared->is_public);
        // The new owner holds every grant without a membership row; the others keep theirs.
        $this->assertSame([$reader->id], $shared->members()->pluck('users.id')->all());
        $this->assertTrue($shared->grants($heir->fresh(), 'can_delete'));
        $this->assertTrue($shared->grants($reader->fresh(), 'can_read'));
        $this->assertFalse($shared->grants($reader->fresh(), 'can_update'));
        $this->assertSame([$household->id], $shared->households()->pluck('households.id')->all());
        $this->assertNull($invitation->fresh()?->invited_by_user_id);
        $this->assertNotNull($invitation->fresh());

        // The user's recipes move to the new owner (also trashed ones), the others stay with their author; photos stay.
        $this->assertSame($heir->author_id, $own->fresh()?->author_id);
        $this->assertSame($heir->author_id, Recipe::withTrashed()->find($ownTrashed->id)?->author_id);
        $this->assertTrue(Recipe::withTrashed()->find($ownTrashed->id)->trashed());
        $this->assertSame($reader->author_id, $guest->fresh()?->author_id);
        $this->assertFalse((bool) $own->fresh()->is_public);
        Storage::disk('recipes')->assertExists($own->id.'/photo.jpg');
        Storage::disk('recipes')->assertExists($guest->id.'/photo.jpg');

        // Private data goes; a contribution to someone else's cookbook moves to its author.
        $this->assertNull(Cookbook::withTrashed()->find($private->id));
        $this->assertSame(0, Recipe::withTrashed()->whereKey([$privateRecipe->id, $loose->id])->count());
        Storage::disk('recipes')->assertMissing((string) $privateRecipe->id);
        Storage::disk('recipes')->assertMissing((string) $loose->id);
        $this->assertSame($reader->author_id, $contribution->fresh()?->author_id);

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Author::withTrashed()->find($authorId));
        $this->assertSame(0, $household->users()->whereKey($this->user->id)->count());
    }

    public function test_transfer_deletes_cookbooks_nobody_else_can_take_over(): void
    {
        config(['users.deletion.shared_cookbooks' => 'transfer']);
        $public = $this->cookbook('Öffentlich', public: true);
        $publicRecipe = $this->recipe($public);
        $withoutGrants = $this->cookbook('Ohne Rechte');
        $this->member($withoutGrants, []);
        $trashedMember = $this->cookbook('Gelöschtes Mitglied');
        $this->member($trashedMember, ['can_admin' => true])->delete();
        $trashed = $this->cookbook('Papierkorb');
        $this->member($trashed, ['can_admin' => true]);
        $trashedRecipe = $this->recipe($trashed, name: 'Im Papierkorb');
        $trashed->delete();
        $soloHousehold = $this->cookbook('Nur ich');
        Household::factory()->administeredBy($this->user)->create()->cookbooks()->attach($soloHousehold->id, ['can_read' => true]);

        $this->deleteUser();

        $this->assertSame(0, Cookbook::withTrashed()->whereKey([$public->id, $withoutGrants->id, $trashedMember->id, $trashed->id, $soloHousehold->id])->count());
        $this->assertSame(0, Recipe::withTrashed()->whereKey([$publicRecipe->id, $trashedRecipe->id])->count());
        Storage::disk('recipes')->assertMissing((string) $publicRecipe->id);
        Storage::disk('recipes')->assertMissing((string) $trashedRecipe->id);
    }

    public function test_the_heir_is_ranked_by_grant_then_personal_membership_then_longest_access_then_id(): void
    {
        $deletion = app(UserDeletion::class);

        // Highest grant wins over a longer membership; grants of several shares add up.
        $cookbook = $this->cookbook('Rang');
        $this->member($cookbook, ['can_read' => true, 'can_create' => true, 'can_update' => true]);
        Carbon::setTestNow('2026-12-02 10:00');
        $deleter = $this->member($cookbook, ['can_read' => true, 'can_delete' => true]);
        $this->assertSame($deleter->id, $deletion->heir($cookbook, $this->user)?->id);

        $householdAdmin = User::factory()->create(['admin' => false]);
        $this->member($cookbook, ['can_read' => true], $householdAdmin);
        $household = Household::factory()->administeredBy($this->user)->withMember($householdAdmin)->create();
        $cookbook->households()->attach($household->id, ['can_admin' => true]);
        $this->assertSame($householdAdmin->id, $deletion->heir($cookbook, $this->user)->id);

        // Same grant: personal membership before household access, even when the household access is older.
        $second = $this->cookbook('Zwei');
        Carbon::setTestNow('2026-12-03 10:00');
        $viaHousehold = User::factory()->create(['admin' => false]);
        $other = Household::factory()->administeredBy($this->user)->withMember($viaHousehold)->create();
        $second->households()->attach($other->id, ['can_read' => true]);
        Carbon::setTestNow('2026-12-04 10:00');
        $personal = $this->member($second, ['can_read' => true]);
        $this->assertSame($personal->id, $deletion->heir($second, $this->user)?->id);

        // Same grant and kind: the longest membership, then the lowest id.
        $third = $this->cookbook('Drei');
        $newer = User::factory()->create(['admin' => false]);
        $older = User::factory()->create(['admin' => false]);
        Carbon::setTestNow('2026-12-05 10:00');
        $this->member($third, ['can_read' => true], $older);
        Carbon::setTestNow('2026-12-06 10:00');
        $this->member($third, ['can_read' => true], $newer);
        $this->assertSame($older->id, $deletion->heir($third, $this->user)?->id);

        $fourth = $this->cookbook('Vier');
        $this->member($fourth, ['can_read' => true], $newer);
        $this->member($fourth, ['can_read' => true], $older);
        $this->assertSame(min($older->id, $newer->id), $deletion->heir($fourth, $this->user)?->id);
    }

    public function test_household_access_counts_from_the_later_of_share_and_joining(): void
    {
        $cookbook = $this->cookbook();
        $joinedLater = User::factory()->create(['admin' => false]);
        $joinedEarlier = User::factory()->create(['admin' => false]);
        $first = Household::factory()->administeredBy($this->user)->create();
        $second = Household::factory()->administeredBy($this->user)->create();
        $first->users()->attach($joinedLater->id, ['role' => HouseholdRole::Member->value, 'joined_at' => '2026-12-12 10:00']);
        $second->users()->attach($joinedEarlier->id, ['role' => HouseholdRole::Member->value, 'joined_at' => '2026-12-05 10:00']);
        Carbon::setTestNow('2026-12-10 10:00');
        $cookbook->households()->attach($first->id, ['can_read' => true]);
        Carbon::setTestNow('2026-12-11 10:00');
        $cookbook->households()->attach($second->id, ['can_read' => true]);

        // Access since 12 December (joined after the share) vs. 11 December (shared after joining): the lower id loses.
        $this->assertSame($joinedEarlier->id, app(UserDeletion::class)->heir($cookbook, $this->user)?->id);
    }

    public function test_a_name_the_new_owner_already_uses_gets_a_number(): void
    {
        config(['users.deletion.shared_cookbooks' => 'transfer']);
        $shared = $this->cookbook('Desserts');
        $heir = $this->member($shared, ['can_admin' => true]);
        Cookbook::factory()->create(['author_id' => $heir->author_id, 'name' => 'Desserts']);
        $long = $this->cookbook(str_repeat('a', 100));
        $this->member($long, ['can_admin' => true], $heir);
        Cookbook::factory()->create(['author_id' => $heir->author_id, 'name' => str_repeat('a', 100)]);

        $this->deleteUser();

        $this->assertSame('Desserts (2)', $shared->fresh()?->name);
        $this->assertSame(str_repeat('a', 96).' (2)', $long->fresh()?->name);
    }

    public function test_after_a_transfer_the_new_owner_uses_the_recipes_through_api_and_mcp(): void
    {
        config(['users.deletion.shared_cookbooks' => 'transfer']);
        $shared = $this->cookbook();
        $heir = $this->member($shared, ['can_read' => true]);
        $recipe = $this->recipe($shared, name: 'Rösti');
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Shoppinglist', ['https://shopping.test/callback']);
        DB::table('oauth_access_tokens')->insert(['id' => Str::random(80), 'user_id' => $this->user->id, 'client_id' => $client->getKey(), 'revoked' => false, 'created_at' => now()]);

        $this->deleteUser();

        $this->assertSame(0, DB::table('oauth_access_tokens')->where('user_id', $this->user->id)->count());

        Passport::actingAs($heir->fresh());
        $this->getJson('/api/recipes/'.$recipe->id)->assertOk()->assertJsonPath('data.name', 'Rösti');

        $aiClient = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude Code', ['http://localhost:33418/callback'], confidential: false);
        McpGrant::query()->create(['user_id' => $heir->id, 'oauth_client_id' => $aiClient->getKey(), 'permissions' => [McpPermission::Read->value]]);
        Passport::actingAs($heir->fresh(), [Registrar::OAUTH_SCOPE], 'api', $aiClient);
        RecipesServer::tool(GetRecipeTool::class, ['id' => $recipe->id])->assertOk()->assertSee('Rösti');
    }
}
