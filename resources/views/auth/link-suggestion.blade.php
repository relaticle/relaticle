<x-layouts::filament-standalone :title="__('auth.link.suggestion.heading', ['provider' => $provider->label()])">
    <div class="flex min-h-dvh flex-col items-center justify-center gap-8 px-4 py-8 max-sm:justify-start sm:px-6">
        <header class="flex justify-center">
            <a href="{{ url('/') }}">
                <x-brand.logo-lockup size="md" class="text-black dark:text-white" />
            </a>
        </header>

        <main class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 text-center shadow-sm sm:p-8 dark:border-gray-800 dark:bg-gray-900">
            <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-500/20">
                <x-filament::icon :icon="$provider->icon()" class="size-6 text-gray-500 dark:text-gray-400" />
            </div>

            <h1 class="mt-5 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">
                {{ __('auth.link.suggestion.heading', ['provider' => $provider->label()]) }}
            </h1>

            <p class="mt-3 break-words font-medium text-gray-950 dark:text-white">{{ $email }}</p>

            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                {{ __('auth.link.suggestion.description', ['provider' => $provider->label()]) }}
            </p>

            <div class="mt-8 space-y-3" x-data="{ submitting: false }" x-on:submit="if (submitting) { $event.preventDefault(); return } submitting = true">
                <form method="POST" action="{{ route('auth.link-suggestion.store') }}">
                    @csrf
                    <x-filament::button type="submit" class="w-full justify-center" x-bind:disabled="submitting">
                        {{ __('auth.link.suggestion.connect') }}
                    </x-filament::button>
                </form>

                <form method="POST" action="{{ route('auth.link-suggestion.destroy') }}">
                    @csrf
                    @method('DELETE')
                    <x-filament::button type="submit" color="gray" class="w-full justify-center" x-bind:disabled="submitting">
                        {{ __('auth.link.suggestion.skip') }}
                    </x-filament::button>
                </form>
            </div>
        </main>
    </div>
</x-layouts::filament-standalone>
