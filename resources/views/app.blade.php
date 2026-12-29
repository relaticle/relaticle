<x-filament-panels::layout>
    @unless (app()->hasDebugModeEnabled())
        <script>
            window.filamentErrorNotifications = @js(filament()->getErrorNotifications());
        </script>
    @endunless

    @viteReactRefresh
    @vite('resources/js/inertia.tsx')

    <template x-data x-teleport=".fi-topbar-start" data-page-heading-source>
        <div id="page-heading" data-page-heading class="flex w-full min-w-0 items-center gap-3 text-base font-semibold text-gray-950 sm:max-w-[50vw] sm:text-sm dark:text-white"></div>
    </template>

    @inertia

    @if ($hasComposer ?? false)
        <div hidden data-page-composer>
            @livewire('email-integration.composer', ['dock' => 'inline', 'isCalledByPage' => true])
        </div>
    @endif
</x-filament-panels::layout>
