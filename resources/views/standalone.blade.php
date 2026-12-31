{{-- The document of a React page that fills the window on its own, such as sign-in. --}}
@php
    $component = $page['component'];
    $isStep = str_starts_with($component, 'Steps/');

    // The logo stands where React draws it. In a card its place depends on the card, so there it only waits unseen.
    [$paper, $logoPlace, $logoSize] = match (true) {
        in_array($component, ['Auth/ScheduledDeletion', 'Steps/ConnectorConsent'], true) => ['bg-gray-50', 'invisible', 'md'],
        in_array($component, ['Steps/Invitation', 'Steps/Unsubscribe'], true) => ['bg-white', 'px-6 pt-10', 'lg'],
        $isStep => ['bg-white', 'invisible px-4 max-sm:visible max-sm:pt-9.5', 'md'],
        str_starts_with($component, 'Auth/') => ['bg-gray-50', 'px-6 pt-10', 'lg'],
        str_starts_with($component, 'Standalone/') => ['bg-gray-50', 'px-6 pt-10 sm:pt-14', 'md'],
        default => ['bg-white', 'pt-22 pb-6 max-sm:justify-start max-sm:p-4', 'md'],
    };
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') }}" class="fi">
    <head>
        {{-- A step may carry a secret in its address, and its session keeps what analytics counts for the page that follows. --}}
        @include('filament.app.react-head', ['isMeasured' => ! $isStep])

        @if ($isStep)
            <meta name="robots" content="noindex, nofollow">
        @endif

        @if ($component === 'Auth/SignIn')
            {{ \Filament\Support\Facades\FilamentView::renderHook(\App\Providers\Filament\AppPanelProvider::SIGN_IN_DOCUMENT) }}
        @endif

        @viteReactRefresh
        @vite(['resources/js/standalone.tsx', \App\Web\Frame\Support\PageScript::of($component)])
        @inertiaHead
    </head>
    <body class="fi-body fi-panel-app {{ $paper }} dark:bg-gray-950">
        @inertia

        {{-- The logo stands here before the script runs, and React draws it from here. --}}
        <div data-frame-placeholder aria-hidden="true" class="flex justify-center {{ $logoPlace }}">
            <x-brand.logo-lockup id="logo" :size="$logoSize" class="text-black dark:text-white" />
        </div>
    </body>
</html>
