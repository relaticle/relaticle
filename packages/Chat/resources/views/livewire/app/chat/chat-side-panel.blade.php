<div>
    {{-- Side Panel --}}
    <div
        x-data="{
            open: @entangle('isOpen').live,
            viewportWidth: window.innerWidth,
            {{-- From xl the panel docks beside the page instead of covering it. --}}
            dockFrom: 1280,

            {{-- Read from $wire, never rendered into x-data: a changed x-data re-inits
                 the component, and init() closes an open panel. --}}
            currentConversationId: $wire.conversationId,
            historyOpen: false,
            historyLoading: false,
            historyError: false,
            historySearch: '',
            historyItems: [],
            menuOpen: false,
            copied: false,
            contextStale: false,

            init() {
                this.$watch('open', (newValue) => {
                    if (newValue === true) {
                        this.syncContextIfStale();

                        this.$nextTick(() => {
                            window.dispatchEvent(new CustomEvent('chat:focus-editor', { detail: { context: 'side-panel' } }));
                        });
                    } else {
                        this.historyOpen = false;
                        this.menuOpen = false;
                    }
                });

                this.keydownHandler = (e) => {
                    if ((e.metaKey || e.ctrlKey) && e.key === 'j') {
                        e.preventDefault();
                        this.open = !this.open;
                        return;
                    }
                    if (e.key === 'Escape' && (this.historyOpen || this.menuOpen)) {
                        e.preventDefault();
                        this.historyOpen = false;
                        this.menuOpen = false;
                        return;
                    }
                    if (e.key === 'Escape' && this.open) {
                        e.preventDefault();
                        this.open = false;
                    }
                };
                window.addEventListener('keydown', this.keydownHandler);

                this.conversationCreatedHandler = (e) => {
                    if (e.detail?.id) {
                        this.currentConversationId = e.detail.id;
                    }
                };
                window.addEventListener('chat:conversation-created', this.conversationCreatedHandler);

                this.resizeHandler = () => { this.viewportWidth = window.innerWidth; };
                window.addEventListener('resize', this.resizeHandler);

                {{-- Navigation swaps the page but keeps this panel, and resets the classes on <html>. --}}
                this.navigatedHandler = () => {
                    this.dock(this.docked);
                    this.contextStale = true;

                    if (this.open) {
                        this.syncContextIfStale();
                    }
                };
                document.addEventListener('livewire:navigated', this.navigatedHandler);

                this.closeHandler = () => { this.open = false; };
                window.addEventListener('chat:close-side-panel', this.closeHandler);

                this.$watch('docked', (docked) => this.dock(docked));
                this.dock(this.docked);
            },

            destroy() {
                window.removeEventListener('keydown', this.keydownHandler);
                window.removeEventListener('chat:conversation-created', this.conversationCreatedHandler);
                window.removeEventListener('resize', this.resizeHandler);
                document.removeEventListener('livewire:navigated', this.navigatedHandler);
                window.removeEventListener('chat:close-side-panel', this.closeHandler);
                this.dock(false);
            },

            syncContextIfStale() {
                if (!this.contextStale) {
                    return;
                }

                this.contextStale = false;
                $wire.refreshContext(window.location.href);
            },

            get docked() {
                return this.open && this.viewportWidth >= this.dockFrom;
            },

            dock(docked) {
                document.documentElement.classList.toggle('fi-chat-docked', docked);
            },

            get filteredHistory() {
                const needle = this.historySearch.trim().toLowerCase();

                if (!needle) {
                    return this.historyItems;
                }

                return this.historyItems.filter((item) => (item.title || '').toLowerCase().includes(needle));
            },

            async toggleHistory() {
                this.menuOpen = false;
                this.historyOpen = !this.historyOpen;

                if (!this.historyOpen) {
                    return;
                }

                this.historySearch = '';
                this.$nextTick(() => this.$refs.historySearch?.focus());
                await this.loadHistory();
            },

            async loadHistory() {
                this.historyLoading = true;
                this.historyError = false;

                try {
                    const res = await fetch(@js(route('chat.conversations')), {
                        headers: { 'Accept': 'application/json' },
                    });

                    if (!res.ok) {
                        throw new Error('failed');
                    }

                    this.historyItems = (await res.json()).data ?? [];
                } catch (_) {
                    this.historyItems = [];
                    this.historyError = true;
                } finally {
                    this.historyLoading = false;
                }
            },

            async selectConversation(id) {
                this.historyOpen = false;
                this.currentConversationId = id;
                await $wire.openConversation(id);
                window.dispatchEvent(new CustomEvent('chat:focus-editor', { detail: { context: 'side-panel' } }));
            },

            async startNewChat() {
                this.historyOpen = false;
                this.menuOpen = false;
                this.currentConversationId = null;
                await $wire.startNewConversation();
            },

            {{-- Null on tenant-less pages, where the chat routes cannot be resolved. --}}
            fullPageUrl() {
                if (this.currentConversationId && @js($conversationUrlTemplate)) {
                    return @js($conversationUrlTemplate).replace(@js($conversationUrlPlaceholder), this.currentConversationId);
                }

                return @js($newChatUrl);
            },

            openInFullPage() {
                const url = this.fullPageUrl();

                if (!url) {
                    return;
                }

                this.menuOpen = false;
                window.location.href = url;
            },

            async copyConversationId() {
                if (!this.currentConversationId) {
                    return;
                }

                try {
                    await navigator.clipboard.writeText(this.currentConversationId);
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 1500);
                } catch (_) { /* clipboard blocked: nothing useful to fall back to */ }
            },

            async deleteCurrentConversation() {
                if (!this.currentConversationId) {
                    return;
                }

                if (!window.confirm(@js(__('Delete this chat? Messages and any pending actions will be removed.')))) {
                    return;
                }

                const id = this.currentConversationId;
                this.menuOpen = false;
                this.currentConversationId = null;
                this.historyItems = this.historyItems.filter((item) => item.id !== id);
                await $wire.deleteConversation(id);
            }
        }"
        x-show="open"
        x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-200"
        x-transition:enter-start="motion-safe:translate-x-full"
        x-transition:enter-end="motion-safe:translate-x-0"
        x-transition:leave="motion-safe:transition motion-safe:ease-in motion-safe:duration-150"
        x-transition:leave-start="motion-safe:translate-x-0"
        x-transition:leave-end="motion-safe:translate-x-full"
        x-cloak
        role="dialog"
        aria-modal="false"
        aria-label="{{ __('Chat side panel') }}"
        tabindex="-1"
        class="fixed inset-y-0 right-0 z-50 flex w-full max-w-full max-sm:top-(--visible-top,0px) max-sm:bottom-(--keyboard-height,0px) sm:w-(--chat-panel-width)"
        data-chat-side-panel
    >
        <x-resize-handle
            storage-key="chat-panel-width"
            target="[data-chat-side-panel]"
            side="start"
            :label="__('Resize chat panel')"
            class="fi-chat-panel-resize-handle"
        />

        {{-- Panel Content --}}
        <div
            class="flex flex-1 flex-col overflow-hidden border-l border-[var(--border-default)] bg-[var(--surface-page-bg)]"
            :class="{ 'shadow-[var(--shadow-dialog)]': !docked }"
        >
            {{-- Panel Header --}}
            <div class="flex h-(--topbar-height) shrink-0 items-center justify-between gap-2 border-b border-[var(--border-subtle)] px-4 max-sm:h-auto max-sm:pb-1.5 max-sm:pt-[calc(0.375rem+env(safe-area-inset-top))]">
                <div class="flex min-w-0 items-center gap-2">
                    <x-lucide-messages-square class="size-4 shrink-0 text-primary-600 dark:text-primary-400" />
                    <h3 class="truncate text-sm font-semibold text-gray-900 dark:text-white">{{ config('chat.assistant_name') }}</h3>
                </div>

                <div class="flex shrink-0 items-center gap-0.5 max-sm:gap-1">
                    {{-- Chat history --}}
                    <div class="relative max-sm:static" @click.outside="historyOpen = false">
                        <button
                            type="button"
                            @click="toggleHistory()"
                            aria-label="{{ __('View history') }}"
                            title="{{ __('View history') }}"
                            :aria-expanded="historyOpen"
                            class="chat-icon-button max-sm:size-11"
                            :class="{ 'bg-[var(--surface-control-hover-bg)] text-gray-700 dark:text-gray-200': historyOpen }"
                        >
                            <x-lucide-rotate-ccw-clock class="size-4" aria-hidden="true" />
                        </button>

                        <div
                            x-show="historyOpen"
                            x-cloak
                            x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-100"
                            x-transition:enter-start="motion-safe:opacity-0 motion-safe:scale-95"
                            x-transition:enter-end="motion-safe:opacity-100 motion-safe:scale-100"
                            role="dialog"
                            aria-label="{{ __('Chat history') }}"
                            class="chat-menu-panel absolute end-0 z-20 mt-1.5 w-80 max-w-[calc(100vw-2rem)] origin-top-right overflow-hidden p-0 max-sm:inset-x-2 max-sm:w-auto"
                            data-history-menu
                            data-menu-panel
                        >
                            <div class="flex items-center gap-2 border-b border-[var(--border-subtle)] px-3 py-2">
                                <x-lucide-search class="size-4 shrink-0 text-gray-400" aria-hidden="true" />
                                <input
                                    x-ref="historySearch"
                                    x-model="historySearch"
                                    type="search"
                                    placeholder="{{ __('Search history...') }}"
                                    aria-label="{{ __('Search chat history') }}"
                                    class="w-full border-0 bg-transparent p-0 text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-0 dark:text-white"
                                />
                                <button
                                    type="button"
                                    @click="startNewChat()"
                                    aria-label="{{ __('New chat') }}"
                                    title="{{ __('New chat') }}"
                                    class="chat-icon-button hover:text-primary-600 dark:hover:text-primary-400"
                                >
                                    <x-lucide-plus class="size-4" aria-hidden="true" />
                                </button>
                            </div>

                            <div class="max-h-72 overflow-y-auto p-1">
                                <template x-if="historyLoading">
                                    <p class="px-3 py-2 text-xs text-gray-500 dark:text-gray-400" role="status">{{ __('Loading…') }}</p>
                                </template>

                                <template x-if="!historyLoading && historyError">
                                    <p class="px-3 py-2 text-xs text-danger-600 dark:text-danger-400" role="status">
                                        {{ __('Could not load your chats. Try again.') }}
                                    </p>
                                </template>

                                <template x-if="!historyLoading && !historyError && filteredHistory.length === 0">
                                    <p class="px-3 py-2 text-xs text-gray-500 dark:text-gray-400" role="status">
                                        <span x-show="historySearch.trim()">{{ __('No matches.') }}</span>
                                        <span x-show="!historySearch.trim()">{{ __("No chats yet. Ask about a deal, a person, or what's overdue.") }}</span>
                                    </p>
                                </template>

                                <template x-for="item in filteredHistory" :key="item.id">
                                    <button
                                        type="button"
                                        @click="selectConversation(item.id)"
                                        class="chat-menu-row"
                                        :aria-current="item.id === currentConversationId ? 'true' : null"
                                        data-history-row
                                    >
                                        <x-lucide-message-square class="size-4 shrink-0 text-gray-400" aria-hidden="true" />
                                        <span class="truncate" x-text="item.title || @js(__('Untitled chat'))" :title="item.title || @js(__('Untitled chat'))"></span>
                                        <x-lucide-check x-show="item.id === currentConversationId" class="fi-menu-check" aria-hidden="true" />
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Chat actions --}}
                    <div class="relative" @click.outside="menuOpen = false">
                        <button
                            type="button"
                            @click="menuOpen = !menuOpen; historyOpen = false"
                            aria-label="{{ __('Chat actions') }}"
                            title="{{ __('Chat actions') }}"
                            :aria-expanded="menuOpen"
                            class="chat-icon-button max-sm:size-11"
                            :class="{ 'bg-[var(--surface-control-hover-bg)] text-gray-700 dark:text-gray-200': menuOpen }"
                        >
                            <x-lucide-ellipsis-vertical class="size-4" aria-hidden="true" />
                        </button>

                        <div
                            x-show="menuOpen"
                            x-cloak
                            x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-100"
                            x-transition:enter-start="motion-safe:opacity-0 motion-safe:scale-95"
                            x-transition:enter-end="motion-safe:opacity-100 motion-safe:scale-100"
                            role="menu"
                            aria-label="{{ __('Chat actions') }}"
                            class="chat-menu-panel absolute end-0 z-20 mt-1.5 w-56 origin-top-right overflow-hidden"
                            data-chat-actions-menu
                            data-menu-panel
                        >
                            <button
                                type="button"
                                role="menuitem"
                                @click="openInFullPage()"
                                x-show="fullPageUrl()"
                                class="chat-menu-row gap-2.5"
                            >
                                <x-lucide-maximize-2 class="size-4 shrink-0 text-gray-400" aria-hidden="true" />
                                {{ __('Open in full page') }}
                            </button>

                            <button
                                type="button"
                                role="menuitem"
                                @click="copyConversationId()"
                                x-show="currentConversationId"
                                class="chat-menu-row gap-2.5"
                            >
                                <x-lucide-copy class="size-4 shrink-0 text-gray-400" aria-hidden="true" />
                                <span x-text="copied ? @js(__('Copied!')) : @js(__('Copy chat ID'))"></span>
                            </button>

                            <div x-show="currentConversationId" class="my-1 border-t border-[var(--border-subtle)]"></div>

                            <button
                                type="button"
                                role="menuitem"
                                @click="deleteCurrentConversation()"
                                x-show="currentConversationId"
                                class="chat-menu-row gap-2.5 text-danger-600 hover:bg-danger-50 focus-visible:bg-danger-50 dark:text-danger-400 dark:hover:bg-danger-500/10 dark:focus-visible:bg-danger-500/10"
                            >
                                <x-lucide-trash class="size-4 shrink-0" aria-hidden="true" />
                                {{ __('Delete') }}
                            </button>
                        </div>
                    </div>

                    <button
                        @click="open = false"
                        type="button"
                        aria-label="{{ __('Close chat panel') }}"
                        data-close-chat
                        class="chat-icon-button max-sm:size-11"
                    >
                        <x-lucide-x class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </div>

            {{-- Chat Content Area. min-h-0 (not overflow-y-auto): the chat
                 interface owns its own transcript scroller ($refs.messages), and
                 a second scroll container here would be the one that actually
                 scrolls, stranding the sticky date/jump pills and the
                 pinned-to-bottom tracking inside a box that never moves. --}}
            <div class="flex min-h-0 flex-1 flex-col" data-chat-messages>
                @if ($chatMounted)
                    @livewire('chat.chat-interface', [
                        'conversationId' => $conversationId,
                        'context' => 'side-panel',
                        'pageContextType' => $recordType,
                        'pageContextId' => $recordId,
                        'pageContextLabel' => $recordName,
                    ], key('side-panel-chat-' . ($conversationId ?? 'new')))
                @else
                    <x-filament::loading-indicator class="m-auto size-5 text-gray-400" />
                @endif
            </div>
        </div>
    </div>

    {{-- Toggle button is now rendered in the topbar via GLOBAL_SEARCH_BEFORE render hook (chat-topbar-toggle-hook). Cmd+J keyboard shortcut still works via the keydown handler above. --}}
</div>
