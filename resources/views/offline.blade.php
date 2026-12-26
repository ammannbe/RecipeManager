{{-- Fallback of the service worker for pages it has no copy of (OfflineController::page()). Precached for every user of
     the device: no user data, no navigation with sign-in state, no offline-user meta. The list of the recipes kept on the
     device comes from the worker (resources/js/offline.js `offlineList`). --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ __('Offline') }} - {{ config('app.name') }}</title>
    @include('partials.favicon')
    <script>
        (function () {
            var theme = localStorage.getItem('theme');

            if (theme === 'dark' || (! theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        }());
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
    <header class="border-b border-zinc-200/80 bg-white/90 dark:border-zinc-800/80 dark:bg-zinc-950/90">
        <div class="mx-auto flex h-14 w-full max-w-3xl items-center gap-3 px-4 sm:px-6 md:h-16">
            <a href="{{ route('recipes.index') }}" class="inline-flex min-w-0 items-center gap-3 rounded-xl font-semibold tracking-tight">
                <img src="{{ asset('favicon-96x96.png') }}" alt="" class="h-8 w-8 shrink-0 rounded-lg">
                <span class="truncate">{{ config('app.name') }}</span>
            </a>
        </div>
        @include('partials.offline-notice')
    </header>

    <main
        class="mx-auto grid w-full max-w-3xl gap-6 px-4 py-8 sm:px-6"
        x-data="offlineList({ appName: @js(config('app.name')) })"
        data-offline-page
    >
        <div class="grid gap-2">
            <h1 class="text-2xl font-bold tracking-tight">{{ __('This page is not available offline') }}</h1>
            <p class="text-zinc-600 dark:text-zinc-400">{{ __('Without a connection, only the recipes stored on this device can be opened. With a connection, your recipes and those of your cookbooks are stored here for reading offline.') }}</p>
        </div>

        <section class="grid gap-3 rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h2 class="font-semibold">{{ __('Recipes on this device') }}</h2>
            <p x-show="loaded && entries.length === 0" x-cloak class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('No recipes stored on this device yet.') }}</p>
            <ul class="grid gap-1" x-show="entries.length > 0" x-cloak>
                <template x-for="entry in entries" :key="entry.url">
                    <li>
                        <a :href="entry.url" class="flex min-h-11 items-center rounded-xl px-3 font-medium text-violet-700 hover:bg-violet-50 dark:text-violet-400 dark:hover:bg-violet-500/10" x-text="entry.title"></a>
                    </li>
                </template>
            </ul>
        </section>

        <div class="flex flex-wrap gap-3">
            <button type="button" @click="location.reload()" class="inline-flex min-h-11 items-center rounded-xl bg-violet-700 px-4 text-sm font-semibold text-white hover:bg-violet-800 dark:bg-violet-500 dark:text-zinc-950">{{ __('Try again') }}</button>
            <button
                type="button"
                x-show="entries.length > 0"
                x-cloak
                @click="clear(@js(__('Delete the recipes stored on this device?')))"
                class="inline-flex min-h-11 items-center rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700 dark:border-zinc-700 dark:text-zinc-300"
            >{{ __('Delete offline data on this device') }}</button>
        </div>
    </main>
</body>
</html>
