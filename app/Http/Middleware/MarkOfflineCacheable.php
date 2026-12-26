<?php

namespace App\Http\Middleware;

use App\Models\Recipe;
use App\Support\Offline;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks a successful response as one the service worker may keep for offline reading (`offline:page`,
 * `offline:photo`). Only the routes using it are ever cached; recipe pages also carry their version.
 */
class MarkOfflineCacheable
{
    public function handle(Request $request, Closure $next, string $kind = 'page'): Response
    {
        $response = $next($request);

        if (! Offline::enabled() || $response->getStatusCode() !== 200) {
            return $response;
        }

        $response->headers->set(Offline::CACHE_HEADER, $kind);

        $recipe = $request->route('recipe');

        if ($kind === 'page' && $recipe instanceof Recipe) {
            $response->headers->set(Offline::VERSION_HEADER, Offline::recipeVersion($recipe));
        }

        return $response;
    }
}
