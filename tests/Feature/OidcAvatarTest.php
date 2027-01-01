<?php

namespace Tests\Feature;

use App\Auth\OidcAccount;
use App\Auth\OidcAvatar;
use App\Auth\OidcLogin;
use App\Filament\Auth\EditProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Tests\Feature\Concerns\MocksOidcProvider;
use Tests\TestCase;

/**
 * Profile picture from the OIDC provider's `picture` claim (App\Auth\OidcAvatar, users.avatar_url).
 */
class OidcAvatarTest extends TestCase
{
    use MocksOidcProvider;

    private const PICTURE = 'https://login.example.com/api/users/sub-123/profile-picture.png';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.oidc.base_url' => 'https://login.example.com',
            'login.oidc.enabled' => true,
            'login.oidc.label' => 'Pocket ID',
            'login.oidc.registration' => true,
            'login.oidc.required_group' => null,
        ]);

        Filament::setCurrentPanel('app');
    }

    private function resolve(mixed $picture, ?User $linkTo = null): User
    {
        $claims = $picture === false ? [] : ['picture' => $picture];

        return app(OidcLogin::class)->resolve($this->identity($claims), $linkTo);
    }

    private function stored(User $user): User
    {
        return User::query()->findOrFail($user->id);
    }

    public function test_the_picture_is_stored_on_sign_in(): void
    {
        $this->signIn(['picture' => self::PICTURE])->assertRedirect();

        $user = User::query()->where('oidc_sub', 'sub-123')->firstOrFail();
        $this->assertSame(self::PICTURE, $user->avatar_url);
        $this->assertSame(self::PICTURE, $user->avatarUrl());
        $this->assertSame(self::PICTURE, $user->getFilamentAvatarUrl());
    }

    public function test_the_picture_is_stored_when_linking_from_the_profile(): void
    {
        $user = User::factory()->create(['email' => 'different@example.com']);
        $provider = $this->provider();
        $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://login.example.com/authorize'));
        $provider->shouldReceive('user')->andReturn($this->identity(['picture' => self::PICTURE]));

        $this->actingAs($user)->withSession(['oidc.password_confirmed_at' => now()->getTimestamp()])
            ->get(route('oidc.redirect', ['link' => 1]));
        $this->get(route('oidc.callback'))->assertRedirect();

        $user->refresh();
        $this->assertSame('sub-123', $user->oidc_sub);
        $this->assertSame(self::PICTURE, $user->avatar_url);
    }

    public function test_the_picture_is_stored_when_linking_by_e_mail(): void
    {
        $user = User::factory()->create(['email' => 'cook@example.com']);

        $this->resolve(self::PICTURE);

        $this->assertSame(self::PICTURE, $this->stored($user)->avatar_url);
    }

    public function test_the_picture_is_refreshed_and_cleared_on_the_next_sign_ins(): void
    {
        $user = User::factory()->linked()->create(['email' => 'cook@example.com']);

        $this->resolve(self::PICTURE);
        $this->assertSame(self::PICTURE, $this->stored($user)->avatar_url);

        $this->resolve(self::PICTURE.'?v=2');
        $this->assertSame(self::PICTURE.'?v=2', $this->stored($user)->avatar_url);

        // The person removed the picture: the claim is missing or empty.
        $this->resolve(false);
        $this->assertNull($this->stored($user)->avatar_url);

        $this->resolve(self::PICTURE);
        $this->resolve('');
        $this->assertNull($this->stored($user)->avatar_url);
    }

    public function test_pictures_outside_the_issuer_host_are_ignored(): void
    {
        $user = User::factory()->linked()->create(['email' => 'cook@example.com', 'avatar_url' => self::PICTURE]);

        foreach ([
            'https://evil.example.net/profile-picture.png',
            'https://login.example.com.evil.net/p.png',
            'https://user:pass@login.example.com/p.png',
            'http://login.example.com/api/users/sub-123/profile-picture.png',
            'javascript:alert(1)',
            'data:image/png;base64,AAAA',
            '//login.example.com/p.png',
            "https://login.example.com/p\n.png",
            'https://login.example.com/'.str_repeat('a', OidcAvatar::MAX_LENGTH),
            ['https://login.example.com/p.png'],
            42,
        ] as $picture) {
            $this->resolve(self::PICTURE);
            $this->resolve($picture);

            $this->assertNull($this->stored($user)->avatar_url, 'Accepted: '.json_encode($picture));
        }
    }

    public function test_the_host_comparison_ignores_case(): void
    {
        $this->assertSame('https://LOGIN.example.com/p.png', OidcAvatar::accept('https://LOGIN.example.com/p.png'));
    }

    public function test_without_a_configured_issuer_no_picture_is_accepted(): void
    {
        config(['services.oidc.base_url' => null]);

        $this->assertNull(OidcAvatar::accept(self::PICTURE));
    }

    public function test_unlinking_clears_the_picture(): void
    {
        $user = User::factory()->linked()->create(['avatar_url' => self::PICTURE]);

        app(OidcAccount::class)->unlink($user, 'new-secret-password');

        $this->assertNull($this->stored($user)->avatar_url);
    }

    public function test_a_user_without_sso_has_no_picture(): void
    {
        $user = User::factory()->create();

        $this->assertNull($user->avatarUrl());
        $this->assertNull($user->getFilamentAvatarUrl());

        // Even a leftover value is not shown for an unlinked account.
        $user->forceFill(['avatar_url' => self::PICTURE])->save();
        $this->assertNull($this->stored($user)->avatarUrl());
    }

    public function test_the_picture_cannot_be_set_through_mass_assignment(): void
    {
        $user = User::factory()->linked()->create();

        $user->update(['avatar_url' => self::PICTURE]);

        $this->assertNull($this->stored($user)->avatar_url);
        $this->assertArrayNotHasKey('avatar_url', $this->stored($user)->toArray());
    }

    public function test_the_user_menu_shows_the_picture_with_a_fallback(): void
    {
        $user = User::factory()->linked()->create(['avatar_url' => self::PICTURE]);

        $this->actingAs($user)->get(EditProfile::getUrl(panel: 'app'))
            ->assertOk()
            ->assertSee('src="'.self::PICTURE.'"', false)
            ->assertSee('referrerpolicy="no-referrer"', false)
            ->assertSee('loading="lazy"', false)
            ->assertSee('onerror="this.onerror=null;this.src=', false);
    }

    public function test_the_profile_shows_the_picture_and_where_to_change_it(): void
    {
        config([
            'households.account_manager.url' => 'https://konto.example.com',
            'households.account_manager.label' => 'Narrenhaus Konto',
        ]);
        $this->actingAs(User::factory()->linked()->create(['avatar_url' => self::PICTURE]));

        Livewire::test(EditProfile::class)
            ->assertSeeHtml('data-profile-avatar')
            ->assertSeeHtml('src="'.self::PICTURE.'"')
            ->assertSee('Profile picture')
            ->assertSee('You change it in')
            ->assertSeeHtml('href="https://konto.example.com/profile"');
    }

    public function test_the_profile_without_picture_shows_the_initials(): void
    {
        $this->actingAs(User::factory()->linked()->create());

        Livewire::test(EditProfile::class)
            ->assertSeeHtml('data-profile-avatar')
            ->assertSee('You can add one in')
            ->assertDontSeeHtml('onerror=');
    }

    public function test_the_service_worker_leaves_the_cross_origin_picture_alone(): void
    {
        // No opaque cache entries: requests to other origins (the provider's picture) never reach a cache.
        $this->get('/sw.js')->assertOk()->assertSee('if (url.origin !== self.location.origin) {', false);
    }

    public function test_the_profile_of_a_local_account_has_no_picture(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(EditProfile::class)->assertDontSeeHtml('data-profile-avatar');
    }
}
