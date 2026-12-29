<div
    x-data="chatInterface(@js($start))"
    x-on:keydown="onChatRootKeydown($event)"
    x-on:chat:focus-editor.window="if ($event.detail?.context === @js($context ?? 'conversation')) localEditor()?.focus()"
    x-on:chat:editor-arrow-up.window="if ($event.detail?.context === @js($context ?? 'conversation')) maybeEditLastUserMessage()"
    @if (($context ?? 'conversation') === 'conversation')
        x-on:keydown.window="onChatPageKeydown($event)"
    @endif
    x-on:chat:context-updated.window="
        pageContext = ($event.detail.type && $event.detail.id) ? { type: $event.detail.type, id: $event.detail.id } : null;
        pageContextLabel = $event.detail.label ?? null;
        pageContextDismissed = false;
        pageContextConsumed = false;
    "
    data-chat-context="{{ $context ?? 'conversation' }}"
    class="relative flex h-full flex-col bg-[var(--surface-canvas-bg)]"
>
    @include('chat::livewire.chat.partials._transcript')

    @include('chat::livewire.chat.partials._composer')

    {{-- Full-page chat only: the switcher never opens on the side panel's own
         nested chatInterface instance (see onChatRootKeydown's context guard),
         and rendering the overlay markup there too would leave two identical
         role="dialog" aria-label="Switch conversation" nodes on every page
         that hosts the side panel, i.e. nearly every app page. --}}
    @if (($context ?? 'conversation') === 'conversation')
        @include('chat::livewire.chat.partials._switcher')
        @include('chat::livewire.chat.partials._message-search')
    @endif
</div>

@script
<script>
Alpine.data('chatInterface', (start) => window.ChatModules.conversation({
    settings: @js($settings),
    models: @js($models),
    start,
}));
</script>
@endscript
