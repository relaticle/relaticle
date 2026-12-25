{{-- The Inbox lives in the sidebar and may still be loading, so the tap waits in the store until it is there. --}}
<div class="fi-phone-home-only flex items-center">
    <button
        type="button"
        x-data
        x-on:click.stop="Alpine.store('inboxOpener', $el)"
        aria-haspopup="dialog"
        aria-label="{{ __('filament/panel.phone.inbox') }}"
        class="fi-phone-bar-btn fi-phone-inbox-btn"
    >
        <x-filament::icon icon="lucide-inbox" />
        <span x-cloak x-show="$store.inbox > 0" x-text="$store.inbox > 99 ? '99+' : $store.inbox" class="fi-phone-bar-badge"></span>
    </button>

    @include('filament.app.phone-create-menu')
</div>
