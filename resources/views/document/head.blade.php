{{-- What the document of every page starts with, before its own script. --}}
@include('document.accent')

<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="page-errors" content="{{ route('app.page-errors.store') }}">

@filamentStyles
@vite(config('relaticle.theme'))
@foreach (\App\Web\Frame\Support\PageFont::preloads() as $font)
    <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
@endforeach
<style>
    :root {
        --font-family: 'Inter Variable';
        --font-family-mono: 'ui-monospace';
        --font-family-serif: 'ui-serif';
        --default-theme-mode: system;
    }
</style>
@include('document.accent-palettes', ['accents' => \App\Enums\AccentColor::cases()])

{{-- Before the first paint, so a dark page never flashes white. lib/theme.ts takes over from here. --}}
<script>
    {
        const theme = localStorage.getItem('filament:theme:mode') ?? 'system';

        document.documentElement.classList.toggle('dark', theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches));
    }
</script>
@includeWhen($isMeasured ?? true, 'document.analytics')
@include('document.web-app-meta')
<script>
    window.requestFailed = @js(app()->hasDebugModeEnabled() ? null : trans('filament-panels::error-notifications'));
    window.clipboardBlocked = @js(__('custom-attributes::custom-attributes.value_menu.clipboard_denied'));
    window.outdated = @js(trans('filament/panel.page_outdated'));
    window.sessionOver = @js([...trans('auth.session_over'), 'url' => route('app.login')]);
</script>
