{{-- The recipe times: «Vorbereiten · Kochen · Wartezeit · Total» when parts are set, otherwise the total only (legacy recipes). --}}
@php($times = \App\Services\RecipeTimes::display($recipe))
@if ($times !== [])
    <span
        class="inline-flex max-w-full flex-wrap items-center gap-x-1.5 gap-y-1 {{ count($times) > 1 ? 'rounded-xl' : 'rounded-full' }} bg-zinc-100 px-2.5 py-1 text-xs font-semibold leading-snug text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 {{ $class ?? '' }}"
        data-recipe-times
    >
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5 shrink-0">
            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" />
            <path d="M12 7v5l3 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        @if (count($times) === 1)
            <span class="sr-only">{{ __('Preparation time') }}:</span>
            {{ reset($times) }}
        @else
            @foreach ($times as $label => $value)
                @unless ($loop->first)
                    <span aria-hidden="true" class="text-zinc-400 dark:text-zinc-500">·</span>
                @endunless
                <span class="whitespace-nowrap"><span class="font-medium text-zinc-500 dark:text-zinc-400">{{ $label }}</span> {{ $value }}</span>
            @endforeach
        @endif
    </span>
@endif
