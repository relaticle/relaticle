<x-layouts::filament-standalone :title="__('sequences::work.unsubscribe_title')">
    <div class="flex min-h-screen flex-col">
        <header class="flex justify-center px-6 pt-10">
            <a href="{{ url('/') }}">
                <x-brand.logo-lockup size="lg" class="text-black dark:text-white" />
            </a>
        </header>

        <main class="flex flex-1 items-center justify-center p-4 sm:p-6">
            <div data-unsubscribe class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-8 text-center shadow-sm dark:border-gray-800 dark:bg-gray-900">
                @if ($workspace === null)
                    <x-filament::icon icon="lucide-link-2-off" class="mx-auto mb-4 size-8 text-gray-400 dark:text-gray-500" />
                    <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('sequences::work.unsubscribe_invalid') }}</h1>
                    <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">{{ __('sequences::work.unsubscribe_invalid_body') }}</p>
                @elseif ($done)
                    <x-filament::icon icon="lucide-circle-check" class="mx-auto mb-4 size-8 text-success-600 dark:text-success-400" />
                    <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('sequences::work.unsubscribe_done_heading') }}</h1>
                    <p class="mt-3 text-sm text-gray-600 wrap-anywhere dark:text-gray-400">{{ __('sequences::work.unsubscribe_done_body', ['workspace' => $workspace, 'address' => $address]) }}</p>
                @else
                    <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('sequences::work.unsubscribe_heading') }}</h1>
                    <p class="mt-3 text-sm text-gray-600 wrap-anywhere dark:text-gray-400">{{ __('sequences::work.unsubscribe_body', ['workspace' => $workspace, 'address' => $address]) }}</p>
                    <form method="POST" action="{{ url()->current() }}" class="mt-6">
                        <x-filament::button type="submit" class="w-full justify-center" data-confirm-unsubscribe>
                            {{ __('sequences::work.unsubscribe_confirm') }}
                        </x-filament::button>
                    </form>
                @endif
            </div>
        </main>
    </div>
</x-layouts::filament-standalone>
