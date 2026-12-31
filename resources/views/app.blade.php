{{-- The document of every React page. Livewire, Alpine and Filament's scripts stay out of it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') }}" class="fi">
    <head>
        @include('filament.app.appearance-preference')
        @include('filament.app.resizable-width-preferences')

        <meta charset="utf-8">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($favicon = filament()->getFavicon())
            <link rel="icon" href="{{ $favicon }}">
        @endif

        @filamentStyles
        {{ filament()->getTheme()->getHtml() }}
        {{ filament()->getFontPreloadHtml() }}
        {{ filament()->getFontHtml() }}
        <style>
            :root {
                --font-family: '{!! filament()->getFontFamily() !!}';
                --font-family-mono: '{!! filament()->getMonoFontFamily() !!}';
                --font-family-serif: '{!! filament()->getSerifFontFamily() !!}';
                --sidebar-width: {{ filament()->getSidebarWidth() }};
                --sidebar-collapsed-width: {{ filament()->getCollapsedSidebarWidth() }};
                --default-theme-mode: {{ filament()->getDefaultThemeMode()->value }};
            }
        </style>
        @include('filament.app.accent-palettes', ['accents' => \App\Enums\AccentColor::cases()])

        {{-- Before the first paint, so a dark page never flashes white. lib/theme.ts takes over from here. --}}
        <script>
            {
                const theme = localStorage.getItem('filament:theme:mode') ?? @js(filament()->getDefaultThemeMode()->value);

                document.documentElement.classList.toggle('dark', theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches));
            }
        </script>
        @include('filament.app.analytics')
        @include('filament.app.web-app-meta')
        @include('chat::filament.app.record-chip-icons')
        <script>
            window.echoSettings = @js(config('filament.broadcasting.echo'));
            window.filamentErrorNotifications = @js(app()->hasDebugModeEnabled() ? null : filament()->getErrorNotifications());
        </script>

        @viteReactRefresh
        @vite(['resources/js/inertia.tsx', "resources/js/pages/{$page['component']}.tsx"])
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
