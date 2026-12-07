<div>
    <div
        x-data="{
            open: @entangle('isOpen'),
            viewportWidth: window.innerWidth,
            init() {
                {{-- Open at init only when Livewire restored this page from its
                     back/forward cache; forward navigation always lands closed. --}}
                if (this.open) {
                    this.open = false;
                    $wire.close();
                }

                this.keydownHandler = (e) => {
                    if (e.key === 'Escape' && this.open) {
                        e.preventDefault();
                        $wire.close();
                    }
                };
                window.addEventListener('keydown', this.keydownHandler);

                this.resizeHandler = () => { this.viewportWidth = window.innerWidth; };
                window.addEventListener('resize', this.resizeHandler);
            },
            destroy() {
                window.removeEventListener('keydown', this.keydownHandler);
                window.removeEventListener('resize', this.resizeHandler);
            },

            {{-- Sit flush against the sidebar, whichever width it currently has.
                 Below Filament's `lg` breakpoint the sidebar is an overlay, so
                 the panel starts at the viewport edge instead. --}}
            get sidebarOffset() {
                if (this.viewportWidth < 1024) {
                    return '0px';
                }

                return $store.sidebar.isOpen
                    ? 'var(--sidebar-width)'
                    : 'var(--collapsed-sidebar-width)';
            },
        }"
        :style="{ insetInlineStart: sidebarOffset }"
        x-effect="if (open) $nextTick(() => $el.querySelector('input[type=search]')?.focus())"
        x-show="open"
        x-cloak
        role="dialog"
        aria-modal="false"
        aria-label="{{ __('All chats') }}"
        tabindex="-1"
        class="fi-chat-all-chats-panel fixed inset-y-0 z-40 flex w-[360px] max-w-full"
        data-chat-all-chats-panel
    >
        {{-- Panel body --}}
        <div
            @click.outside="if (open) $wire.close()"
            x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-200"
            x-transition:enter-start="motion-safe:-translate-x-full"
            x-transition:enter-end="motion-safe:translate-x-0"
            x-transition:leave="motion-safe:transition motion-safe:ease-in motion-safe:duration-150"
            x-transition:leave-start="motion-safe:translate-x-0"
            x-transition:leave-end="motion-safe:-translate-x-full"
            class="relative flex flex-1 flex-col overflow-hidden border-r border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-900"
        >
            {{-- Header --}}
            <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Chats') }}</h3>

                <div class="flex items-center gap-1 max-sm:gap-2">
                    <a
                        href="{{ $newChatUrl }}"
                        wire:navigate
                        @click="$wire.close()"
                        aria-label="{{ __('New chat') }}"
                        title="{{ __('New chat') }}"
                        class="flex h-7 w-7 items-center justify-center rounded-md text-gray-500 transition max-sm:size-11 hover:bg-gray-100 hover:text-primary-600 dark:hover:bg-white/5 dark:hover:text-primary-400"
                    >
                        <x-lucide-plus class="h-4 w-4" />
                    </a>

                    <button
                        type="button"
                        @click="$wire.close()"
                        aria-label="{{ __('Close all chats panel') }}"
                        class="flex h-7 w-7 items-center justify-center rounded-md text-gray-500 transition max-sm:size-11 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-white/5 dark:hover:text-gray-200"
                    >
                        <x-lucide-x class="h-4 w-4" />
                    </button>
                </div>
            </div>

            {{-- Search --}}
            <div class="relative border-b border-gray-200 px-3 py-2 dark:border-gray-700">
                <input
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    placeholder="{{ __('Search chats...') }}"
                    aria-label="{{ __('Search chats') }}"
                    class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 pe-8 text-sm text-gray-900 placeholder-gray-400 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                />
                <x-lucide-refresh-cw
                    wire:loading
                    wire:target="search"
                    class="absolute end-5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-400 motion-safe:animate-spin"
                    aria-hidden="true"
                />
            </div>

            {{-- List --}}
            <ul class="flex-1 overflow-y-auto py-1">
                @if($conversations->isEmpty())
                    <li class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400" role="status">
                        @if($isSearching)
                            {{ __('No matches.') }}
                        @else
                            {{ __("No chats yet. Ask about a deal, a person, or what's overdue.") }}
                        @endif
                    </li>
                @else
                    @foreach($conversations as $conversation)
                        @php
                            $chatUrl = \App\Filament\Pages\ChatConversation::getUrl(['conversationId' => $conversation->id]);
                            $renameUrl = route('chat.rename', ['conversationId' => $conversation->id]);
                            $displayTitle = \Illuminate\Support\Str::limit($conversation->title ?: __('Untitled chat'), 40);
                            $rawTitle = $conversation->title ?: __('Untitled chat');
                        @endphp
                        <li
                            {{-- Keyed: these rows carry live Alpine state (editing, renamed, saving)
                                 and the list is repainted by refresh-sidebar after a rename or a
                                 delete. Morphing positionally would hand one row's open rename
                                 input to whichever conversation slid into its index. --}}
                            wire:key="conversation-{{ $conversation->id }}"
                            x-data="{
                                editing: false,
                                renamed: '',
                                saving: false,
                                {{-- Blur commits, Escape cancels: mirrors the sidebar row,
                                     including the post-save dispatches: without them a rename
                                     here left the sidebar, page H1 and tab title stale. --}}
                                async save() {
                                    if (!this.editing || this.saving) return;
                                    const text = this.renamed.trim();
                                    if (!text || text === @js($rawTitle)) { this.editing = false; return; }
                                    this.saving = true;
                                    try {
                                        const res = await fetch(@js($renameUrl), {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'Accept': 'application/json',
                                                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') || '',
                                            },
                                            body: JSON.stringify({ title: text }),
                                        });
                                        if (res.ok) {
                                            const body = await res.json();
                                            const titleEl = $el.querySelector('[data-title]');
                                            if (titleEl) titleEl.textContent = body.title;

                                            window.dispatchEvent(new CustomEvent('chat:renamed', {
                                                detail: {
                                                    conversationId: body.conversation_id,
                                                    title: body.title,
                                                },
                                            }));

                                            if (window.Livewire?.dispatch) {
                                                window.Livewire.dispatch('chat:conversation-renamed', {
                                                    conversationId: body.conversation_id,
                                                    title: body.title,
                                                });
                                            }
                                        }
                                    } catch (_) { /* network errors silently abort */ }
                                    this.saving = false;
                                    this.editing = false;
                                },
                                startEdit() {
                                    this.renamed = @js($rawTitle);
                                    this.editing = true;
                                }
                            }"
                            class="group/chat-item relative"
                        >
                            <template x-if="!editing">
                                <a
                                    href="{{ $chatUrl }}"
                                    wire:navigate
                                    @click="$wire.close()"
                                    class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 transition hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500 dark:text-gray-200 dark:hover:bg-white/5"
                                >
                                    <x-lucide-message-square class="h-4 w-4 text-gray-400" />
                                    <span data-title title="{{ $rawTitle }}" class="truncate pe-20">{{ $displayTitle }}</span>
                                </a>
                            </template>

                            <template x-if="editing">
                                <form
                                    @submit.prevent="save()"
                                    class="flex items-center gap-2 px-4 py-1.5"
                                >
                                    <input
                                        type="text"
                                        x-model="renamed"
                                        @keydown.escape.prevent="editing = false"
                                        @click.stop
                                        @blur="save()"
                                        x-init="$nextTick(() => { $el.focus(); $el.select(); })"
                                        maxlength="255"
                                        aria-label="{{ __('Rename chat') }}"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                                    />
                                </form>
                            </template>

                            <button
                                type="button"
                                @click.stop.prevent="startEdit()"
                                x-show="!editing"
                                aria-label="{{ __('Rename chat') }}"
                                title="{{ __('Rename chat') }}"
                                class="absolute inset-y-0 end-12 my-auto flex size-8 items-center justify-center rounded-md text-gray-500 transition hover:bg-gray-100 hover:text-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 pointer-fine:opacity-0 pointer-fine:group-hover/chat-item:opacity-100 pointer-fine:focus:opacity-100 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-primary-400"
                            >
                                <x-lucide-square-pen class="h-4 w-4" />
                            </button>

                            <button
                                type="button"
                                wire:click="deleteConversation(@js($conversation->id))"
                                wire:confirm="{{ __('Delete this chat? Messages and any pending actions will be removed.') }}"
                                x-show="!editing"
                                aria-label="{{ __('Delete chat') }}"
                                title="{{ __('Delete chat') }}"
                                class="absolute inset-y-0 end-3 my-auto flex size-8 items-center justify-center rounded-md text-gray-500 transition hover:bg-gray-100 hover:text-danger-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 pointer-fine:opacity-0 pointer-fine:group-hover/chat-item:opacity-100 pointer-fine:focus:opacity-100 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-danger-400"
                            >
                                <x-lucide-trash class="h-4 w-4" />
                            </button>
                        </li>
                    @endforeach
                @endif
            </ul>
        </div>
    </div>
</div>
