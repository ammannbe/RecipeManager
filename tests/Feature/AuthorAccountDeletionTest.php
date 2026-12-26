<?php

namespace Tests\Feature;

use App\Filament\Resources\Authors\Pages\EditAuthor;
use App\Models\Author;
use App\Models\Cookbook;
use App\Models\Household;
use App\Models\Recipe;
use App\Models\User;
use App\Services\CookbookSharing;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Delete account permanently" on the author page (App\Filament\Resources\Authors\DeleteAccountAction) next to
 * the reversible "Move to trash".
 */
class AuthorAccountDeletionTest extends TestCase
{
    private User $admin;

    private User $user;

    private User $member;

    private Cookbook $shared;

    private Cookbook $private;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('recipes');
        $this->admin = User::factory()->create(['admin' => true]);
        $this->user = User::factory()->create(['admin' => false]);
        $this->member = User::factory()->create(['admin' => false]);

        $this->shared = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Familie']);
        app(CookbookSharing::class)->addMember($this->shared, $this->member, ['can_read' => true, 'can_update' => true]);
        Recipe::factory()->count(2)->create(['cookbook_id' => $this->shared->id, 'author_id' => $this->user->author_id]);
        $this->private = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Privat']);
        Recipe::factory()->create(['cookbook_id' => $this->private->id, 'author_id' => $this->user->author_id]);
        Recipe::factory()->create(['cookbook_id' => null, 'author_id' => $this->user->author_id, 'name' => 'Ohne Kochbuch']);
        $foreign = Cookbook::factory()->create(['author_id' => $this->member->author_id, 'name' => 'Fremd']);
        Recipe::factory()->create(['cookbook_id' => $foreign->id, 'author_id' => $this->user->author_id, 'name' => 'Beitrag']);

        $this->actingAs($this->admin);
    }

    private function page(?Author $author = null): mixed
    {
        return Livewire::test(EditAuthor::class, ['record' => ($author ?? $this->user->author)->getKey()]);
    }

    public function test_the_dialog_defaults_to_the_setting_and_lists_what_happens(): void
    {
        $this->page()
            ->assertActionVisible('deleteAccount')
            ->mountAction('deleteAccount')
            ->assertSchemaStateSet(['shared_cookbooks' => 'delete'])
            ->assertMountedActionModalSee([
                'Shared cookbooks',
                'Deleted permanently with their photos: 2 cookbooks and 4 recipes',
                'Of these shared with other users or households: 1 cookbook',
                'Moved to the cookbook owner: 1 recipe of the user',
                'nothing can be restored',
            ])
            ->fillForm(['shared_cookbooks' => 'transfer'])
            ->assertMountedActionModalSee([
                'Handed over to another member: 1 shared cookbook with 2 recipes',
                'Deleted permanently with their photos: 1 cookbook and 2 recipes',
            ]);

        config(['users.deletion.shared_cookbooks' => 'transfer']);

        $this->page()->mountAction('deleteAccount')->assertSchemaStateSet(['shared_cookbooks' => 'transfer']);
        $this->assertNotNull($this->user->fresh());
    }

    public function test_hand_over_chosen_in_the_dialog_wins_over_the_delete_setting(): void
    {
        $authorId = $this->user->author_id;

        $this->page()
            ->callAction('deleteAccount', data: ['shared_cookbooks' => 'transfer'])
            ->assertHasNoActionErrors()
            ->assertRedirect();

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Author::withTrashed()->find($authorId));
        $this->assertSame($this->member->author_id, $this->shared->fresh()?->author_id);
        $this->assertSame(2, Recipe::query()->where('cookbook_id', $this->shared->id)->where('author_id', $this->member->author_id)->count());
        $this->assertNull(Cookbook::withTrashed()->find($this->private->id));
        $this->assertNull(Recipe::withTrashed()->where('name', 'Ohne Kochbuch')->first());
        $this->assertSame($this->member->author_id, Recipe::query()->where('name', 'Beitrag')->value('author_id'));
    }

    public function test_delete_chosen_in_the_dialog_wins_over_the_transfer_setting(): void
    {
        config(['users.deletion.shared_cookbooks' => 'transfer']);

        $this->page()
            ->callAction('deleteAccount', data: ['shared_cookbooks' => 'delete'])
            ->assertHasNoActionErrors();

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Cookbook::withTrashed()->find($this->shared->id));
        $this->assertSame(0, Recipe::withTrashed()->where('cookbook_id', $this->shared->id)->count());
        $this->assertNotNull($this->member->fresh());
    }

    public function test_unknown_choices_are_refused(): void
    {
        $this->page()
            ->callAction('deleteAccount', data: ['shared_cookbooks' => 'archive'])
            ->assertHasActionErrors(['shared_cookbooks']);

        $this->assertNotNull($this->user->fresh());
    }

    public function test_move_to_trash_stays_a_reversible_soft_delete(): void
    {
        $this->page()
            ->assertActionHasLabel('delete', 'Move to trash')
            ->assertActionHidden('forceDelete')
            ->callAction('delete');

        $this->assertTrue($this->user->author()->withTrashed()->first()?->trashed());
        $this->assertNotNull($this->user->fresh());
        $this->assertNotNull(Cookbook::withTrashed()->find($this->shared->id));
    }

    public function test_a_trashed_author_or_user_can_still_be_deleted_for_good(): void
    {
        $author = $this->user->author;
        $author->delete();
        $this->user->delete();

        $this->page($author)
            ->assertActionVisible('deleteAccount')
            ->assertActionVisible('restore')
            ->assertActionHidden('forceDelete')
            ->callAction('deleteAccount', data: ['shared_cookbooks' => 'delete'])
            ->assertHasNoActionErrors();

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Author::withTrashed()->find($author->id));
        $this->assertSame(0, Recipe::withTrashed()->where('author_id', $author->id)->count());
    }

    public function test_the_action_is_hidden_for_the_own_account_authors_without_user_and_non_admins(): void
    {
        $this->page($this->admin->author)->assertActionHidden('deleteAccount');

        $withoutUser = Author::factory()->create();
        $this->page($withoutUser)->assertActionHidden('deleteAccount');
        $withoutUser->delete();
        $this->page($withoutUser)->assertActionVisible('forceDelete');

        // Non-admins never reach the author pages.
        $this->actingAs($this->member);
        $this->get('/admin/authors/'.$this->member->author_id.'/edit')->assertForbidden();
    }

    public function test_household_shares_count_as_shared_and_go_to_a_household_member(): void
    {
        $neighbour = User::factory()->create(['admin' => false]);
        $cookbook = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Haushalt']);
        Household::factory()->administeredBy($this->user)->withMember($neighbour)->create()->cookbooks()->attach($cookbook->id, ['can_read' => true]);

        $this->page()
            ->mountAction('deleteAccount')
            ->fillForm(['shared_cookbooks' => 'transfer'])
            ->assertMountedActionModalSee('Handed over to another member: 2 shared cookbooks with 2 recipes')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame($neighbour->author_id, $cookbook->fresh()?->author_id);
    }
}
