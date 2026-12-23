{{-- Offline notice below the navigation (resources/js/offline.js `offlineNotice`): without a connection, or when the
     service worker shows a stored copy of the page (html[data-offline-copy]). Reading works, changing needs a connection;
     links that need the server (data-online) are dimmed and only flash the notice. --}}
<div
    x-data="offlineNotice"
    x-show="visible"
    x-cloak
    role="status"
    aria-live="polite"
    data-offline-notice
    class="border-b border-amber-300/70 bg-amber-50 text-amber-900 dark:border-amber-500/30 dark:bg-amber-950/80 dark:text-amber-100 print:hidden"
    :class="flash && 'ring-2 ring-inset ring-amber-500'"
>
    <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 text-sm sm:px-6">
        <p class="flex items-center gap-2">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4 shrink-0">
                <path d="M2 2l20 20M8.5 16.5a5 5 0 0 1 7 0M5 13a10 10 0 0 1 5.17-2.8M19 13a10 10 0 0 0-2.54-1.8M2 8.82a15 15 0 0 1 4.17-2.65M22 8.82A15 15 0 0 0 11.36 5M12 20h.01" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span>
                <span class="font-semibold" x-text="online ? @js(__('Server not reachable.')) : @js(__('You are offline.'))"></span>
                <span x-show="copyAt" x-text="@js(__('Saved version of :time.')).replace(':time', copyAt)"></span>
                <span>{{ __('Reading works, changes need a connection.') }}</span>
            </span>
        </p>
        <button
            type="button"
            x-show="online"
            @click="location.reload()"
            class="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-2"
        >{{ __('Reload') }}</button>
    </div>
</div>
