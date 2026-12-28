<x-filament-panels::layout>
    @viteReactRefresh
    @vite('resources/js/inertia.tsx')

    <template x-data x-teleport=".fi-topbar-start" data-page-heading-source>
        <div id="page-heading" data-page-heading class="fi-topbar-page-heading"></div>
    </template>

    @inertia

    @isset($dialogs)
        {{-- React moves the open tab from here into its own page. --}}
        <div hidden><div id="company-tab"></div></div>

        @livewire($dialogs, $dialogProps ?? [])
    @endisset
</x-filament-panels::layout>
