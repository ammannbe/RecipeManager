<?php

namespace App\Http\Middleware;

use App\Support\Offline;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Names the signed-in user of the response for the service worker (web group and panel): when it changes, the
 * worker deletes the pages and photos it kept for anybody else. Read after the request, so a sign-in or sign-out
 * of this very request counts.
 */
class AddOfflineUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set(Offline::USER_HEADER, Offline::userKey($request->user()));

        return $response;
    }
}
