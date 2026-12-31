{{-- The document of every page inside a workspace. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') }}" class="fi">
    <head>
        @include('document.head')
        <meta name="workspace" content="{{ resolve(\App\Support\CurrentWorkspace::class)->get()?->getKey() }}">
        @include('document.widths')
        <style>
            :root {
                --sidebar-width: 18rem;
                --sidebar-collapsed-width: 3rem;
            }
        </style>
        @include('chat::document.record-chip-icons')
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
