{{-- The unit display mode select of recipeServings (recipe page and cooking mode); only when a mode changes something. --}}
@if (count($unitModes ?? []) > 1)
    @php($modeLabels = [
        'original' => [__('Original'), __('Show amounts as entered')],
        'metric' => [__('Metric'), __('Show amounts in g/kg or ml/dl/l')],
        'volume' => [__('Volume'), __('Show amounts in ml/dl/l, weights too where the density is known')],
        'cups' => [__('Cups/EL/TL'), __('Show amounts in cups (2 dl), tablespoons and teaspoons')],
        'cups_us' => [__('Cups (US)'), __('Show amounts in US cups (2.4 dl), tablespoons and teaspoons')],
    ])

    <label
        class="relative inline-flex items-center gap-1.5 rounded-full border py-1 pl-2.5 pr-1.5 text-xs font-semibold leading-none transition focus-within:ring-2 focus-within:ring-violet-500/40"
        :class="converted
            ? 'border-violet-600 bg-violet-600 text-white hover:bg-violet-700 dark:border-violet-500 dark:bg-violet-500'
            : 'border-zinc-300 text-zinc-700 hover:border-violet-600 hover:text-violet-700 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-violet-500 dark:hover:text-violet-400'"
        title="{{ __('Convert') }}"
    >
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
            <path d="M7 4v16M7 20l-3-3M7 20l3-3M17 20V4M17 4l-3 3M17 4l3 3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <span class="sr-only">{{ __('Convert') }}</span>
        <select
            class="cursor-pointer appearance-none bg-transparent pr-4 leading-none focus:outline-none"
            :value="mode"
            @change="setMode($event.target.value)"
            data-convert-units
        >
            @foreach ($unitModes as $unitMode)
                <option value="{{ $unitMode }}" title="{{ $modeLabels[$unitMode][1] }}" class="bg-white text-zinc-900 dark:bg-zinc-900 dark:text-zinc-100">{{ $modeLabels[$unitMode][0] }}</option>
            @endforeach
        </select>
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="pointer-events-none absolute right-1.5 h-3 w-3">
            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </label>
@endif
