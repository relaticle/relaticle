<x-layouts::filament-standalone :title="__('sequences::work.unsubscribe_title')">
    <div class="flex min-h-screen flex-col">
        <main class="flex flex-1 items-center justify-center p-4 sm:p-6">
            <div data-unsubscribe class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-8 text-center shadow-sm dark:border-gray-800 dark:bg-gray-900">
                @if ($workspace === null)
                    <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('sequences::work.unsubscribe_invalid') }}</h1>
                    <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">{{ __('sequences::work.unsubscribe_invalid_body') }}</p>
                @elseif ($done)
                    <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('sequences::work.unsubscribe_done_heading') }}</h1>
                    <p class="mt-3 text-sm text-gray-600 wrap-anywhere dark:text-gray-400">{{ __('sequences::work.unsubscribe_done_body', ['workspace' => $workspace, 'address' => $address]) }}</p>
                @else
                    <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('sequences::work.unsubscribe_heading') }}</h1>
                    <p class="mt-3 text-sm text-gray-600 wrap-anywhere dark:text-gray-400">{{ __('sequences::work.unsubscribe_body', ['workspace' => $workspace, 'address' => $address]) }}</p>
                    <form method="POST" action="{{ url()->current() }}" class="mt-6">
                        <button type="submit" data-confirm-unsubscribe class="inline-flex w-full items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">
                            {{ __('sequences::work.unsubscribe_confirm') }}
                        </button>
                    </form>
                @endif
            </div>
        </main>
    </div>
</x-layouts::filament-standalone>
