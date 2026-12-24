{{-- Cooking mode: one step at a time (App\Services\CookingSteps), timers, ingredient checklist (cookingMode + recipeServings in app.js). --}}
@php($stepCount = count($steps))
@php($recipeUrl = route('recipes.show', $recipe))
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ __('Cooking mode') }}: {{ $recipe->name }} - {{ config('app.name') }}</title>
    @include('partials.favicon')
    <link rel="canonical" href="{{ $recipeUrl }}">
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
<body
    class="h-dvh overflow-hidden bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
    x-data="cookingMode({ recipeId: {{ $recipe->id }}, stepCount: {{ $stepCount }} })"
    @keydown.window="onKey($event)"
    data-cooking-mode
>
    <div
        class="flex h-dvh flex-col"
        x-data="recipeServings({
            initial: {{ $recipe->servings ?? 'null' }},
            start: {{ \Illuminate\Support\Js::from($startServings) }},
            batch: {{ \Illuminate\Support\Js::from($servings['batch'] ?? false) }},
            fixedYield: {{ \Illuminate\Support\Js::from($servings['yield'] ?? false) }},
            units: {{ \Illuminate\Support\Js::from($servings['units'] ?? null) }},
            perUnit: {{ \Illuminate\Support\Js::from($servings['perUnit'] ?? null) }},
            portions: {{ \Illuminate\Support\Js::from($servings['portions'] ?? null) }},
            modes: {{ \Illuminate\Support\Js::from($unitModes ?? ['original']) }},
            systems: {{ \Illuminate\Support\Js::from((object) ($cupSystems ?? [])) }},
        })"
    >
        <header class="border-b border-zinc-200 bg-white/95 pt-[env(safe-area-inset-top)] backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/95">
            <div class="mx-auto flex w-full max-w-5xl items-center gap-2 px-3 py-2 sm:px-5 cook-wide:max-w-none">
                <a
                    href="{{ $recipeUrl }}"
                    class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-violet-600 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    aria-label="{{ __('Leave cooking mode') }}"
                    title="{{ __('Leave cooking mode') }}"
                    data-cooking-exit
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-6 w-6"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                </a>

                <div class="min-w-0 flex-1">
                    <p class="text-[0.7rem] font-bold uppercase tracking-wider text-violet-700 dark:text-violet-400">{{ __('Cooking mode') }}</p>
                    <h1 class="truncate text-base font-bold leading-tight sm:text-lg">{{ $recipe->name }}</h1>
                </div>

                <button
                    type="button"
                    class="inline-flex h-11 items-center gap-2 rounded-xl border border-zinc-300 bg-white px-3 text-sm font-semibold text-zinc-700 shadow-sm transition hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-violet-600 cook-wide:hidden dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    @click="showIngredients = true"
                    aria-haspopup="dialog"
                    aria-controls="cook-ingredients"
                    :aria-expanded="showIngredients"
                    data-cooking-ingredients-toggle
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-5 w-5"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                    <span class="hidden xs:inline">{{ __('Ingredients') }}</span>
                    <span class="sr-only xs:hidden">{{ __('Ingredients') }}</span>
                </button>

                <button
                    type="button"
                    class="inline-flex h-11 w-11 items-center justify-center rounded-xl border border-zinc-300 bg-white text-zinc-700 shadow-sm transition hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-violet-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    @click="showOverview = true"
                    aria-haspopup="dialog"
                    aria-label="{{ __('All steps') }}"
                    title="{{ __('All steps') }}"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-5 w-5"><path d="M4 5h16M4 12h16M4 19h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                </button>

                <button
                    type="button"
                    x-show="canFullscreen"
                    x-cloak
                    class="hidden h-11 w-11 items-center justify-center rounded-xl border border-zinc-300 bg-white text-zinc-700 shadow-sm transition hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-violet-600 sm:inline-flex dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    @click="toggleFullscreen()"
                    :aria-label="fullscreen ? @js(__('Exit full screen')) : @js(__('Full screen'))"
                    :title="fullscreen ? @js(__('Exit full screen')) : @js(__('Full screen'))"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-5 w-5"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </button>
            </div>

            <div class="mx-auto flex w-full max-w-5xl flex-wrap items-center gap-2 px-3 pb-2 sm:px-5 cook-wide:max-w-none">
                @include('recipes.partials.times')

                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold leading-none"
                    :class="wakeLock === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-400' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400'"
                    x-cloak
                    data-wake-lock-status
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="2" /><path d="M12 2v2M12 20v2M4 12H2M22 12h-2M19.07 4.93l-1.41 1.41M6.34 17.66l-1.41 1.41M19.07 19.07l-1.41-1.41M6.34 6.34 4.93 4.93" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                    <span x-show="wakeLock === 'active'">{{ __('Screen stays on') }}</span>
                    <span x-show="wakeLock === 'unsupported'">{{ __('Screen lock: not supported by this browser') }}</span>
                    <span x-show="wakeLock === 'released' || wakeLock === 'error'">{{ __('Screen may turn off') }}</span>
                </span>
            </div>

            <div class="h-1.5 bg-zinc-200 dark:bg-zinc-800" role="progressbar" aria-valuemin="1" :aria-valuemax="stepCount" :aria-valuenow="step + 1" aria-label="{{ __('Progress') }}">
                <div class="h-full bg-violet-600 transition-[width] duration-300 dark:bg-violet-500" :style="`width: ${progress}%`"></div>
            </div>
        </header>

        <div class="flex min-h-0 flex-1">
            {{-- The step with its timers and navigation; the ingredients beside it where there is room. --}}
            <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                <main
                    class="min-h-0 flex-1 touch-pan-y overflow-y-auto [scrollbar-gutter:stable]"
                    @touchstart.passive="onTouchStart($event)"
                    @touchend.passive="onTouchEnd($event)"
                    @click="onStepClick($event)"
                >
                    <div class="mx-auto w-full max-w-3xl px-5 py-6 sm:py-10">
                        @forelse ($steps as $index => $step)
                            <section x-show="step === {{ $index }}" aria-labelledby="cook-step-{{ $index }}" data-cooking-step>
                                <p id="cook-step-{{ $index }}" class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">
                                    {{ __('Step :current of :total', ['current' => $index + 1, 'total' => $stepCount]) }}@if ($step['section']) · <span class="text-violet-700 dark:text-violet-400">{{ $step['section'] }}</span>@endif
                                </p>
                                <div
                                    class="mt-4 text-[clamp(1.35rem,1.1rem+1.2vw,2rem)] font-medium leading-relaxed text-zinc-900 dark:text-zinc-50 [&_strong]:font-extrabold [&_.cook-timer]:mx-0.5 [&_.cook-timer]:inline-flex [&_.cook-timer]:min-h-11 [&_.cook-timer]:items-center [&_.cook-timer]:gap-1 [&_.cook-timer]:rounded-full [&_.cook-timer]:border-2 [&_.cook-timer]:border-violet-600 [&_.cook-timer]:bg-violet-50 [&_.cook-timer]:px-3 [&_.cook-timer]:align-middle [&_.cook-timer]:text-[0.85em] [&_.cook-timer]:font-bold [&_.cook-timer]:text-violet-800 [&_.cook-timer]:transition [&_.cook-timer:hover]:bg-violet-100 [&_.cook-timer]:before:content-['⏱'] dark:[&_.cook-timer]:border-violet-400 dark:[&_.cook-timer]:bg-violet-500/15 dark:[&_.cook-timer]:text-violet-200 dark:[&_.cook-timer:hover]:bg-violet-500/25"
                                    data-step-text
                                >{!! $step['html'] !!}</div>

                                @if ($step['timers'] !== [])
                                    <p class="mt-6 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Tap a time to start a timer.') }}</p>
                                @endif
                            </section>
                        @empty
                            <p class="text-lg text-zinc-600 dark:text-zinc-300">{{ __('This recipe has no preparation steps yet.') }}</p>
                        @endforelse
                    </div>
                </main>

                {{-- Timers keep running while switching steps and after a reload. --}}
                <section
                    x-show="timers.length > 0"
                    x-cloak
                    class="border-t border-zinc-200 bg-white px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900"
                    aria-label="{{ __('Timers') }}"
                    data-cooking-timers
                >
                    <p x-show="needsSoundUnlock" class="mx-auto mb-2 max-w-5xl rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-400">
                        {{ __('Tap the page once so the timer can ring (browsers only play sound after a tap).') }}
                    </p>
                    <ul class="mx-auto flex max-w-5xl gap-2 overflow-x-auto pb-1">
                        <template x-for="timer in timers" :key="timer.id">
                            <li
                                class="flex shrink-0 items-center gap-1 rounded-xl border py-1 pl-3 pr-1"
                                :class="isRinging(timer) ? 'animate-pulse border-red-600 bg-red-50 text-red-800 dark:border-red-500 dark:bg-red-500/15 dark:text-red-300' : 'border-zinc-300 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-950'"
                                data-cooking-timer
                            >
                                <span class="text-xs font-semibold text-zinc-500 dark:text-zinc-400" x-text="timer.label"></span>
                                <span class="min-w-14 text-center font-mono text-lg font-bold tabular-nums" x-text="isRinging(timer) ? @js(__('Done!')) : clock(timer)" role="timer" aria-live="off"></span>
                                <button
                                    type="button"
                                    x-show="! isRinging(timer)"
                                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg transition hover:bg-zinc-200 dark:hover:bg-zinc-800"
                                    @click="toggleTimer(timer)"
                                    :aria-label="isRunning(timer) ? @js(__('Pause timer')) : @js(__('Continue timer'))"
                                >
                                    <svg x-show="isRunning(timer)" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-5 w-5"><path d="M9 5v14M15 5v14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" /></svg>
                                    <svg x-show="! isRunning(timer)" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-5 w-5"><path d="M7 5l12 7-12 7V5Z" fill="currentColor" /></svg>
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg transition hover:bg-zinc-200 dark:hover:bg-zinc-800"
                                    @click="removeTimer(timer)"
                                    :aria-label="isRinging(timer) ? @js(__('Stop alarm')) : @js(__('Remove timer'))"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-5 w-5"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                                </button>
                            </li>
                        </template>
                    </ul>
                </section>

                <nav class="border-t border-zinc-200 bg-white px-3 pt-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] dark:border-zinc-800 dark:bg-zinc-900" aria-label="{{ __('Steps') }}">
                    <div class="mx-auto flex max-w-5xl items-center gap-3">
                        <button
                            type="button"
                            class="inline-flex h-14 flex-1 items-center justify-center gap-2 rounded-2xl border border-zinc-300 bg-white text-base font-bold text-zinc-800 shadow-sm transition hover:bg-zinc-100 disabled:opacity-40 focus-visible:outline-2 focus-visible:outline-violet-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800"
                            @click="prev()"
                            :disabled="step === 0"
                            data-cooking-prev
                        >
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-6 w-6"><path d="M15 18 9 12l6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            {{ __('Back') }}
                        </button>
                        <span class="min-w-16 text-center text-sm font-semibold tabular-nums text-zinc-500 dark:text-zinc-400" x-text="`${step + 1} / ${stepCount}`">1 / {{ $stepCount }}</span>
                        <button
                            type="button"
                            x-show="step < stepCount - 1"
                            class="inline-flex h-14 flex-1 items-center justify-center gap-2 rounded-2xl bg-violet-700 text-base font-bold text-white shadow-sm transition hover:bg-violet-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 dark:bg-violet-500 dark:text-zinc-950 dark:hover:bg-violet-400"
                            @click="next()"
                            data-cooking-next
                        >
                            {{ __('Next') }}
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-6 w-6"><path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </button>
                        <a
                            href="{{ $recipeUrl }}"
                            x-show="step >= stepCount - 1"
                            x-cloak
                            class="inline-flex h-14 flex-1 items-center justify-center gap-2 rounded-2xl bg-emerald-600 text-base font-bold text-white shadow-sm transition hover:bg-emerald-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                        >
                            {{ __('Finished') }}
                        </a>
                    </div>
                </nav>
            </div>

            {{-- Ingredients: checklist with the recipe page's servings and unit modes. One panel (one state),
                 laid out by CSS: a column beside the step where there is room (variant cook-wide, app.css),
                 otherwise a sheet opened by showIngredients. Outside <main>: scrolling it never swipes. --}}
            <aside
                id="cook-ingredients"
                class="fixed inset-0 z-40 hidden data-open:block cook-wide:static cook-wide:z-auto cook-wide:flex cook-wide:w-[clamp(20rem,34vw,30rem)] cook-wide:shrink-0 cook-wide:flex-col cook-wide:border-l cook-wide:border-zinc-200 cook-wide:bg-white dark:cook-wide:border-zinc-800 dark:cook-wide:bg-zinc-900"
                :data-open="showIngredients"
                :role="wide ? null : 'dialog'"
                :aria-modal="wide ? null : 'true'"
                aria-labelledby="cook-ingredients-title"
                data-cooking-ingredients
            >
                <div class="absolute inset-0 bg-zinc-950/40 cook-wide:hidden" @click="showIngredients = false"></div>
                <div
                    class="absolute inset-x-0 bottom-0 flex max-h-[85dvh] flex-col rounded-t-2xl bg-white shadow-2xl transition duration-200 ease-out starting:translate-y-4 starting:opacity-0 md:inset-y-0 md:left-auto md:right-0 md:max-h-none md:w-[28rem] md:rounded-none md:starting:translate-x-4 md:starting:translate-y-0 cook-wide:static cook-wide:min-h-0 cook-wide:w-auto cook-wide:flex-1 cook-wide:bg-transparent cook-wide:shadow-none cook-wide:transition-none dark:bg-zinc-900 dark:cook-wide:bg-transparent"
                    data-cooking-ingredients-panel
                >
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
                        <h2 id="cook-ingredients-title" class="text-lg font-bold">{{ __('Ingredients') }}</h2>
                        <button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-xl hover:bg-zinc-100 cook-wide:hidden dark:hover:bg-zinc-800" @click="showIngredients = false" aria-label="{{ __('Close') }}" x-init="$watch('showIngredients', (open) => open && $nextTick(() => $el.focus()))">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-6 w-6"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                        </button>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                        <div class="mb-4 flex flex-wrap items-center gap-2">
                            @if ($recipe->servings)
                                <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 py-1 pl-3 pr-1 text-sm font-semibold dark:bg-zinc-800">
                                    <span>{{ ($servings['yield'] ?? false) ? __('makes') : __('for') }}</span>
                                    <button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-full transition hover:bg-zinc-200 disabled:opacity-30 dark:hover:bg-zinc-700" @click="decrease()" :disabled="! canDecrease" aria-label="{{ ($servings['yield'] ?? false) ? __('Smaller batch') : (($servings['batch'] ?? false) ? __('Fewer units') : __('Decrease servings')) }}">
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4"><path d="M5 12h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" /></svg>
                                    </button>
                                    <span x-text="servingsLabel()" data-cooking-servings>{{ \App\Services\Servings::label($recipe) }}</span>
                                    <button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-full transition hover:bg-zinc-200 dark:hover:bg-zinc-700" @click="increase()" aria-label="{{ ($servings['yield'] ?? false) ? __('Larger batch') : (($servings['batch'] ?? false) ? __('More units') : __('Increase servings')) }}">
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" /></svg>
                                    </button>
                                </span>
                                @if (($servings['batch'] ?? false) && ($servings['perUnit'] ?? null))
                                    <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400" x-text="portionsHint()"></span>
                                @endif
                                @if ($servings['yield'] ?? false)
                                    <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400" x-show="changed" x-cloak x-text="yieldFactorHint()"></span>
                                @endif
                            @endif

                            @include('recipes.partials.unit-mode-select')
                        </div>

                        <p x-show="changed || converted" x-cloak class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-400">
                            <span x-show="changed">{{ __('Servings amounts are recalculated automatically and may not be perfectly accurate.') }}</span>
                            <span x-show="converted">{{ __('Converted amounts are approximate (average weights and densities).') }}</span>
                        </p>

                        <div class="space-y-5">
                            @php($ungroupedIngredients = $recipe->ingredients->whereNull('ingredient_group_id'))

                            @if ($ungroupedIngredients->isNotEmpty())
                                <ul class="grid text-base leading-6 text-zinc-800 cook-wide:text-lg cook-wide:leading-7 dark:text-zinc-200">
                                    @foreach ($ungroupedIngredients->filter(fn ($ingredient) => ! $ingredient->ingredient_id) as $ingredient)
                                        @include('recipes.partials.ingredient', ['ingredient' => $ingredient, 'checklist' => true])
                                    @endforeach
                                </ul>
                            @endif

                            @foreach ($recipe->ingredientGroups as $group)
                                <div>
                                    <h3 class="mb-2 text-sm font-bold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $group->name }}</h3>
                                    <ul class="grid text-base leading-6 text-zinc-800 cook-wide:text-lg cook-wide:leading-7 dark:text-zinc-200">
                                        @foreach ($recipe->ingredients->where('ingredient_group_id', $group->id)->filter(fn ($ingredient) => ! $ingredient->ingredient_id) as $ingredient)
                                            @include('recipes.partials.ingredient', ['ingredient' => $ingredient, 'checklist' => true])
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>

                        <button type="button" x-show="checked.length > 0" x-cloak class="mt-5 inline-flex min-h-11 items-center rounded-xl px-3 text-sm font-semibold text-zinc-600 underline decoration-dotted hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100" @click="resetChecks()">
                            {{ __('Uncheck all') }}
                        </button>
                    </div>
                </div>
            </aside>
        </div>


        {{-- Step overview and how timers behave. --}}
        <div x-show="showOverview" x-cloak class="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-labelledby="cook-overview-title" data-cooking-overview>
            <div class="absolute inset-0 bg-zinc-950/40" @click="showOverview = false"></div>
            <div class="absolute inset-x-0 bottom-0 flex max-h-[85dvh] flex-col rounded-t-2xl bg-white shadow-2xl md:inset-y-0 md:left-auto md:right-0 md:max-h-none md:w-[28rem] md:rounded-none dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-3 border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
                    <h2 id="cook-overview-title" class="text-lg font-bold">{{ __('All steps') }}</h2>
                    <button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800" @click="showOverview = false" aria-label="{{ __('Close') }}" x-init="$watch('showOverview', (open) => open && $nextTick(() => $el.focus()))">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-6 w-6"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-3 py-3 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                    <ol class="grid gap-1">
                        @foreach ($steps as $index => $step)
                            <li>
                                <button
                                    type="button"
                                    class="flex min-h-11 w-full items-start gap-3 rounded-xl px-3 py-2 text-left text-sm transition hover:bg-zinc-100 dark:hover:bg-zinc-800"
                                    :class="step === {{ $index }} && 'bg-violet-50 font-semibold text-violet-800 dark:bg-violet-500/10 dark:text-violet-300'"
                                    :aria-current="step === {{ $index }} ? 'step' : null"
                                    @click="goTo({{ $index }})"
                                >
                                    <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold" :class="step > {{ $index }} ? 'bg-emerald-600 text-white' : 'bg-zinc-200 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200'">{{ $index + 1 }}</span>
                                    <span class="line-clamp-2">{{ $step['text'] }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ol>

                    <div class="mt-4 grid gap-2 rounded-xl bg-zinc-50 p-3 text-xs text-zinc-600 dark:bg-zinc-950 dark:text-zinc-400">
                        <p>{{ __('Timers keep running when you switch steps or reload the page. Sound and vibration only work while this page is open; some browsers play sound only after a tap, phones on silent may stay quiet.') }}</p>
                        <p>{{ __('Swipe or use the arrow keys to switch steps.') }}</p>
                        <button type="button" class="inline-flex min-h-11 w-fit items-center rounded-xl border border-zinc-300 bg-white px-3 text-sm font-semibold text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800" @click="testSound()">
                            {{ __('Test sound') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
