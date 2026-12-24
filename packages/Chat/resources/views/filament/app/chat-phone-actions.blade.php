<button
    type="button"
    x-data
    x-on:click.stop="window.Livewire.dispatch('chat:open-all-chats')"
    aria-haspopup="dialog"
    aria-label="{{ __('filament/panel.phone.history') }}"
    class="fi-phone-bar-btn"
>
    <x-lucide-history class="fi-icon" />
</button>

{{-- The first message turns this page into a conversation without a reload. --}}
<a
    {{ \Filament\Support\generate_href_html(\App\Filament\Pages\ChatConversation::getUrl()) }}
    x-data="{ started: @js($this->conversationId !== null) }"
    x-show="started"
    @if ($this->conversationId === null) x-cloak @endif
    x-on:chat:conversation-created.window="started = true"
    aria-label="{{ __('New chat') }}"
    class="fi-phone-bar-btn"
>
    <x-lucide-square-pen class="fi-icon" />
</a>
