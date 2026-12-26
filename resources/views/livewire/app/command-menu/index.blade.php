<div>
    <div
        wire:ignore
        x-data="commandMenu({
            commands: @js($this->commands()),
            askUrl: @js(\App\Filament\Pages\ChatConversation::getUrl()),
            searchUrl: @js(\App\Filament\Pages\Search::getUrl()),
            messages: @js([
                ...__('filament/command-menu.window'),
                'recentMeetings' => __('filament/command-menu.groups.recent'),
                'upcomingMeetings' => __('filament/command-menu.groups.upcoming'),
                'addFavorite' => __('favorites.actions.add'),
                'removeFavorite' => __('favorites.actions.remove'),
            ]),
        })"
        x-on:keydown.window="onShortcut($event)"
        x-on:command-menu:open.window="open($event.detail.mode)"
    >
        <div
            x-show="isOpen"
            x-trap.noscroll="isOpen"
            x-cloak
            x-on:click.self="close()"
            x-on:keydown="onKeydown($event)"
            x-transition.opacity.duration.100ms
            class="chat-dialog-backdrop command-menu-backdrop"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-label="{{ __('filament/command-menu.window.label') }}"
                data-command-menu
                class="command-menu"
            >
                <div class="command-menu-header">
                    <x-lucide-search class="size-menu-icon shrink-0 text-gray-400" aria-hidden="true" />
                    <input
                        x-ref="input"
                        x-model="query"
                        x-on:input="onInput()"
                        type="text"
                        role="combobox"
                        aria-expanded="true"
                        aria-controls="command-menu-list"
                        aria-autocomplete="list"
                        autocomplete="off"
                        spellcheck="false"
                        maxlength="{{ \App\Queries\Crm\SearchRecordsQuery::MAX_SEARCH_LENGTH }}"
                        x-bind:aria-activedescendant="active ? rowId(active) : null"
                        x-bind:placeholder="mode === 'search' ? @js(__('filament/panel.phone.search_records')) : messages.placeholder"
                        x-bind:aria-label="mode === 'search' ? @js(__('filament/panel.phone.search_records')) : messages.placeholder"
                    />
                    <button type="button" x-on:click="ask()" class="command-menu-hint">
                        {{ __('filament/command-menu.commands.ask', ['name' => config('chat.assistant_name')]) }}
                        <kbd class="chat-kbd">Tab</kbd>
                    </button>
                </div>

                <div class="command-menu-body">
                    <div class="command-menu-results" x-ref="results">
                        <p x-show="failed" data-command-failed class="command-menu-note">
                            {{ __('filament/command-menu.window.failed') }}
                            <button type="button" x-on:click="retry()">{{ __('filament/command-menu.window.retry') }}</button>
                        </p>
                        <p x-show="isEmpty" x-text="emptyText" data-command-empty class="command-menu-note"></p>

                        <div id="command-menu-list" role="listbox" aria-label="{{ __('filament/command-menu.window.results') }}">
                            <template x-for="group in groups" x-bind:key="group.name">
                                <div role="group" x-bind:aria-label="group.name">
                                    <p class="command-menu-heading" x-text="group.name" aria-hidden="true"></p>
                                    <template x-for="row in group.rows" x-bind:key="row.key">
                                        <div
                                            role="option"
                                            x-bind:id="rowId(row)"
                                            x-bind:data-command-row="row.key"
                                            x-bind:aria-selected="row.key === activeKey"
                                            x-on:mousemove="highlight(row)"
                                            x-on:click="run(row, $event.metaKey || $event.ctrlKey)"
                                            class="command-menu-row"
                                        >
                                            <template x-if="row.icon">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="size-menu-icon shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true">
                                                    <path x-bind:d="row.icon" />
                                                </svg>
                                            </template>
                                            <template x-if="row.html">
                                                <span class="min-w-0 truncate" x-html="row.html"></span>
                                            </template>
                                            <template x-if="! row.html">
                                                <span class="min-w-0 truncate" x-text="row.name"></span>
                                            </template>
                                            <template x-if="row.favorite">
                                                <x-lucide-star class="size-3 shrink-0 fill-current text-amber-400" aria-hidden="true" />
                                            </template>
                                            <span class="command-menu-row-hint" x-text="row.hint"></span>
                                            <span class="command-menu-row-type" x-show="row.kind === 'record'" x-text="row.label"></span>
                                            <template x-for="key in row.keys ?? []">
                                                <kbd class="chat-kbd" x-text="key"></kbd>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    <aside x-show="hasPreview" x-html="preview" data-command-preview class="command-menu-preview"></aside>
                </div>

                <div class="command-menu-footer" aria-hidden="true">
                    <span class="command-menu-hint"><kbd class="chat-kbd">↑</kbd><kbd class="chat-kbd">↓</kbd>{{ __('filament/command-menu.window.navigate') }}</span>
                    <span class="command-menu-hint" x-show="active"><span x-text="active?.kind ? messages.open : messages.run"></span><kbd class="chat-kbd">↵</kbd></span>
                </div>

                <p class="sr-only" role="status" x-text="announcement"></p>
            </div>
        </div>
    </div>

    <x-filament-actions::modals />
</div>
