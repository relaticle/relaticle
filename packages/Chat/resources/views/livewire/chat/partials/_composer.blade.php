{{-- Input area --}}
<div class="relative bg-[var(--surface-page-bg)] px-4 pb-4 before:pointer-events-none before:absolute before:inset-x-0 before:-top-5 before:h-5 before:bg-linear-to-t before:from-[var(--surface-page-bg)] before:to-transparent">
    <div class="mx-auto max-w-3xl pt-2">
        {{-- Docked pending proposal: a nested Livewire component hosts the active proposal so it can
             render real Filament field editors in place (Phase C). Alpine stays the source of truth for
             whether a proposal is pending and pushes the active id to the card via `proposal:set-active`. --}}
        {{-- The composer hides while a proposal is docked and its editor held focus,
             so focus moves onto the dock instead of falling to <body>. --}}
        <div
            x-show="hasPendingProposal"
            x-effect="syncActiveProposal()"
            x-init="$watch('hasPendingProposal', (pending) => { if (pending) $nextTick(() => $el.focus({ preventScroll: true })) })"
            tabindex="-1"
            role="group"
            :aria-label="hasPendingProposal ? @js(__('Proposal awaiting your decision')) : null"
            x-transition:enter="motion-safe:transition motion-safe:duration-[var(--duration-base)] motion-safe:ease-[var(--ease-out-expo)]"
            x-transition:enter-start="motion-safe:translate-y-2 motion-safe:opacity-0"
            x-transition:enter-end="motion-safe:translate-y-0 motion-safe:opacity-100"
            x-transition:leave="motion-safe:transition motion-safe:duration-[var(--duration-fast)] motion-safe:ease-in"
            x-transition:leave-start="motion-safe:translate-y-0 motion-safe:opacity-100"
            x-transition:leave-end="motion-safe:translate-y-1 motion-safe:opacity-0"
            class="mb-3 outline-none"
        >
            {{-- The halo marks the pending decision; the wrapper's aria-label
                 announces it to screen readers. --}}
            {{-- Bounded, but NOT a scroller: the card scrolls its own steps and keeps
                 the decision buttons pinned. Scrolling here instead would push
                 Approve below the fold on any plan taller than the dock. --}}
            <div class="flex max-h-[55vh] min-h-0 flex-col max-sm:max-h-[min(62dvh,calc(100dvh-var(--topbar-height)-var(--keyboard-height,0px)-3rem))]">
                <livewire:chat.proposal-card
                    :context="$context ?? 'conversation'"
                    :initial-pending-action-id="$initialProposalId ?? null"
                    wire:key="proposal-dock-{{ $context ?? 'conversation' }}"
                />
            </div>
        </div>

        @include('chat::livewire.chat.partials._banners')

        {{-- Ambient context: the record the assistant treats as "this". Dismissible,
             the record is only sent while this is visible. --}}
        <div
            x-show="!hasPendingProposal && pageContext && pageContextLabel && !pageContextDismissed && !pageContextConsumed"
            x-cloak
            class="mb-2 flex items-center gap-1.5 text-xs"
        >
            <span class="chat-chip">
                <svg class="size-3 shrink-0 text-gray-400 dark:text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="pageContextIconPath()" />
                </svg>

                <span class="chat-chip-label" :title="pageContextLabel" x-text="pageContextLabel"></span>

                <button
                    type="button"
                    x-on:click="pageContextDismissed = true"
                    x-bind:aria-label="@js(__('Stop referring to :label')).replace(':label', pageContextLabel)"
                    class="chat-icon-button -my-1 -me-1 size-5 rounded-full [&>svg]:size-3"
                >
                    <x-lucide-x aria-hidden="true" />
                </button>
            </span>
        </div>

        <form x-show="!hasPendingProposal" x-on:submit.prevent="sendMessage()">
            <div
                x-data="chatEditor({
                    placeholder: @js(__('Ask anything...')),
                    mentionTexts: {
                        listLabel: @js(__('Mention suggestions')),
                        searching: @js(__('Searching…')),
                        loadFailed: @js(__("Couldn't load suggestions.")),
                        noMatches: @js(__('No matches for ":query".')),
                        typeLabels: @js([
                            'company' => __('Company'),
                            'people' => __('Person'),
                            'opportunity' => __('Opportunity'),
                            'task' => __('Task'),
                            'note' => __('Note'),
                        ]),
                    },
                    onSubmit: () => $root.dispatchEvent(new CustomEvent('chat:editor-submit', { bubbles: true, detail: { context: @js($context ?? 'conversation') } })),
                    onChange: ({ document, text }) => {
                        $root.dispatchEvent(new CustomEvent('chat:editor-change', { bubbles: true, detail: { document, text, context: @js($context ?? 'conversation') } }));
                    },
                    onArrowUp: () => $root.dispatchEvent(new CustomEvent('chat:editor-arrow-up', { bubbles: true, detail: { context: @js($context ?? 'conversation') } })),
                })"
                {{-- Context-guarded like chat:editor-arrow-up already is. Both listeners are
                     on .window and the full page and the side panel are mounted together, so
                     without the guard a keystroke in one composer overwrote the other's
                     `input` (silently disabling its Cmd+Enter approval shortcut) and ran its
                     draft debounce against the wrong conversation key. --}}
                x-on:chat:editor-submit.window="if ($event.detail?.context === @js($context ?? 'conversation')) sendMessage()"
                x-on:chat:editor-change.window="if ($event.detail?.context === @js($context ?? 'conversation')) { input = $event.detail.text; saveDraft() }"
                x-on:chat:attachment-changed.window="if ($event.detail?.context === @js($context ?? 'conversation')) pendingAttachment = $event.detail.attachment"
                {{-- No global setter needed, chatInterface uses localEditor() to scope-resolve. --}}
                data-chat-context="{{ $context ?? 'conversation' }}"
            >
                @include('chat::livewire.chat.partials._composer-bar', [
                    'sendDisabled' => '(text.trim().length === 0 && !pendingAttachment) || text.length > 5000 || rateLimit !== null',
                ])
            </div>
        </form>
    </div>
</div>
