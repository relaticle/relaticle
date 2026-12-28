<x-filament-panels::layout>
    @viteReactRefresh
    @vite('resources/js/inertia.tsx')

    <template x-data x-teleport=".fi-topbar-start" data-page-heading-source>
        <div data-page-heading class="fi-topbar-page-heading">
            <div id="page-heading" class="contents"></div>
        </div>
    </template>

    @inertia
</x-filament-panels::layout>
