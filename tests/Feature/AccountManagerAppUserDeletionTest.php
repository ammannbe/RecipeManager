<?php

namespace Tests\Feature;

use App\Models\AccountManagerWebhookEvent;
use App\Models\Author;
use App\Models\Cookbook;
use App\Models\Household;
use App\Models\Recipe;
use App\Models\User;
use App\Services\CookbookSharing;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * app_user.deleted: a moderator or admin of the AccountManager deletes a reported local user (no OIDC link) of this
 * app, answered synchronously (contract: AccountManager docs/SERVICE-USERS-API.md).
 */
class AccountManagerAppUserDeletionTest extends TestCase
{
    private const SECRET = 'f00dbabe00000000000000000000000000000000000000000000000000000000';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-26 10:00');

        // Only the user reports open the webhook here (no households, entitlements or announcements).
        config([
            'households.account_manager' => [
                'url' => 'https://account-manager.test',
                'key' => 'recipes',
                'secret' => self::SECRET,
                'report_shares' => false,
                'report_users' => true,
            ],
            'users.deletion.shared_cookbooks' => 'delete',
        ]);

        Http::fake(fn () => Http::response(['ok' => true]));
        Mail::fake();

        $this->user = User::factory()->create(['email' => 'reported@example.com']);
        // The last admin is a different account, so the reported user is deletable.
        User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
     * @return TestResponse<Response>
     */
    private function webhook(array $data, array $options = []): TestResponse
    {
        $body = (string) json_encode([
            'event_id' => $options['event_id'] ?? (string) Str::uuid(),
            'type' => 'app_user.deleted',
            'occurred_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES);
        $timestamp = (string) ($options['timestamp'] ?? now()->getTimestamp());
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $options['secret'] ?? self::SECRET);

        return $this->call('POST', '/api/account-manager/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ACCOUNT_MANAGER_TIMESTAMP' => $timestamp,
            'HTTP_X_ACCOUNT_MANAGER_SIGNATURE' => $options['signature'] ?? $signature,
        ], content: $body);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function data(?User $user = null, ?string $email = 'reported@example.com', array $extra = []): array
    {
        return ['user' => ['external_id' => (string) ($user ?? $this->user)->id, 'email' => $email]] + $extra;
    }

    public function test_a_local_user_is_deleted_with_their_private_recipes(): void
    {
        $other = User::factory()->create();
        $own = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Privat']);
        $ownRecipe = Recipe::factory()->create(['cookbook_id' => $own->id, 'author_id' => $this->user->author_id, 'name' => 'Privates Rezept']);
        $loose = Recipe::factory()->create(['cookbook_id' => null, 'author_id' => $this->user->author_id, 'name' => 'Ohne Kochbuch']);
        $foreign = Cookbook::factory()->create(['author_id' => $other->author_id, 'name' => 'Fremd']);
        app(CookbookSharing::class)->addMember($foreign, $this->user, ['can_read' => true, 'can_create' => true]);
        $contributed = Recipe::factory()->create(['cookbook_id' => $foreign->id, 'author_id' => $this->user->author_id, 'name' => 'Beitrag']);
        $authorId = $this->user->author_id;
        $eventId = (string) Str::uuid();
        $log = Log::spy();

        // E-mail compared case-insensitively.
        $this->webhook($this->data(email: 'Reported@Example.com'), ['event_id' => $eventId])
            ->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Author::withTrashed()->find($authorId));
        $this->assertNull(Cookbook::withTrashed()->find($own->id));
        $this->assertSame(0, Recipe::withTrashed()->whereKey([$ownRecipe->id, $loose->id])->count());
        $this->assertSame($other->author_id, $contributed->fresh()?->author_id);
        $this->assertNotNull($other->fresh());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        $log->shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => str_contains($message, 'app_user.deleted')
            && $context['user_id'] === $this->user->id
            && $context['event_id'] === $eventId
            && ! str_contains((string) json_encode($context), 'example.com'));
    }

    public function test_the_deletion_is_reported_to_the_account_manager(): void
    {
        $this->webhook($this->data())->assertOk()->assertExactJson(['result' => 'deleted']);

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'DELETE'
            && $request->url() === 'https://account-manager.test/api/service-users/'.$this->user->id);
    }

    public function test_unknown_users_are_not_found(): void
    {
        $this->webhook(['user' => ['external_id' => '999999', 'email' => null]])->assertOk()->assertExactJson(['result' => 'not_found']);
        $this->webhook(['user' => ['external_id' => 'not-a-number']])->assertOk()->assertExactJson(['result' => 'not_found']);

        $this->assertNotNull($this->user->fresh());
    }

    public function test_a_replayed_event_never_deletes_again(): void
    {
        $eventId = (string) Str::uuid();
        $this->webhook($this->data(), ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'deleted']);

        // Even if the id were taken again, a replay is decided by the event id first.
        $next = User::factory()->create(['email' => 'next@example.com']);
        $this->webhook($this->data($next, 'next@example.com'), ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'not_found']);
        $this->assertNotNull($next->fresh());
    }

    public function test_a_user_in_the_trash_is_deleted_for_good(): void
    {
        $recipe = Recipe::factory()->create(['cookbook_id' => null, 'author_id' => $this->user->author_id, 'name' => 'Im Papierkorb']);
        $this->user->delete();
        $this->assertSoftDeleted($this->user);

        $this->webhook($this->data())->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Recipe::withTrashed()->find($recipe->id));
    }

    public function test_a_different_email_is_a_mismatch(): void
    {
        $this->webhook($this->data(email: 'someone@example.com'))->assertStatus(409)
            ->assertExactJson(['result' => 'refused', 'reason' => 'mismatch']);

        $this->assertNotNull($this->user->fresh());
    }

    public function test_a_missing_email_is_no_mismatch(): void
    {
        $this->webhook(['user' => ['external_id' => (string) $this->user->id]])->assertOk()->assertExactJson(['result' => 'deleted']);
    }

    public function test_linked_users_are_refused(): void
    {
        $linked = User::factory()->linked('sub-linked')->create(['email' => 'linked@example.com']);

        $this->webhook($this->data($linked, 'linked@example.com'))->assertStatus(409)
            ->assertExactJson(['result' => 'refused', 'reason' => 'linked']);

        $this->assertNotNull($linked->fresh());
    }

    public function test_emergency_admins_and_the_last_admin_are_protected(): void
    {
        // An unlinked admin is the emergency password access (also with AUTH_LOCAL_ENABLED=false).
        $emergency = User::factory()->admin()->create(['email' => 'emergency@example.com']);
        $this->webhook($this->data($emergency, 'emergency@example.com'))->assertStatus(409)
            ->assertExactJson(['result' => 'refused', 'reason' => 'protected']);

        User::query()->whereKeyNot($emergency->id)->where('admin', true)->delete();
        $this->assertSame(1, User::query()->admins()->count());
        $this->webhook($this->data($emergency, 'emergency@example.com'))->assertStatus(409)
            ->assertExactJson(['result' => 'refused', 'reason' => 'protected']);

        $this->assertNotNull($emergency->fresh());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusalOrder(): array
    {
        return [
            'mismatch before linked' => ['linked', 'mismatch'],
            'mismatch before protected' => ['admin', 'mismatch'],
            'linked before protected' => ['linked admin', 'linked'],
        ];
    }

    #[DataProvider('refusalOrder')]
    public function test_refusals_are_checked_in_order(string $kind, string $reason): void
    {
        $factory = User::factory();
        $factory = str_contains($kind, 'linked') ? $factory->linked('sub-'.Str::random(6)) : $factory;
        $factory = str_contains($kind, 'admin') ? $factory->admin() : $factory;
        $target = $factory->create(['email' => 'target@example.com']);
        $email = $reason === 'mismatch' ? 'other@example.com' : 'target@example.com';

        $this->webhook($this->data($target, $email))->assertStatus(409)
            ->assertExactJson(['result' => 'refused', 'reason' => $reason]);
    }

    public function test_a_refused_event_can_be_decided_again(): void
    {
        $eventId = (string) Str::uuid();

        $this->webhook($this->data(email: 'wrong@example.com'), ['event_id' => $eventId])->assertStatus(409);
        $this->assertSame(0, AccountManagerWebhookEvent::query()->count());

        $this->webhook($this->data(), ['event_id' => $eventId])->assertOk()->assertExactJson(['result' => 'deleted']);
    }

    public function test_wrong_signatures_old_events_and_invalid_data_are_rejected(): void
    {
        $this->webhook($this->data(), ['secret' => 'wrong'])->assertUnauthorized();
        $this->webhook($this->data(), ['timestamp' => now()->subSeconds(301)->getTimestamp()])->assertUnauthorized();
        $this->webhook(['user' => ['email' => 'reported@example.com']])->assertUnprocessable();
        $this->webhook(['user' => ['external_id' => 42]])->assertUnprocessable();

        $this->assertNotNull($this->user->fresh());
        $this->assertSame(0, AccountManagerWebhookEvent::query()->count());
    }

    public function test_the_webhook_is_closed_without_an_account_manager_integration(): void
    {
        config(['households.account_manager.report_users' => false]);

        $this->webhook($this->data())->assertNotFound();
        $this->assertNotNull($this->user->fresh());
    }

    /**
     * @return array<string, array{string, mixed, bool}>
     */
    public static function sharedContent(): array
    {
        return [
            'transfer chosen, setting delete' => ['delete', 'transfer', true],
            'delete chosen, setting transfer' => ['transfer', 'delete', false],
            'absent, setting transfer' => ['transfer', null, true],
            'absent, setting delete' => ['delete', null, false],
            'unknown, setting transfer' => ['transfer', 'archive', true],
        ];
    }

    #[DataProvider('sharedContent')]
    public function test_shared_cookbooks_follow_shared_content_before_the_setting(string $setting, ?string $choice, bool $handedOver): void
    {
        config(['users.deletion.shared_cookbooks' => $setting]);
        $member = User::factory()->create();
        $householdMember = User::factory()->create();
        $shared = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Geteilt']);
        app(CookbookSharing::class)->addMember($shared, $member, ['can_read' => true]);
        $recipe = Recipe::factory()->create(['cookbook_id' => $shared->id, 'author_id' => $this->user->author_id, 'name' => 'Bleibt']);
        $viaHousehold = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Haushalt']);
        Household::factory()->administeredBy($this->user)->withMember($householdMember)->create()
            ->cookbooks()->attach($viaHousehold->id, ['can_read' => true]);
        $private = Cookbook::factory()->create(['author_id' => $this->user->author_id, 'name' => 'Privat']);

        $this->webhook($this->data(extra: $choice === null ? [] : ['shared_content' => $choice]))
            ->assertOk()->assertExactJson(['result' => 'deleted']);

        $this->assertNull(User::withTrashed()->find($this->user->id));
        $this->assertNull(Cookbook::withTrashed()->find($private->id));

        if ($handedOver) {
            $this->assertSame($member->author_id, $shared->fresh()?->author_id);
            $this->assertSame($member->author_id, $recipe->fresh()?->author_id);
            $this->assertSame($householdMember->author_id, $viaHousehold->fresh()?->author_id);
        } else {
            $this->assertNull(Cookbook::withTrashed()->find($shared->id));
            $this->assertNull(Recipe::withTrashed()->find($recipe->id));
            $this->assertNull(Cookbook::withTrashed()->find($viaHousehold->id));
        }
    }
}
