<?php

namespace Tests\Feature;

use App\Models\Cookbook;
use App\Models\Household;
use App\Models\Recipe;
use App\Models\User;
use App\Services\CookbookSharing;
use App\Support\Offline;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Offline reading: service worker script, cache markers, per-user key, offline page and the recipes a device keeps.
 * The worker's own logic (resources/js/service-worker.js) runs in the browser and is not covered here.
 */
class OfflineTest extends TestCase
{
    private function recipe(User $owner, ?Cookbook $cookbook = null, string $name = 'Zopf', bool $public = false): Recipe
    {
        return Recipe::factory()->create([
            'author_id' => $owner->author_id,
            'cookbook_id' => $cookbook?->id,
            'name' => $name,
            'is_public' => $public,
        ]);
    }

    public function test_the_service_worker_is_served_without_session_and_imports_the_push_handlers(): void
    {
        $response = $this->get('/sw.js')->assertOk();

        $this->assertStringStartsWith('text/javascript', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertNull($response->headers->get(Offline::USER_HEADER));

        $script = (string) $response->getContent();
        $this->assertStringContainsString("importScripts('/push-sw.js')", $script);
        $this->assertStringNotContainsString('__VERSION__', $script);
        $this->assertStringNotContainsString("'__PRECACHE__'", $script);
        $this->assertStringContainsString('const SETTINGS = {"enabled":true', $script);
        $this->assertStringContainsString('const PRECACHE = ["/offline","/site.webmanifest"', $script);

        foreach (Offline::precache() as $file) {
            if (str_starts_with($file, '/build/')) {
                $this->assertFileExists(public_path(ltrim($file, '/')));
            }
        }
    }

    public function test_the_kill_switch_turns_caching_off_but_keeps_push(): void
    {
        config(['offline.enabled' => false]);

        $script = (string) $this->get('/sw.js')->assertOk()->getContent();

        $this->assertStringContainsString('const SETTINGS = {"enabled":false', $script);
        $this->assertStringContainsString("importScripts('/push-sw.js')", $script);
        $this->assertNull($this->get('/')->headers->get(Offline::CACHE_HEADER));
    }

    public function test_the_version_changes_with_the_settings(): void
    {
        $version = fn (): string => (string) preg_replace('/^.*const VERSION = "([^"]+)".*$/s', '$1', (string) $this->get('/sw.js')->getContent());

        $before = $version();
        config(['offline.photos' => 10]);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $before);
        $this->assertNotSame($before, $version());
    }

    public function test_responses_name_the_user_with_a_keyed_hash(): void
    {
        $this->get('/')->assertHeader(Offline::USER_HEADER, 'guest');

        $user = User::factory()->create();
        $other = User::factory()->create();
        $key = Offline::userKey($user);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{20}$/', $key);
        $this->assertNotSame($key, Offline::userKey($other));
        $this->assertStringNotContainsString((string) $user->id, $key);

        $this->actingAs($user)->get('/')->assertHeader(Offline::USER_HEADER, $key)->assertSee('content="'.$key.'"', false);
        // Panel pages too, so a sign-out or another account in the backend clears the device's copies.
        $this->actingAs($user)->get('/admin')->assertHeader(Offline::USER_HEADER, $key);
    }

    public function test_only_recipe_pages_list_calendar_and_photos_are_marked_cacheable(): void
    {
        Storage::fake('recipes');
        $user = User::factory()->create(['admin' => false]);
        $recipe = $this->recipe($user, public: true);
        Storage::disk('recipes')->put($recipe->id.'/photo.jpg', 'binary');
        $recipe->forceFill(['photos' => [['path' => 'photo.jpg']]])->save();

        $this->get('/')->assertHeader(Offline::CACHE_HEADER, 'page');
        $this->get('/season')->assertHeader(Offline::CACHE_HEADER, 'page');
        $page = $this->get('/recipes/'.$recipe->id)->assertHeader(Offline::CACHE_HEADER, 'page');
        $this->assertSame(Offline::recipeVersion($recipe->fresh()), $page->headers->get(Offline::VERSION_HEADER));
        $this->get('/recipes/'.$recipe->id.'/photos/photo.jpg')->assertOk()->assertHeader(Offline::CACHE_HEADER, 'photo');

        // Not found or not visible: nothing to keep.
        $private = $this->recipe($user, name: 'Geheim');
        $this->get('/recipes/'.$private->id)->assertNotFound()->assertHeaderMissing(Offline::CACHE_HEADER);

        $this->actingAs($user);
        $this->get('/admin')->assertHeaderMissing(Offline::CACHE_HEADER);
        $this->get('/offline')->assertHeaderMissing(Offline::CACHE_HEADER);
        $this->getJson('/offline/recipes')->assertHeaderMissing(Offline::CACHE_HEADER);
        Passport::actingAs($user);
        $this->getJson('/api/user')->assertOk()->assertHeaderMissing(Offline::CACHE_HEADER);
    }

    public function test_the_version_follows_the_recipe_and_the_language(): void
    {
        $recipe = $this->recipe(User::factory()->create());
        $version = Offline::recipeVersion($recipe);

        $this->travel(1)->minute();
        $recipe->touch();
        $this->assertNotSame($version, $changed = Offline::recipeVersion($recipe));

        app()->setLocale(app()->getLocale() === 'de' ? 'en' : 'de');
        $this->assertNotSame($changed, Offline::recipeVersion($recipe));
    }

    public function test_the_offline_page_holds_no_user_data(): void
    {
        $user = User::factory()->create(['email' => 'cook@example.ch']);
        $user->author->update(['name' => 'Köchin Erika']);

        $response = $this->actingAs($user)->get('/offline')->assertOk()->assertSee('data-offline-page', false);

        $response->assertDontSee('cook@example.ch')
            ->assertDontSee('Köchin Erika')
            ->assertDontSee('name="offline-user"', false)
            ->assertDontSee(Offline::userKey($user))
            ->assertDontSee('/admin"', false);
    }

    public function test_guests_get_no_recipe_list(): void
    {
        $this->getJson('/offline/recipes')->assertNotFound();

        config(['offline.enabled' => false]);
        $this->actingAs(User::factory()->create())->getJson('/offline/recipes')->assertNotFound();
    }

    public function test_a_device_keeps_own_and_shared_recipes_only(): void
    {
        Storage::fake('recipes');
        $user = User::factory()->create(['admin' => false]);
        $friend = User::factory()->create(['admin' => false]);
        $stranger = User::factory()->create(['admin' => false]);

        $own = $this->recipe($user, name: 'Eigenes');
        $ownCookbook = Cookbook::factory()->create(['author_id' => $user->author_id, 'name' => 'Meins']);
        $guestInOwn = $this->recipe($friend, $ownCookbook, 'Gast im eigenen Kochbuch');
        $shared = Cookbook::factory()->create(['author_id' => $friend->author_id, 'name' => 'Geteilt']);
        app(CookbookSharing::class)->addMember($shared, $user, ['can_read' => true]);
        $sharedRecipe = $this->recipe($friend, $shared, 'Geteiltes');
        $viaHousehold = Cookbook::factory()->create(['author_id' => $stranger->author_id, 'name' => 'Haushalt']);
        Household::factory()->administeredBy($stranger)->withMember($user)->create()->cookbooks()->attach($viaHousehold->id, ['can_read' => true]);
        $householdRecipe = $this->recipe($stranger, $viaHousehold, 'Haushaltsrezept');

        $foreignPrivate = $this->recipe($stranger, name: 'Fremd privat');
        $foreignPublic = $this->recipe($stranger, name: 'Fremd öffentlich', public: true);
        $noRead = Cookbook::factory()->create(['author_id' => $friend->author_id, 'name' => 'Ohne Lesen']);
        app(CookbookSharing::class)->addMember($noRead, $user, []);
        $unreadable = $this->recipe($friend, $noRead, 'Nicht lesbar');
        $trashed = $this->recipe($user, name: 'Papierkorb');
        $trashed->delete();

        Storage::disk('recipes')->put($own->id.'/a.jpg', 'binary');
        Storage::disk('recipes')->put($own->id.'/b.jpg', 'binary');
        $own->forceFill(['photos' => [['path' => 'a.jpg'], ['path' => 'b.jpg']]])->save();

        $data = $this->actingAs($user)->getJson('/offline/recipes')->assertOk()
            ->assertHeader(Offline::USER_HEADER, Offline::userKey($user))
            ->json();

        $this->assertSame(Offline::userKey($user), $data['user']);
        $this->assertSame(['/', '/season'], $data['pages']);
        $urls = array_column($data['recipes'], 'url');
        $expected = collect([$own, $guestInOwn, $sharedRecipe, $householdRecipe])->map(fn (Recipe $recipe): string => '/recipes/'.$recipe->id);
        $this->assertEqualsCanonicalizing($expected->all(), $urls);

        foreach ([$foreignPrivate, $foreignPublic, $unreadable, $trashed] as $missing) {
            $this->assertNotContains('/recipes/'.$missing->id, $urls);
        }

        $entry = array_column($data['recipes'], null, 'url')['/recipes/'.$own->id];
        $this->assertSame(['/recipes/'.$own->id.'/photos/a.jpg'], $entry['photos']);
        $this->assertSame(Offline::recipeVersion($own->fresh()), $entry['version']);
    }

    public function test_the_list_is_limited_to_the_newest_changes(): void
    {
        config(['offline.recipes' => 2]);
        $user = User::factory()->create(['admin' => false]);
        $old = $this->recipe($user, name: 'Alt');
        $this->travel(1)->minute();
        $middle = $this->recipe($user, name: 'Mitte');
        $this->travel(1)->minute();
        $new = $this->recipe($user, name: 'Neu');

        $urls = array_column($this->actingAs($user)->getJson('/offline/recipes')->json('recipes'), 'url');

        $this->assertSame(['/recipes/'.$new->id, '/recipes/'.$middle->id], $urls);
        $this->assertNotContains('/recipes/'.$old->id, $urls);
    }

    public function test_pages_register_the_worker_and_the_push_toggle_uses_it(): void
    {
        $this->get('/')->assertSee('<meta name="offline-worker" content="/sw.js">', false)->assertSee('data-offline-notice', false);

        $toggle = (string) file_get_contents(resource_path('views/filament/push-toggle.blade.php'));
        $this->assertStringContainsString("route('offline.worker'", $toggle);
        $this->assertStringNotContainsString("register('/push-sw.js'", $toggle);
    }

    public function test_the_manifest_is_installable(): void
    {
        /** @var array<string, mixed> $manifest */
        $manifest = json_decode((string) file_get_contents(public_path('site.webmanifest')), true);

        $this->assertSame(['/', '/', '/', 'standalone'], [$manifest['id'], $manifest['start_url'], $manifest['scope'], $manifest['display']]);
        $this->assertNotEmpty($manifest['icons']);
    }
}
