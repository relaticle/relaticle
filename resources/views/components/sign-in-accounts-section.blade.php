<div class="space-y-4">
    <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
        @forelse ($this->accounts as $account)
            @php($provider = \App\Enums\SocialiteProvider::from($account->provider_name))
            <div wire:key="sign-in-account-{{ $account->id }}" class="flex items-center justify-between gap-4 p-4 {{ ! $loop->last ? 'border-b border-gray-200 dark:border-gray-700' : '' }}">
                <div class="flex min-w-0 items-center gap-3">
                    <x-filament::icon :icon="$provider->icon()" class="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
                    <div class="min-w-0 space-y-1">
                        <p class="truncate font-medium text-gray-900 dark:text-white">{{ $account->email ?? $provider->label() }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('profile.sections.sign_in_accounts.added', ['time' => $account->created_at?->diffForHumans() ?? '']) }}
                            @if ($account->email === null)
                                <span class="mx-1 opacity-50">·</span>
                                {{ __('profile.sections.sign_in_accounts.address_unknown') }}
                            @endif
                        </p>
                    </div>
                </div>

                <div class="shrink-0">
                    @if ($this->authUser()->canSignInWithout($account))
                        {{ ($this->disconnectAccountAction)(['accountId' => $account->id]) }}
                    @else
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('profile.sections.sign_in_accounts.only_method') }}</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-sm text-gray-500 dark:text-gray-400">
                {{ __('profile.sections.sign_in_accounts.empty') }}
            </div>
        @endforelse
    </div>

    <div class="flex flex-wrap gap-3">
        @foreach (\App\Enums\SocialiteProvider::available() as $provider)
            {{ ($this->connectAccountAction)(['provider' => $provider->value]) }}
        @endforeach
    </div>
</div>
