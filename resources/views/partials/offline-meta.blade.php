{{-- Offline reading (App\Support\Offline, resources/js/offline.js): the service worker and the signed-in user of this
     page (a keyed hash), so the worker drops other users' copies. Never in the precached offline page. --}}
<meta name="offline-worker" content="{{ route('offline.worker', absolute: false) }}">
<meta name="offline-user" content="{{ \App\Support\Offline::userKey(user()) }}">
