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

@if ($this->conversationId)
    <a
        {{ \Filament\Support\generate_href_html(\App\Filament\Pages\ChatConversation::getUrl()) }}
        aria-label="{{ __('New chat') }}"
        class="fi-phone-bar-btn"
    >
        <x-lucide-square-pen class="fi-icon" />
    </a>
@endif
