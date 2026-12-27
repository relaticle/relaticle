@php
    use App\Enums\CrmEntity;
    use App\Filament\Pages\ChatConversation;
    use App\Filament\Pages\Search;
    use App\Queries\Crm\SearchRecordsQuery;
    use App\Support\IconPath;
    use Filament\Support\Enums\Platform;
@endphp
<div>
    <div
        wire:ignore
        x-data="commandMenu({
            commands: @js($this->commands()),
            askUrl: @js(ChatConversation::getUrl()),
            searchUrl: @js(Search::getUrl()),
            icons: @js([
                'without-record' => IconPath::for(CrmEntity::Note->icon()),
                'create-new' => IconPath::for('lucide-plus'),
                'create-attribute' => IconPath::for('lucide-plus'),
            ]),
            messages: @js([
                ...__('filament/command-menu.window'),
                'recentMeetings' => __('filament/command-menu.groups.recent'),
                'upcomingMeetings' => __('filament/command-menu.groups.upcoming'),
                'search' => __('filament/panel.phone.search_records'),
                'url_copied' => __('filament/record-page.notifications.url_copied'),
                'copied' => __('custom-attributes::custom-attributes.values.copied'),
                'create_note' => __('filament/command-menu.create.note'),
                'create_attribute' => __('filament/panel.tables.views.create_attribute'),
                'addFavorite' => __('favorites.actions.add'),
                'removeFavorite' => __('favorites.actions.remove'),
            ]),
        })"
        x-on:keydown.window="onShortcut($event)"
        x-on:command-menu:open.window="open($event.detail.mode)"
        x-on:refresh-favorites.window="syncFavorite()"
        x-on:favorites-updated.window="syncFavorite()"
    >
        {{-- `hidden`, not x-show: x-show waits a frame, and Safari cannot focus a field that is still hidden. --}}
        <div
            hidden
            x-bind:hidden="! isOpen"
            x-trap.noscroll.noreturn.noautofocus="isOpen"
            x-on:click.self="close()"
            x-on:keydown="onKeydown($event)"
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
                    <x-lucide-search x-show="step === null" class="size-menu-icon shrink-0 text-gray-400"
                                     aria-hidden="true"/>
                    <button type="button" x-show="step !== null" x-on:click="back()" data-command-back
                            class="command-menu-hint" aria-label="{{ __('filament/command-menu.window.back') }}">
                        <x-lucide-arrow-left class="size-menu-icon" aria-hidden="true"/>
                    </button>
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
                        maxlength="{{ SearchRecordsQuery::MAX_SEARCH_LENGTH }}"
                        x-bind:aria-activedescendant="activeId"
                        x-bind:placeholder="prompt"
                        x-bind:aria-label="prompt"
                    />
                    <button type="button" x-show="step === null" x-on:click="ask()" class="command-menu-hint">
                        {{ __('filament/command-menu.commands.ask', ['name' => config('chat.assistant_name')]) }}
                        <kbd class="chat-kbd">Tab</kbd>
                    </button>
                </div>

                <div class="command-menu-body">
                    <div class="command-menu-results" x-ref="results"
                         x-bind:class="{ 'command-menu-found-nothing': showsNothingFound }">
                        <p x-show="failed" data-command-failed class="command-menu-note">
                            <span x-text="isExpired ? messages.expired : messages.failed"></span>
                            <button type="button" x-on:click="retry()"
                                    x-text="isExpired ? messages.reload : messages.retry"></button>
                        </p>
                        <p x-show="isEmpty && ! showsNothingFound" x-text="emptyText" class="command-menu-note"></p>
                        <div x-show="showsNothingFound" data-command-empty class="command-menu-empty">
                            <x-lucide-package-search aria-hidden="true"/>
                            <p x-text="messages.none"></p>
                            <span x-show="offersCreate"
                                  data-command-empty-offer>{{ __('filament/command-menu.window.none_offer') }}</span>
                        </div>

                        <div id="command-menu-list" role="listbox"
                             aria-label="{{ __('filament/command-menu.window.results') }}">
                            <template x-for="group in groups" x-bind:key="group.name">
                                <div role="group" x-bind:aria-label="group.name || null">
                                    <p class="command-menu-heading" x-show="group.name" x-text="group.name"
                                       aria-hidden="true"></p>
                                    <template x-for="row in group.rows" x-bind:key="row.key">
                                        <div
                                            role="option"
                                            x-bind:id="rowId(row)"
                                            x-bind:data-command-row="row.key"
                                            x-bind:aria-selected="row.key === activeKey"
                                            x-on:click="pick(row, $event.metaKey || $event.ctrlKey)"
                                            class="command-menu-row"
                                        >
                                            <template x-if="row.icon">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                     stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
                                                     class="size-menu-icon shrink-0 text-gray-500 dark:text-gray-400"
                                                     aria-hidden="true">
                                                    <path x-bind:d="row.icon"/>
                                                </svg>
                                            </template>
                                            <template x-if="row.html">
                                                <span class="min-w-0 truncate" x-html="row.html"></span>
                                            </template>
                                            <template x-if="! row.html">
                                                <span class="min-w-0 truncate" x-text="row.name"></span>
                                            </template>
                                            <span class="command-menu-row-hint" x-text="row.hint"></span>
                                            @foreach (CrmEntity::cases() as $entity)
                                                <template
                                                    x-if="row.kind === 'record' && row.type === @js($entity->value)">
                                                    <x-filament::badge color="info" size="sm" icon-size="xs"
                                                                       :icon="$entity->icon()" class="shrink-0"
                                                                       data-row-type>{{ $entity->label() }}</x-filament::badge>
                                                </template>
                                            @endforeach
                                            <template x-if="row.favorite">
                                                <x-filament::badge color="warning" size="sm" icon-size="xs"
                                                                   icon="lucide-star" class="shrink-0"
                                                                   data-row-favorite>{{ __('filament/command-menu.window.favorite') }}</x-filament::badge>
                                            </template>
                                            <template x-for="key in row.keys ?? []">
                                                <kbd class="chat-kbd" x-text="key"></kbd>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    <aside x-show="hasPreview" x-bind:aria-busy="isPreviewSlow" data-command-preview
                           class="command-menu-preview">
                        <div x-show="! isPreviewSlow" x-html="preview"></div>
                        <div x-show="isPreviewSlow" data-command-preview-loading class="command-menu-preview-loading">
                            <x-filament::loading-indicator class="size-5 text-gray-400" aria-hidden="true"/>
                            <span>{{ __('Loading…') }}</span>
                        </div>
                    </aside>
                </div>

                <div x-show="menuIndex !== null" role="menu"
                     aria-label="{{ __('filament/command-menu.window.actions') }}" class="command-menu-actions">
                    <template x-for="(item, index) in menuItems" x-bind:key="item.id">
                        <div
                            role="menuitem"
                            x-bind:id="`command-action-${index}`"
                            x-bind:data-command-action="item.id"
                            x-bind:aria-selected="index === menuIndex"
                            x-on:mousemove="menuIndex = index"
                            x-on:click="item.run()"
                            x-text="item.label"
                            class="command-menu-row"
                        ></div>
                    </template>
                </div>

                <div class="command-menu-footer">
                    <span class="command-menu-hint" aria-hidden="true"><kbd class="chat-kbd">↑</kbd><kbd
                            class="chat-kbd">↓</kbd>{{ __('filament/command-menu.window.navigate') }}</span>
                    <span class="flex items-center gap-3">
                        <button type="button" x-show="menuItems.length > 0" x-on:click="toggleMenu()"
                                x-bind:aria-expanded="menuIndex !== null" aria-haspopup="menu"
                                class="command-menu-hint">
                            {{ __('filament/command-menu.window.actions') }}
                            <kbd
                                class="chat-kbd">{{ Platform::detect() === Platform::Mac ? '⌘K' : 'Ctrl K' }}</kbd>
                        </button>
                        <span class="command-menu-hint" x-show="active" aria-hidden="true"><span
                                x-text="active?.kind && step === null ? messages.open : messages.select"></span><kbd
                                class="chat-kbd">↵</kbd></span>
                    </span>
                </div>

                <p class="sr-only" role="status" x-text="announcement"></p>
            </div>
        </div>
    </div>

    <x-filament-actions::modals/>
</div>
