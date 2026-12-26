{{-- Defaults for views rendered without the controller (tests); RecipeController::show() passes them all. --}}
@php
    $shareUrl ??= $recipe->exists ? route('recipes.show', $recipe) : url()->current();
    $shareText ??= '';
    $isPublished ??= $recipe->isPublished();
    $metaDescription ??= null;
    $metaImage ??= null;
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $recipe->name }} - {{ config('app.name') }}</title>
    @include('partials.favicon')
    @include('partials.offline-meta')
    <link rel="canonical" href="{{ $shareUrl }}">
    @include('partials.meta', [
        'title' => $recipe->name,
        'metaType' => 'article',
        'metaUrl' => $shareUrl,
        'metaDescription' => $metaDescription,
        'metaImage' => $metaImage ? $metaImage.'?v='.$recipe->updated_at->timestamp : null,
    ])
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
    <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute -top-32 left-0 h-112 w-160 rounded-full bg-[radial-gradient(circle,rgba(251,191,36,0.22),transparent_70%)] blur-3xl dark:bg-[radial-gradient(circle,rgba(251,191,36,0.1),transparent_70%)]"></div>
        <div class="absolute -top-44 right-0 h-112 w-xl rounded-full bg-[radial-gradient(circle,rgba(59,130,246,0.16),transparent_72%)] blur-3xl dark:bg-[radial-gradient(circle,rgba(59,130,246,0.12),transparent_72%)]"></div>
    </div>

    @include('partials.nav')

    <main class="mx-auto grid w-full max-w-7xl gap-6 px-4 sm:px-6 [&>*]:min-w-0 py-8 pb-32 lg:gap-8 lg:py-10">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('recipes.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-bold text-zinc-600 transition hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
                    <path d="M19 12H5M12 19L5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                {{ __('Back to recipes') }}
            </a>

            <div class="flex items-center gap-2">
                @include('recipes.partials.share-button')

                @if (user() && (user()->isAdmin() || user()->author_id === $recipe->author_id))
                    <a
                        href="{{ \App\Filament\Resources\Recipes\RecipeResource::getUrl('edit', ['record' => $recipe]) }}"
                        data-online
                        class="inline-flex min-h-11 items-center rounded-xl border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-700 shadow-sm transition hover:border-zinc-400 hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-600 dark:hover:bg-zinc-800 dark:hover:text-zinc-100 print:hidden"
                    >
                        {{ __('Edit') }}
                    </a>
                @endif
            </div>
        </div>

        @unless ($isPublished)
            <p class="-mt-3 flex items-center justify-end gap-1.5 text-right text-xs text-zinc-500 print:hidden dark:text-zinc-400" data-share-private-hint>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5 shrink-0">
                    <rect x="5" y="11" width="14" height="10" rx="2" stroke="currentColor" stroke-width="2" />
                    <path d="M8 11V7a4 4 0 0 1 8 0v4" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                </svg>
                {{ __('Private recipe: the link only works for signed-in people with access.') }}
            </p>
        @endunless

        <article
            class="grid gap-5 rounded-2xl border border-zinc-200 bg-white p-5 shadow-[0_18px_35px_-30px_rgba(15,23,42,0.75)] md:gap-6 md:p-6 dark:border-zinc-800 dark:bg-zinc-900"
            x-data="recipeServings({
                initial: {{ $recipe->servings ?? 'null' }},
                batch: {{ \Illuminate\Support\Js::from($servings['batch'] ?? false) }},
                fixedYield: {{ \Illuminate\Support\Js::from($servings['yield'] ?? false) }},
                units: {{ \Illuminate\Support\Js::from($servings['units'] ?? null) }},
                perUnit: {{ \Illuminate\Support\Js::from($servings['perUnit'] ?? null) }},
                portions: {{ \Illuminate\Support\Js::from($servings['portions'] ?? null) }},
                modes: {{ \Illuminate\Support\Js::from($unitModes ?? ['original']) }},
                systems: {{ \Illuminate\Support\Js::from((object) ($cupSystems ?? [])) }},
            })"
        >
            <header class="grid gap-2">
            <h1 class="text-[clamp(2rem,1.5rem+1.4vw,2.75rem)] font-extrabold leading-none tracking-[-0.03em] text-zinc-900 dark:text-zinc-100">{{ $recipe->name }}</h1>

                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                    <span>{{ $recipe->author?->name }}</span>
                    @if ($recipe->category)
                        <span>•</span>
                        <a
                            href="{{ route('recipes.index', ['category' => $recipe->category->id]) }}"
                            class="underline decoration-dotted transition hover:text-zinc-900 dark:hover:text-zinc-100"
                            title="{{ __('View all recipes in this category') }}"
                        >{{ $recipe->category->name }}</a>
                    @endif
                    @if ($recipe->cookbook)
                        <span>•</span>
                        <span>{{ $recipe->cookbook->name }}</span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                    @if ($recipe->servings)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 py-1 pl-2.5 pr-1 text-xs font-semibold leading-none text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                            @if ($servings['batch'] ?? false)
                                {{-- A tray: batch recipes are scaled in whole units. --}}
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                    <rect x="2" y="8" width="20" height="9" rx="2" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                    <path d="M6 12h12" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                </svg>
                            @elseif ($servings['yield'] ?? false)
                                {{-- A jar: a yield (pieces, jars, litres …) is never scaled per person. --}}
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                    <path d="M8 3h8v3H8z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                    <path d="M7 6h10a1 1 0 0 1 1 1v12a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V7a1 1 0 0 1 1-1z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                                    <path d="M6 11h12" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                </svg>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    <circle cx="9" cy="7" r="4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            @endif
                            <span>{{ ($servings['yield'] ?? false) ? __('makes') : __('for') }}</span>

                            <button
                                type="button"
                                class="inline-flex h-4 w-4 items-center justify-center rounded-full text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-900 disabled:pointer-events-none disabled:opacity-30 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                @click="decrease()"
                                :disabled="! canDecrease"
                                aria-label="{{ ($servings['yield'] ?? false) ? __('Smaller batch') : (($servings['batch'] ?? false) ? __('Fewer units') : __('Decrease servings')) }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3 w-3">
                                    <path d="M5 12h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                </svg>
                            </button>

                            <span x-text="servingsLabel()">{{ \App\Services\Servings::label($recipe) }}</span>

                            <button
                                type="button"
                                class="inline-flex h-4 w-4 items-center justify-center rounded-full text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                @click="increase()"
                                aria-label="{{ ($servings['yield'] ?? false) ? __('Larger batch') : (($servings['batch'] ?? false) ? __('More units') : __('Increase servings')) }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3 w-3">
                                    <path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                </svg>
                            </button>
                        </span>
                        @if (($servings['batch'] ?? false) && ($servings['perUnit'] ?? null))
                            <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400" x-text="portionsHint()"></span>
                        @endif
                        @if ($servings['yield'] ?? false)
                            <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400" x-show="changed" x-cloak x-text="yieldFactorHint()"></span>
                        @endif
                    @endif

                    @if ($recipe->complexity)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-100 px-2.5 py-1 text-xs font-semibold leading-none text-sky-800 dark:bg-sky-500/15 dark:text-sky-400">
                            @switch($recipe->complexity)
                                @case(\App\Enums\Complexity::Simple)
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                        <rect x="3" y="14" width="4" height="7" rx="1" fill="currentColor" />
                                        <rect x="10" y="9" width="4" height="12" rx="1" stroke="currentColor" />
                                        <rect x="17" y="4" width="4" height="17" rx="1" stroke="currentColor" />
                                    </svg>
                                    @break
                                @case(\App\Enums\Complexity::Normal)
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                        <rect x="3" y="14" width="4" height="7" rx="1" fill="currentColor" />
                                        <rect x="10" y="9" width="4" height="12" rx="1" fill="currentColor" />
                                        <rect x="17" y="4" width="4" height="17" rx="1" stroke="currentColor" />
                                    </svg>
                                    @break
                                @case(\App\Enums\Complexity::Difficult)
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                        <rect x="3" y="14" width="4" height="7" rx="1" fill="currentColor" />
                                        <rect x="10" y="9" width="4" height="12" rx="1" fill="currentColor" />
                                        <rect x="17" y="4" width="4" height="17" rx="1" fill="currentColor" />
                                    </svg>
                                    @break
                            @endswitch
                            {{ $recipe->complexity->label() }}
                        </span>
                    @endif

                    @if ($recipe->preparation_time)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold leading-none text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" />
                                <path d="M12 7v5l3 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            {{ $recipe->preparation_time->format('H:i') }}
                        </span>
                    @endif

                    @if ($inSeasonFoods->isNotEmpty())
                        <span
                            class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold leading-snug text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-400"
                            data-season-badge
                        >
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5">
                                <path d="M11 20A7 7 0 0 1 4 13c0-5 4-9 16-9 0 12-4 16-9 16Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M4 20c4-4 7-7 11-10" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                            </svg>
                            <a href="{{ route('recipes.season') }}" class="min-w-0 hover:underline">{{ __('In season: :foods', ['foods' => $inSeasonFoods->pluck('name')->implode(', ')]) }}</a>
                        </span>
                    @endif
                </div>

                @if ($recipe->tags->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach ($recipe->tags as $tag)
                            <a
                                href="{{ route('recipes.index', ['tags' => [$tag->id]]) }}"
                                class="inline-flex items-center rounded-full border border-zinc-300 px-2.5 py-1 text-xs font-semibold leading-none text-zinc-700 transition hover:border-violet-600 hover:text-violet-700 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-violet-500 dark:hover:text-violet-400"
                            >
                                {{ $tag->name }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </header>

            @php($photoUrls = $recipe->photos->map(fn ($photo) => [
                'url' => $photo->url().'?v='.$recipe->updated_at->timestamp,
                'source' => $photo->source(),
                'ai_label' => $photo->aiLabel(),
            ])->values())

            @if ($photoUrls->count() > 1)
                <div
                    x-data="{
                        images: {{ \Illuminate\Support\Js::from($photoUrls) }},
                        current: 0,
                        touchStartX: null,
                        next() {
                            this.current = (this.current + 1) % this.images.length;
                        },
                        prev() {
                            this.current = (this.current - 1 + this.images.length) % this.images.length;
                        },
                        onTouchStart(event) {
                            this.touchStartX = event.changedTouches[0].clientX;
                        },
                        onTouchEnd(event) {
                            if (this.touchStartX === null) {
                                return;
                            }

                            const deltaX = event.changedTouches[0].clientX - this.touchStartX;
                            this.touchStartX = null;

                            if (Math.abs(deltaX) < 40) {
                                return;
                            }

                            if (deltaX < 0) {
                                this.next();
                                return;
                            }

                            this.prev();
                        },
                    }"
                    class="grid gap-3"
                >
                    <div
                        class="relative aspect-16/10 overflow-hidden rounded-xl touch-pan-y"
                        @touchstart.passive="onTouchStart($event)"
                        @touchend.passive="onTouchEnd($event)"
                    >
                        <img
                            :src="images[current].url"
                            alt="{{ $recipe->name }}"
                            class="h-full w-full object-cover"
                        >

                        <span
                            x-show="images[current].source || images[current].ai_label"
                            x-cloak
                            class="absolute bottom-2 right-2 inline-flex items-center rounded-full border border-white/80 bg-zinc-900/65 px-2.5 py-1 text-[0.7rem] font-medium text-white backdrop-blur-[3px]"
                            x-text="[images[current].ai_label, images[current].source].filter(Boolean).join(' · ')"
                        ></span>

                        <button
                            type="button"
                            class="absolute left-3 top-1/2 inline-flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full border border-white/80 bg-zinc-900/65 text-white backdrop-blur-[3px] transition hover:bg-zinc-900/80 active:scale-95"
                            @click="prev()"
                            aria-label="{{ __('Previous image') }}"
                        >
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
                                <path d="M15 18L9 12L15 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>

                        <button
                            type="button"
                            class="absolute right-3 top-1/2 inline-flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full border border-white/80 bg-zinc-900/65 text-white backdrop-blur-[3px] transition hover:bg-zinc-900/80 active:scale-95"
                            @click="next()"
                            aria-label="{{ __('Next image') }}"
                        >
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4">
                                <path d="M9 18L15 12L9 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>

                    <div class="flex flex-wrap justify-center gap-1.5" role="tablist" aria-label="{{ __('Recipe images') }}">
                        <template x-for="(image, index) in images" :key="`dot-${index}`">
                            <button
                                type="button"
                                class="h-2.5 w-2.5 rounded-full bg-zinc-300 transition dark:bg-zinc-700"
                                :class="{ 'scale-110 bg-zinc-800 dark:bg-zinc-300': current === index }"
                                @click="current = index"
                                :aria-label="`{{ __('Image') }} ${index + 1}`"
                            ></button>
                        </template>
                    </div>
                </div>
            @elseif ($photoUrls->isNotEmpty())
                <div class="relative overflow-hidden rounded-xl">
                    <img
                        src="{{ $photoUrls->first()['url'] }}"
                        alt="{{ $recipe->name }}"
                        class="max-h-112 w-full rounded-xl object-cover"
                    >

                    @if ($photoUrls->first()['source'] || $photoUrls->first()['ai_label'])
                        <span class="absolute bottom-2 right-2 inline-flex items-center rounded-full border border-white/80 bg-zinc-900/65 px-2.5 py-1 text-[0.7rem] font-medium text-white backdrop-blur-[3px]">
                            {{ collect([$photoUrls->first()['ai_label'], $photoUrls->first()['source']])->filter()->implode(' · ') }}
                        </span>
                    @endif
                </div>
            @endif

            <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.35fr)] md:items-start md:gap-5">
                <section
                    class="rounded-xl border border-zinc-200 bg-white p-5 md:top-24 md:p-6 dark:border-zinc-800 dark:bg-zinc-950"
                    x-data="stickyWhenFits"
                    :class="{ 'md:sticky': fits }"
                >
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h2 class="text-[1.1rem] font-semibold leading-tight text-zinc-900 dark:text-zinc-100">{{ __('Ingredients') }}</h2>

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
                    </div>

                    <div
                        x-show="changed || converted"
                        x-transition
                        x-cloak
                        class="mb-4 grid gap-1 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-400"
                    >
                        <p x-show="changed">{{ __('Servings amounts are recalculated automatically and may not be perfectly accurate.') }}</p>
                        <p x-show="converted">{{ __('Converted amounts are approximate (average weights and densities).') }}</p>
                    </div>

                    <div class="space-y-5">
                        @php($ungroupedIngredients = $recipe->ingredients->whereNull('ingredient_group_id'))

                        @if ($ungroupedIngredients->isNotEmpty())
                            <ul class="grid gap-1 text-sm leading-6 text-zinc-700 dark:text-zinc-300">
                                @foreach ($ungroupedIngredients->filter(fn ($ingredient) => ! $ingredient->ingredient_id) as $ingredient)
                                    @include('recipes.partials.ingredient', ['ingredient' => $ingredient])
                                @endforeach
                            </ul>
                        @endif

                        @foreach ($recipe->ingredientGroups as $group)
                            @php($ingredients = $recipe->ingredients->where('ingredient_group_id', $group->id))

                            <div>
                                <h3 class="mb-2 text-[0.95rem] font-semibold leading-tight text-zinc-700 dark:text-zinc-300">
                                    {{ $group->name }}
                                </h3>

                                <ul class="grid gap-1 text-sm leading-6 text-zinc-700 dark:text-zinc-300">
                                    @foreach ($ingredients->filter(fn ($ingredient) => ! $ingredient->ingredient_id) as $ingredient)
                                        @include('recipes.partials.ingredient', ['ingredient' => $ingredient])
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section
                    class="rounded-xl border border-zinc-200 bg-white p-5 md:top-24 md:p-6 dark:border-zinc-800 dark:bg-zinc-950"
                    x-data="stickyWhenFits"
                    :class="{ 'md:sticky': fits }"
                >
                    <h2 class="mb-3 text-[1.1rem] font-semibold leading-tight text-zinc-900 dark:text-zinc-100">{{ __('Preparation') }}</h2>
                    <div class="text-sm leading-7 text-zinc-700 dark:text-zinc-300 [&_blockquote]:mb-3 [&_blockquote]:text-zinc-700 [&_h1]:mb-3 [&_h1]:mt-4 [&_h1]:font-bold [&_h1]:text-zinc-900 [&_h2]:mb-3 [&_h2]:mt-4 [&_h2]:font-bold [&_h2]:text-zinc-900 [&_h3]:mb-3 [&_h3]:mt-4 [&_h3]:font-bold [&_h3]:text-zinc-900 [&_ol]:mb-3 [&_ol]:ml-4 [&_ol]:list-decimal [&_ol]:space-y-2 [&_p]:my-3 [&_ul]:my-3 [&_p:has(+_ul)]:mb-0 [&_p+ul]:mt-0 [&_ul]:ml-4 [&_ul]:list-disc [&_li>p]:my-0 *:first:mt-0 *:last:mb-0 dark:[&_blockquote]:text-zinc-300 dark:[&_h1]:text-zinc-100 dark:[&_h2]:text-zinc-100 dark:[&_h3]:text-zinc-100">
                        {!! str((string) $recipe->instructions)->sanitizeHtml() !!}
                    </div>

                    @if ($recipe->source)
                        <p class="mt-4 border-t border-zinc-200 pt-3 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            {{ __('Source') }}: {{ $recipe->source }}
                        </p>
                    @endif
                </section>
            </div>
        </article>
    </main>
</body>
</html>
