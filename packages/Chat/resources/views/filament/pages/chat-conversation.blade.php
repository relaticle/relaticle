<x-filament-panels::page>
    @unless ($conversationId)
        {{-- Chats start on Home, so nobody should sit on a blank transcript, except on a phone, where
             this page is the assistant's own tab. It also answers without an id in two cases, and both must survive:
             the Home composer hands its draft over through sessionStorage before
             navigating here, and `?prompt=` deep links seed the first message. --}}
        <script>
            (() => {
                const handedOver = sessionStorage.getItem('chat:bootstrap')
                    || new URLSearchParams(window.location.search).has('prompt')

                // Must match the max-sm: breakpoint that shows the tab bar.
                if (!handedOver && !window.matchMedia('(width < 40rem), (width < 64rem) and (height < 30rem)').matches) {
                    window.location.replace(@js(\App\Filament\Pages\Dashboard::getUrl()))
                }
            })()
        </script>
    @endunless

    {{-- The shared page heading lives in the topbar. The conversation surface
         starts directly beneath it and fills what the topbar, the phone tab bar, the keyboard and the safe areas leave. --}}
    <div class="-mx-4 -mb-6 -mt-6 flex flex-1 flex-col sm:-mx-6" style="height: calc(100dvh - var(--topbar-height) - var(--bottom-nav-height) - env(safe-area-inset-top) - max(env(safe-area-inset-bottom), var(--keyboard-height, 0px)));">
        <livewire:chat.chat-interface
            :conversation-id="$conversationId"
            :initial-message="$initialMessage"
            :initial-model="$initialModel"
        />
    </div>
</x-filament-panels::page>
