{{-- The document of a React page that fills the window on its own, such as sign-in. --}}
@php
    $isAccountPage = str_starts_with($page['component'], 'Auth/');
    $isSetupPage = str_starts_with($page['component'], 'Onboarding/');
    $isLogoOnTop = $page['component'] !== 'Auth/ScheduledDeletion';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') }}" class="fi">
    <head>
        @include('filament.app.react-head')

        @if ($page['component'] === 'Auth/SignIn')
            {{ \Filament\Support\Facades\FilamentView::renderHook(\App\Providers\Filament\AppPanelProvider::SIGN_IN_DOCUMENT) }}
        @endif

        @viteReactRefresh
        @vite(['resources/js/standalone.tsx', \App\Web\Frame\Support\PageScript::of($page['component'])])
        @inertiaHead
    </head>
    <body @class(['fi-body fi-panel-app', 'bg-gray-50 dark:bg-gray-950' => ! $isSetupPage, 'bg-white dark:bg-gray-950' => $isSetupPage])>
        @inertia

        {{-- The logo stands here before the script runs, and React draws it from here. --}}
        <div data-frame-placeholder aria-hidden="true" @class([
            'flex justify-center',
            'px-6 pt-10' => ! $isSetupPage,
            'sm:pt-14' => ! $isSetupPage && ! $isAccountPage,
            'pt-22 pb-6 max-sm:justify-start max-sm:p-4' => $isSetupPage,
            'invisible' => ! $isLogoOnTop,
        ])>
            <x-brand.logo-lockup id="logo" :size="$isAccountPage ? 'lg' : 'md'" class="text-black dark:text-white" />
        </div>
    </body>
</html>
