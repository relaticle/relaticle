{{-- Expects: $hasConversation. Only the full-page chat moves the URL to /chats/<id>, so a chat the side panel starts never shows Search here. --}}
@php
    $buttonClass = 'inline-flex size-8 shrink-0 items-center justify-center rounded-md text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 max-sm:size-10 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white';
@endphp

<div
    class="-ms-1.5 flex shrink-0 items-center"
    data-chat-heading-actions
    x-data="{ canSearch: @js($hasConversation), shortcut: (key) => (/Mac|iP/.test(navigator.platform) ? '⌘' : 'Ctrl+') + key }"
    x-on:chat:conversation-created.window="canSearch = /\/chats\/[^/]+\/?$/.test(window.location.pathname)"
>
    <button
        type="button"
        class="{{ $buttonClass }}"
        x-on:click="$dispatch('chat:open-switcher')"
        x-tooltip="{ content: @js(__('Switch conversation')) + ' ' + shortcut('O'), theme: $store.theme }"
        aria-label="{{ __('Switch conversation') }}"
        aria-keyshortcuts="Meta+O Control+O"
        aria-haspopup="dialog"
        data-chat-open-switcher
    >
        <x-lucide-chevrons-up-down class="size-menu-icon" aria-hidden="true" />
    </button>

    <button
        type="button"
        class="{{ $buttonClass }}"
        x-show="canSearch"
        @unless ($hasConversation) x-cloak @endunless
        x-on:click="$dispatch('chat:open-search')"
        x-tooltip="{ content: @js(__('Search this conversation')) + ' ' + shortcut('F'), theme: $store.theme }"
        aria-label="{{ __('Search this conversation') }}"
        aria-keyshortcuts="Meta+F Control+F"
        aria-haspopup="dialog"
        data-chat-open-search
    >
        <x-lucide-search class="size-menu-icon" aria-hidden="true" />
    </button>
</div>
