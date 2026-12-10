{{--
    Share button of the recipe page (recipeShare in app.js): the system share sheet where the browser has the Web
    Share API (phones, also the installed home-screen app without URL bar), otherwise "Copy link". Needs JavaScript;
    hidden in print. Private recipes keep it (for people with access) and say so, see recipes/show.blade.php.
--}}
<div
    class="relative print:hidden"
    x-data="recipeShare({
        url: {{ \Illuminate\Support\Js::from($shareUrl) }},
        title: {{ \Illuminate\Support\Js::from($recipe->name) }},
        text: {{ \Illuminate\Support\Js::from($shareText) }},
    })"
    data-recipe-share
>
    <button
        type="button"
        x-show="canShare"
        x-cloak
        @click="share()"
        class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500/40 active:scale-95"
        :class="copied
            ? 'border-emerald-600 bg-emerald-600 text-white dark:border-emerald-500 dark:bg-emerald-500'
            : 'border-zinc-300 bg-white text-zinc-700 hover:border-zinc-400 hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-600 dark:hover:bg-zinc-800 dark:hover:text-zinc-100'"
        aria-label="{{ __('Share recipe') }}"
        data-share-button
    >
        <svg x-show="! copied" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
            <path d="M12 3v12M12 3L8 7M12 3l4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M8 11H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        {{-- After an error the link is copied instead (see recipeShare); confirm it here too. --}}
        <svg x-show="copied" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
            <path d="M20 6L9 17l-5-5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <span x-text="copied ? @js(__('Link copied')) : @js(__('Share'))">{{ __('Share') }}</span>
    </button>

    <button
        type="button"
        x-show="! canShare"
        x-cloak
        @click="copy()"
        class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500/40 active:scale-95"
        :class="copied
            ? 'border-emerald-600 bg-emerald-600 text-white dark:border-emerald-500 dark:bg-emerald-500'
            : 'border-zinc-300 bg-white text-zinc-700 hover:border-zinc-400 hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-600 dark:hover:bg-zinc-800 dark:hover:text-zinc-100'"
        aria-label="{{ __('Copy link to recipe') }}"
        data-copy-link-button
    >
        <svg x-show="! copied" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <svg x-show="copied" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
            <path d="M20 6L9 17l-5-5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <span x-text="copied ? @js(__('Link copied')) : @js(__('Copy link'))">{{ __('Copy link') }}</span>
    </button>

    {{-- Announces the result to screen readers; failures are shown too. --}}
    <p class="sr-only" aria-live="polite" x-text="copied ? @js(__('Link copied')) : ''"></p>
    <p
        x-show="failed"
        x-cloak
        x-transition
        role="alert"
        class="absolute right-0 top-full z-10 mt-2 w-64 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 shadow-sm dark:border-amber-500/30 dark:bg-amber-950 dark:text-amber-400"
    >
        {{ __('The link could not be copied. Copy it from here:') }}
        <span class="mt-1 block select-all break-all font-mono">{{ $shareUrl }}</span>
    </p>
</div>
