<div class="space-y-4">
    <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
        @forelse ($this->accounts as $account)
            @php($removable = $this->accounts->count() > 1 || $this->authUser()->canSignInWithout($account))
            <div wire:key="sign-in-account-{{ $account->id }}" class="flex items-center justify-between gap-4 p-4 {{ ! $loop->last ? 'border-b border-gray-200 dark:border-gray-700' : '' }}">
                <div class="flex min-w-0 items-center gap-3">
                    <x-filament::icon :icon="$account->provider()->icon()" class="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
                    <div class="min-w-0 space-y-1">
                        <p class="break-words font-medium text-gray-900 dark:text-white">{{ $account->email ?? $account->provider()->label() }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('profile.sections.sign_in_accounts.added', ['time' => $account->created_at?->diffForHumans() ?? '']) }}
                            @if ($account->email === null)
                                <span class="mx-1 opacity-50">·</span>
                                {{ __('profile.sections.sign_in_accounts.address_unknown') }}
                            @endif
                            @if (! $removable)
                                <span class="mx-1 opacity-50">·</span>
                                {{ __('profile.sections.sign_in_accounts.only_method') }}
                            @endif
                        </p>
                    </div>
                </div>

                @if ($removable)
                    <div class="shrink-0">
                        {{ ($this->disconnectAccountAction)(['accountId' => $account->id]) }}
                    </div>
                @endif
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
