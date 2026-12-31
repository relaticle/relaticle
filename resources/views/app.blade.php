{{-- The document of every React page. Livewire, Alpine and Filament's scripts stay out of it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') }}" class="fi">
    <head>
        @include('filament.app.react-head')
        <meta name="workspace" content="{{ filament()->getTenant()?->getKey() }}">
        @include('filament.app.resizable-width-preferences')
        <style>
            :root {
                --sidebar-width: {{ filament()->getSidebarWidth() }};
                --sidebar-collapsed-width: {{ filament()->getCollapsedSidebarWidth() }};
            }
        </style>
        @include('chat::filament.app.record-chip-icons')
        <script>
            window.echoSettings = @js(config('filament.broadcasting.echo'));
        </script>

        @viteReactRefresh
        @vite(['resources/js/inertia.tsx', \App\Web\Frame\Support\PageScript::of($page['component'])])
        @inertiaHead
    </head>
    <body class="fi-body fi-panel-app bg-(--surface-page-bg)">
        @inertia

        <div data-frame-placeholder aria-hidden="true" class="flex h-dvh">
            <div class="w-(--sidebar-width) shrink-0 border-r border-gray-200/60 bg-(--surface-sidebar-bg) max-lg:hidden dark:border-white/10"></div>
            <div class="h-(--topbar-height) flex-1 border-b border-(--border-subtle)"></div>
        </div>
    </body>
</html>
