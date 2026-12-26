<?php

namespace App\Support;

use App\Models\Recipe;
use App\Models\User;
use App\Services\Season;
use Illuminate\Support\Facades\File;

/**
 * Offline reading (service worker /sw.js, resources/js/service-worker.js, config/offline.php).
 *
 * Every web and panel response names the signed-in user of the request in X-Offline-User (a keyed hash, "guest" for
 * guests): the service worker keeps the cached pages per user and deletes the others' when it changes (sign-out,
 * another account, access blocked by the AccountManager). Only responses marked with X-Offline-Cache (recipe pages,
 * the recipe list, the season calendar, recipe photos) are cached; never the panel, the API, OAuth or MCP.
 */
class Offline
{
    public const USER_HEADER = 'X-Offline-User';

    public const CACHE_HEADER = 'X-Offline-Cache';

    public const VERSION_HEADER = 'X-Offline-Version';

    public const GUEST = 'guest';

    public static function enabled(): bool
    {
        return (bool) config('offline.enabled');
    }

    /**
     * Stable per user and installation, reveals neither the id nor anything else.
     */
    public static function userKey(?User $user): string
    {
        if ($user === null) {
            return self::GUEST;
        }

        return substr(hash_hmac('sha256', 'offline-user:'.$user->getKey(), (string) config('app.key')), 0, 20);
    }

    /**
     * Changes when the stored page would look different: the recipe, the month (season hints), the language and the
     * build (asset URLs). The service worker fetches a recipe page again when the version changes.
     */
    public static function recipeVersion(Recipe $recipe): string
    {
        return substr(sha1(implode('|', [
            $recipe->getKey(),
            $recipe->updated_at?->getTimestamp(),
            Season::currentMonth(),
            app()->getLocale(),
            self::buildHash(),
        ])), 0, 16);
    }

    /**
     * Hash of the Vite build manifest (empty without a build, e.g. with the dev server).
     */
    public static function buildHash(): string
    {
        $manifest = public_path('build/manifest.json');

        return File::exists($manifest) ? substr((string) md5_file($manifest), 0, 12) : '';
    }

    /**
     * Files of the current build, the offline page and the icons: precached by the service worker, so cached pages
     * keep their styles and scripts (servings and unit scaling) offline. Every file must exist (one 404 aborts the
     * installation).
     *
     * @return list<string>
     */
    public static function precache(): array
    {
        $files = [route('offline.page', absolute: false), '/site.webmanifest', '/favicon-96x96.png', '/favicon.svg', '/favicon.ico', '/apple-touch-icon.png'];
        $manifest = public_path('build/manifest.json');

        if (File::exists($manifest)) {
            /** @var array<string, array{file?: string, css?: list<string>, assets?: list<string>}> $chunks */
            $chunks = json_decode((string) File::get($manifest), true) ?: [];

            foreach ($chunks as $chunk) {
                foreach ([$chunk['file'] ?? null, ...($chunk['css'] ?? []), ...($chunk['assets'] ?? [])] as $file) {
                    if (is_string($file) && $file !== '') {
                        $files[] = '/build/'.$file;
                    }
                }
            }
        }

        return array_values(array_unique($files));
    }
}
