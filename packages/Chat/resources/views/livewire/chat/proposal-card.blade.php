<div class="flex min-h-0 flex-col">
    @if ($proposal)
        {{-- The block surface the read results use, lifted by a small shadow: the primary button carries the decision. --}}
        {{-- fi-fixed-positioning-context makes a Select open its options with
             position: fixed, so the steps scroller below cannot clip them. --}}
        <div class="chat-block chat-block-elevated fi-fixed-positioning-context flex min-h-0 flex-col">
            @if ($header)
                <div class="chat-block-header">
                    <span class="chat-block-icon" aria-hidden="true"><x-lucide-list-todo /></span>
                    <p class="chat-block-title flex-1 tabular-nums">{{ $header['text'] }}</p>
                    @if ($header['ownApprovals'] > 0)
                        <span class="chat-block-meta inline-flex items-center gap-1 tabular-nums">
                            <x-lucide-lock class="size-3 shrink-0" aria-hidden="true" />
                            <span>+{{ $header['ownApprovals'] }} &middot; {{ __('Own approval') }}</span>
                        </span>
                    @endif
                </div>
            @endif

            @if ($webAccess)
                @include('chat::livewire.chat.partials._dock-web-access', ['step' => $steps[0]])
            @else
            {{-- A plan can be taller than the dock: the lines scroll, so the
                 decision buttons never leave the viewport. --}}
            <div @class([
                'min-h-0 flex-1 overflow-y-auto overscroll-contain pb-2',
                'divide-y divide-[var(--border-subtle)]' => $isPlan,
            ])>
                @foreach ($steps as $step)
                    @include('chat::livewire.chat.partials._dock-step', ['step' => $step, 'isPlan' => $isPlan])
                @endforeach
            </div>

            @error('resolve')
                <x-chat::notice tone="error" class="mx-4 mb-3" role="alert">
                    <span>{{ $message }}</span>
                </x-chat::notice>
            @enderror

            {{-- Footer: the decision. Separated by a hairline so it reads as one
                 deliberate step: a plain-text discard and a brand-colored confirm,
                 with the genuinely destructive delete in red. --}}
            <div class="chat-block-footer">
                <div class="ms-auto flex items-center gap-2">
                <button
                    type="button"
                    wire:key="discard-{{ $discard['action'] }}-{{ $steps[0]['id'] ?? '' }}"
                    wire:click="{{ $discard['action'] }}"
                    wire:loading.attr="disabled"
                    @if ($waitsToArm)
                        x-data="{ armed: false }"
                        x-init="setTimeout(() => armed = true, 700)"
                        x-bind:disabled="{{ $discard['isBlocked'] ? 'true' : '! armed' }}"
                    @endif
                    @disabled($discard['isBlocked'])
                    @if ($discard['hint']) title="{{ $discard['hint'] }}" @endif
                    class="chat-button motion-safe:active:scale-[0.98]"
                >
                    {{ $discard['label'] }}
                </button>

                @if ($primary)
                <button
                    type="button"
                    wire:key="primary-{{ $primary['action'] }}-{{ $steps[0]['id'] ?? '' }}"
                    wire:click="{{ $primary['action'] }}"
                    wire:loading.attr="disabled"
                    @if ($primary['hasShortcut']) data-proposal-shortcut @endif
                    @if ($waitsToArm)
                        x-data="{ armed: false }"
                        x-init="setTimeout(() => armed = true, 700)"
                        x-bind:disabled="{{ $primary['isBlocked'] ? 'true' : '! armed' }}"
                    @endif
                    @disabled($primary['isBlocked'])
                    @if ($primary['hint']) title="{{ $primary['hint'] }}" @endif
                    @class([
                        'chat-button shadow-xs motion-safe:active:scale-[0.98]',
                        'chat-button-danger' => $primary['isDestructive'],
                        'chat-button-primary' => ! $primary['isDestructive'],
                    ])
                >
                    <x-lucide-refresh-cw class="h-3 w-3 motion-safe:animate-spin" wire:loading wire:target="{{ $primary['action'] }}" aria-hidden="true" />
                    <span>{{ $primary['label'] }}</span>
                    @if ($primary['hasShortcut'])
                    <kbd
                        x-data
                        x-text="/Mac|iP/.test(navigator.platform) ? '⌘⏎' : 'Ctrl+⏎'"
                        class="chat-kbd-on-primary"
                    ></kbd>
                    @endif
                </button>
                @endif
                </div>
            </div>
            @endif
        </div>
    @endif

    <x-filament-actions::modals />
</div>
