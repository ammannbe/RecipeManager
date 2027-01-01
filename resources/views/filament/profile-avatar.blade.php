{{-- Profile (linked accounts): the profile picture from the OIDC provider, read-only; changed in the AccountManager. --}}
{{-- Inline styles: the panel uses Filament's prebuilt CSS, which lacks most Tailwind utilities. --}}
@php
    /** @var \App\Models\User $user */
    $hasPicture = $user->avatarUrl() !== null;
    $where = $managerUrl !== null
        ? '<a href="'.e($managerUrl).'" target="_blank" rel="noopener" style="font-weight: 500; color: var(--primary-600); text-decoration: underline;">'.e($managerName).'</a>'
        : e($provider);
@endphp

<div data-profile-avatar style="display: flex; align-items: center; gap: 1rem;">
    <x-filament-panels::avatar.user :user="$user" size="lg" style="flex-shrink: 0;" />

    <div style="font-size: 0.875rem;">
        <p style="margin: 0; font-weight: 500;">{{ __('Profile picture') }}</p>
        <p style="margin: 0.125rem 0 0; color: var(--gray-500);">
            {!! $hasPicture ? __('You change it in “:name”.', ['name' => $where]) : __('You can add one in “:name”.', ['name' => $where]) !!}
        </p>
    </div>
</div>
