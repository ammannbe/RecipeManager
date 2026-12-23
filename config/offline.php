<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Offline reading (service worker)
    |--------------------------------------------------------------------------
    |
    | The service worker /sw.js (App\Http\Controllers\OfflineController,
    | resources/js/service-worker.js) keeps recipe pages, the recipe list, the
    | season calendar and recipe photos on the device for reading offline, per
    | signed-in user, and the push notifications (public/push-sw.js).
    | "false" turns the caching off: the service worker then deletes its caches
    | and only shows push notifications (kill switch).
    |
    | "recipes": how many recipes (own ones and those of own and shared
    | cookbooks, the newest changes first) a signed-in user's device keeps up to
    | date in the background, with their first photo. Recipes opened by hand
    | are kept too (the oldest go first above "pages").
    |
    */

    'enabled' => (bool) env('OFFLINE_ENABLED', true),

    'recipes' => (int) env('OFFLINE_RECIPES', 150),

    'pages' => 300,

    'photos' => 200,

];
