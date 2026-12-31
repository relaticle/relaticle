{{-- What the document of every React page starts with, before its own script. --}}
@include('filament.app.appearance-preference')

<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="page-errors" content="{{ route('filament.app.page-errors.store') }}">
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
@includeWhen($isMeasured ?? true, 'filament.app.analytics')
@include('filament.app.web-app-meta')
<script>
    window.filamentErrorNotifications = @js(app()->hasDebugModeEnabled() ? null : filament()->getErrorNotifications());
    window.clipboardBlocked = @js(__('custom-attributes::custom-attributes.value_menu.clipboard_denied'));
    window.outdated = @js(trans('filament/panel.page_outdated'));
    window.sessionOver = @js([...trans('auth.session_over'), 'url' => filament()->getLoginUrl()]);
</script>
