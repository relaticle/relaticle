@assets
    @vite('resources/js/passkeys.js')
@endassets

<x-layouts::filament-standalone :title="__('auth.confirm.heading')">
    <div class="flex min-h-dvh flex-col items-center justify-center gap-8 px-4 py-8 max-sm:justify-start sm:px-6">
        <header class="flex justify-center">
            <a href="{{ url('/') }}">
                <x-brand.logo-lockup size="md" class="text-black dark:text-white" />
            </a>
        </header>

        <main class="flex w-full justify-center">
            <div
                class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-8 dark:border-gray-800 dark:bg-gray-900"
                x-data="{
                    submitting: false,
                    waiting: false,
                    error: null,

                    async verify() {
                        this.waiting = true
                        this.error = null

                        try {
                            const result = await window.Passkeys.verify({
                                routes: {
                                    options: @js(route('passkey.confirm-options')),
                                    submit: @js(route('passkey.confirm')),
                                },
                            })

                            window.location.href = result.redirect
                        } catch (e) {
                            this.waiting = false

                            if (e?.name !== 'UserCancelledError') {
                                this.error = e.message
                            }
                        }
                    },
                }"
            >
                <div class="text-center">
                    <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-primary-50 dark:bg-primary-500/10">
                        <x-filament::icon icon="lucide-shield-ellipsis" class="size-6 text-primary-600 dark:text-primary-400" />
                    </div>

                    <h1 class="mt-5 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">
                        {{ __('auth.confirm.heading') }}
                    </h1>

                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('auth.confirm.description') }}
                    </p>
                </div>

                @if (session('error'))
                    <p role="alert" class="mt-5 text-sm text-danger-600 dark:text-danger-400">{{ session('error') }}</p>
                @endif

                <x-input-error for="identity" role="alert" class="mt-5" />

                @if ($hasPassword)
                    <form
                        method="POST"
                        action="{{ route('password.confirm.store') }}"
                        class="mt-8 space-y-5"
                        x-on:submit="if (submitting) { $event.preventDefault(); return } submitting = true"
                    >
                        @csrf

                        <div>
                            <label for="password" class="mb-2 block text-sm font-medium text-gray-950 dark:text-white">
                                {{ __('profile.form.password.label') }}
                            </label>

                            <x-filament::input.wrapper :valid="! $errors->has('password')">
                                <x-filament::input
                                    id="password"
                                    name="password"
                                    type="password"
                                    autocomplete="current-password"
                                    :aria-describedby="$errors->has('password') ? 'confirm-password-error' : null"
                                    autofocus
                                />
                            </x-filament::input.wrapper>

                            <x-input-error for="password" id="confirm-password-error" role="alert" class="mt-2" />
                        </div>

                        <x-filament::button type="submit" class="w-full justify-center" x-bind:disabled="submitting">
                            <span x-text="submitting ? @js(__('auth.confirm.verifying')) : @js(__('auth.confirm.continue'))">{{ __('auth.confirm.continue') }}</span>
                        </x-filament::button>
                    </form>
                @endif

                @if ($hasPasskey)
                    @if ($hasPassword)
                        <x-auth.or-divider />
                    @endif

                    <div @class(['space-y-3', 'mt-6' => $hasPassword, 'mt-5' => ! $hasPassword])>
                        <x-filament::button
                            type="button"
                            color="gray"
                            class="w-full justify-center"
                            x-bind:disabled="waiting"
                            x-on:click="verify()"
                        >
                            <span x-text="waiting ? @js(__('auth.confirm.passkey_waiting')) : @js(__('auth.confirm.use_passkey'))">{{ __('auth.confirm.use_passkey') }}</span>
                        </x-filament::button>

                        <template x-if="error">
                            <div class="space-y-3 text-center">
                                <p x-text="error" role="alert" class="text-sm text-danger-600 dark:text-danger-400"></p>

                                <x-filament::button type="button" color="gray" size="sm" x-on:click="verify()">
                                    {{ __('auth.confirm.passkey_retry') }}
                                </x-filament::button>
                            </div>
                        </template>
                    </div>
                @endif

                @if (! $hasPassword && $providers !== [])
                    <div class="mt-5 space-y-3">
                        @foreach ($providers as $provider)
                            <a href="{{ route('auth.socialite.confirm.redirect', ['provider' => $provider->value]) }}" class="block">
                                <x-filament::button color="gray" :icon="$provider->icon()" class="w-full justify-center" tag="span">
                                    {{ __('auth.confirm.continue_with_provider', ['provider' => $provider->label()]) }}
                                </x-filament::button>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </main>
    </div>
</x-layouts::filament-standalone>
