{{-- The web access request: the whole dock while it is the only step. Expects $step and $proposal. --}}
@php
    $reason = is_string($proposal->display_data['reason'] ?? null) ? $proposal->display_data['reason'] : '';
@endphp

<div
    class="px-4 pb-2 pt-3"
    wire:key="web-access-{{ $step['id'] }}"
    data-web-access-dock
>
    <div class="flex items-start gap-2.5">
        <span class="chat-block-icon mt-px" aria-hidden="true">
            <x-lucide-globe />
        </span>

        <div class="min-w-0 flex-1">
            <p class="break-words text-sm leading-6 text-gray-900 dark:text-white">
                <span class="font-semibold">{{ __('Search web:') }}</span>
                <span data-web-access-query>{{ $step['summary'] }}</span>
            </p>
            <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300" data-web-access-note>
                {{ __(':name wants to search the web for this.', ['name' => config('chat.assistant_name')]) }}
            </p>
            @if ($reason !== '')
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-web-access-reason>{{ $reason }}</p>
            @endif
        </div>
    </div>
</div>

@error('resolve')
    <x-chat::notice tone="error" class="mx-4 mb-3" role="alert">
        <span>{{ $message }}</span>
    </x-chat::notice>
@enderror

<div class="chat-block-footer justify-end">
    <button
        type="button"
        wire:click="rejectStep(@js($step['id']))"
        wire:loading.attr="disabled"
        class="chat-button"
    >
        {{ __('Deny') }}
    </button>

    <button
        type="button"
        wire:click="approveAlways(@js($step['id']))"
        wire:loading.attr="disabled"
        class="chat-button chat-button-secondary"
    >
        {{ __('Always allow') }}
    </button>

    <button
        type="button"
        wire:click="approveStep(@js($step['id']))"
        wire:loading.attr="disabled"
        data-proposal-shortcut
        class="chat-button chat-button-primary shadow-xs"
    >
        <x-lucide-refresh-cw class="h-3 w-3 motion-safe:animate-spin" wire:loading wire:target="approveStep" aria-hidden="true" />
        <span>{{ __('Allow') }}</span>
        <kbd
            x-data
            x-text="/Mac|iP/.test(navigator.platform) ? '⌘⏎' : 'Ctrl+⏎'"
            class="chat-kbd-on-primary"
        ></kbd>
    </button>
</div>
