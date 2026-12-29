{{-- The document and the windows that are still Livewire. React draws the frame and the page. --}}
<x-filament-panels::layout.base class="bg-(--surface-page-bg)">
    @unless (app()->hasDebugModeEnabled())
        <script>
            window.filamentErrorNotifications = @js(filament()->getErrorNotifications());
        </script>
    @endunless

    @viteReactRefresh
    @vite('resources/js/inertia.tsx')

    @inertia

    <div data-frame-placeholder aria-hidden="true" class="flex h-dvh">
        <div class="w-(--sidebar-width) shrink-0 border-r border-gray-200/60 bg-(--surface-sidebar-bg) max-lg:hidden dark:border-white/10"></div>
        <div class="h-(--topbar-height) flex-1 border-b border-(--border-subtle)"></div>
    </div>

    <div hidden data-page-guide>
        @livewire(\App\Livewire\App\Onboarding\ActivationChecklist::class)
    </div>

    @if ($hasComposer ?? false)
        <div hidden data-page-composer>
            @livewire('email-integration.composer', ['dock' => 'inline', 'isCalledByPage' => true])
        </div>
    @endif

    <template id="sheet-bar">@include('filament.app.sheet-bar')</template>
    <template id="picker-bar">@include('filament.app.picker-bar')</template>
    @include('filament.app.discard-changes')
</x-filament-panels::layout.base>
