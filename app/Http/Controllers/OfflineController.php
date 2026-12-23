<?php

namespace App\Http\Controllers;

use App\Models\Recipe;
use App\Support\Offline;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

class OfflineController extends Controller
{
    /**
     * The service worker (scope "/"): resources/js/service-worker.js with the version (build + source + settings, so
     * every deploy installs a new one), the files to precache and the switch. Served without session or cookies;
     * the browser checks it for updates on every navigation (no-cache).
     */
    public function serviceWorker(): Response
    {
        $source = (string) File::get(resource_path('js/service-worker.js'));
        $precache = Offline::precache();
        $settings = ['enabled' => Offline::enabled(), 'pages' => (int) config('offline.pages'), 'photos' => (int) config('offline.photos')];

        $version = substr(sha1($source.json_encode($precache).json_encode($settings).Offline::buildHash()), 0, 12);

        $script = strtr($source, [
            "'__VERSION__'" => json_encode($version),
            "'__SETTINGS__'" => (string) json_encode($settings),
            "'__PRECACHE__'" => (string) json_encode($precache, JSON_UNESCAPED_SLASHES),
        ]);

        return response($script, 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /**
     * Shown by the service worker for pages it has no copy of. Precached once for every user of the device, so it
     * contains no user data: the list of the pages kept on the device is filled in by the worker.
     */
    public function page(): View
    {
        return view('offline');
    }

    /**
     * The recipes a signed-in user's device keeps up to date for offline reading: own recipes and those in own or
     * shared cookbooks (personally or through a household, with read access), not trashed, newest changes first,
     * at most offline.recipes; each with its page version and first photo. Plus the recipe list and the season
     * calendar (fetched again on every sync). Recipes no longer listed are removed from the device.
     */
    public function recipes(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null || ! Offline::enabled(), 404);

        // Same rule as RecipePolicy::view() without the published half (Recipe::visibleTo() leaves out other
        // people's private recipes in the user's own cookbooks, which the policy shows).
        $recipes = Recipe::query()
            ->where(function (Builder $query) use ($user): void {
                $query->where('recipes.author_id', $user->author_id)
                    ->orWhereHas('cookbook', fn (Builder $cookbook) => $cookbook->where('author_id', $user->author_id)
                        ->orWhere(fn (Builder $shared) => $shared->sharedWith($user, ['can_read', 'can_admin'])));
            })
            ->latest('updated_at')
            ->orderByDesc('id')
            ->limit(max(0, (int) config('offline.recipes')))
            ->get();

        return response()->json([
            'user' => Offline::userKey($user),
            'pages' => [route('recipes.index', absolute: false), route('recipes.season', absolute: false)],
            'recipes' => $recipes->map(function (Recipe $recipe): array {
                $photo = $recipe->photos->first()?->url();

                return [
                    'url' => route('recipes.show', $recipe, absolute: false),
                    'version' => Offline::recipeVersion($recipe),
                    'photos' => $photo === null ? [] : [parse_url($photo, PHP_URL_PATH) ?: $photo],
                ];
            })->values()->all(),
        ]);
    }
}
