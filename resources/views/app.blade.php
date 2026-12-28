<x-filament-panels::layout>
    @unless (app()->hasDebugModeEnabled())
        <script>
            window.filamentErrorNotifications = @js(filament()->getErrorNotifications());
        </script>
    @endunless

    @viteReactRefresh
    @vite('resources/js/inertia.tsx')

    <template x-data x-teleport=".fi-topbar-start" data-page-heading-source>
        <div id="page-heading" data-page-heading class="fi-topbar-page-heading"></div>
    </template>

    @inertia

    @isset($dialogs)
        @livewire($dialogs, $dialogProps ?? [])
    @endisset
</x-filament-panels::layout>
