{{--
    Override of Filament's user avatar (user menu, account widget, profile): the profile picture from the OIDC
    provider (User::getFilamentAvatarUrl()) is loaded without referrer, lazily, and falls back to the default
    avatar (initials) when it cannot be loaded (removed, provider down, offline). Empty alt: the menu button
    and the profile carry the name; the image is decorative.
--}}
@props([
    'user' => filament()->auth()->user(),
])

@php
    $src = filament()->getUserAvatarUrl($user);
    $fallback = app(filament()->getDefaultAvatarProvider())->get($user);
    $remote = $src !== $fallback;
@endphp

<x-filament::avatar
    :src="$src"
    alt=""
    referrerpolicy="no-referrer"
    loading="lazy"
    decoding="async"
    :onerror="$remote ? 'this.onerror=null;this.src='.\Illuminate\Support\Js::from($fallback)->toHtml() : null"
    :attributes="
        \Filament\Support\prepare_inherited_attributes($attributes)
            ->class(['fi-user-avatar'])
    "
/>
