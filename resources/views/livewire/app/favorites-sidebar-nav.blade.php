@php
    $groupLabel = __('favorites.group');
@endphp

<li
    x-data="{
        label: @js($groupLabel),
        get expanded() {
            return @js($isInline) || $store.sidebar.isOpen
        },
        neighbour(item, direction) {
            let sibling = item[direction]
            while (sibling && ! sibling.dataset.favoriteKey) {
                sibling = sibling[direction]
            }
            return sibling?.dataset.favoriteKey ?? null
        },
        move(key) {
            const item = this.$root.querySelector(`[data-favorite-key='${key}']`)
            this.$wire.move(key, item.parentElement.dataset.favoriteFolder ?? null, this.neighbour(item, 'previousElementSibling'), this.neighbour(item, 'nextElementSibling'))
        },
        {{-- One menu per kind serves every row: the one whose button opened it. --}}
        menu: { key: null, parent: null, previous: null, next: null },
        shown: null,
        get openPanel() {
            return [this.$refs.menu, this.$refs.folderMenu].find((panel) => panel?._x_isShown)
        },
        openMenu(button, focus = 0) {
            const item = button.closest('[data-favorite-key]')
            const reopen = ! this.openPanel || this.menu.key !== item.dataset.favoriteKey
            this.closeMenu()
            if (! reopen) {
                return
            }
            this.menu = {
                key: item.dataset.favoriteKey,
                parent: item.parentElement.dataset.favoriteFolder ?? null,
                previous: this.neighbour(item, 'previousElementSibling'),
                next: this.neighbour(item, 'nextElementSibling'),
            }
            this.shown = item.dataset.favoriteKind === 'folder' ? 'folderMenu' : 'menu'
            this.$refs[this.shown].open(button)
            focus !== 0 && this.$nextTick(() => this.focusMenuItem(focus))
        },
        closeMenu(restoreFocus = false) {
            const panel = this.openPanel
            if (! panel) {
                return
            }
            const trigger = panel.trigger
            panel.querySelectorAll('.fi-dropdown').forEach((dropdown) => Alpine.$data(dropdown)?.close())
            panel.close()
            this.shown = null
            restoreFocus && trigger?.focus()
        },
        close() {
            this.closeMenu(true)
        },
        handleEscape(event) {
            if (! this.openPanel) {
                return
            }
            event.preventDefault()
            event.stopImmediatePropagation()
            this.closeMenu(true)
        },
        menuMove(folder, after, before) {
            this.closeMenu()
            this.$wire.move(this.menu.key, folder, after, before)
        },
        focusMenuItem(step, event = null) {
            const panel = this.openPanel
            if (! panel || (event && event.target.closest('.fi-dropdown-panel') !== panel)) {
                return
            }
            event?.preventDefault()
            const items = [...panel.querySelectorAll('[role=menuitem]:not([aria-disabled=true])')]
                .filter((item) => item.closest('.fi-dropdown-panel') === panel)
            if (! items.length) {
                return
            }
            const index = items.indexOf(document.activeElement)
            const next = index === -1 ? (step < 0 ? items.length - 1 : 0) : (index + step + items.length) % items.length
            items[next]?.focus()
        },
    }"
    x-on:click="$event.target.closest('[role=menu], [aria-haspopup=menu]') || closeMenu()"
    x-on:keydown.escape.window.capture="handleEscape($event)"
    x-on:livewire:navigate.document="closeMenu()"
    data-group-label="{{ $groupLabel }}"
    x-bind:class="{ 'fi-collapsed': $store.sidebar.groupIsCollapsed(label) }"
    {{-- -ml-2 offsets this hook, a sibling of Filament's .fi-sidebar-nav-groups list (margin-left: -8px). --}}
    @class(['fi-sidebar-group fi-sidebar-favorites fi-collapsible -ml-2', 'fi-favorites-inline' => $isInline, 'hidden' => ! $hasFavorites])
>
    @if ($hasFavorites)
    @php
        $menuId = 'favorites-menu-'.$this->getId();
        // Plain markup, not Blade components: a component per item rendered 90 favorites in 280 ms.
        $menuIcons = collect(['arrow-up', 'arrow-down', 'folder-input', 'folder', 'folder-output', 'star-off', 'square-pen', 'trash'])
            ->mapWithKeys(fn (string $icon): array => [$icon => svg("lucide-{$icon}", 'fi-icon fi-size-md')->toHtml()])
            ->put('check', svg('lucide-check', 'fi-menu-check')->toHtml())
            ->put('ellipsis', svg('lucide-ellipsis', 'size-4')->toHtml())
            ->all();
    @endphp
    <div
        x-on:click="$store.sidebar.toggleCollapsedGroup(label)"
        x-show="expanded"
        x-transition:enter="fi-transition-enter"
        x-transition:enter-start="fi-transition-enter-start"
        x-transition:enter-end="fi-transition-enter-end"
        x-transition:leave="fi-transition-leave"
        x-transition:leave-start="fi-transition-leave-start"
        x-transition:leave-end="fi-transition-leave-end"
        class="fi-sidebar-group-btn"
    >
        <span class="fi-sidebar-group-label">{{ $groupLabel }}</span>

        <x-filament::icon-button
            color="gray"
            icon="lucide-folder-plus"
            size="xs"
            :label="__('favorites.actions.new_folder')"
            x-on:click.stop
            wire:click="mountAction('createFolder')"
            class="fi-sidebar-favorites-new-folder-btn"
        />

        <x-filament::icon-button
            color="gray"
            icon="lucide-chevron-up"
            :label="$groupLabel"
            x-bind:aria-expanded="! $store.sidebar.groupIsCollapsed(label)"
            x-on:click.stop="$store.sidebar.toggleCollapsedGroup(label)"
            class="fi-sidebar-group-collapse-btn"
        />
    </div>

    <ul
        x-show="expanded ? ! $store.sidebar.groupIsCollapsed(label) : true"
        x-collapse.duration.200ms
        x-transition:enter="fi-transition-enter"
        x-transition:enter-start="fi-transition-enter-start"
        x-transition:enter-end="fi-transition-enter-end"
        x-ref="favorites"
        x-sort.ghost="move"
        x-sort:group="favorites"
        x-sort:config="{ delay: 200, delayOnTouchOnly: true, animation: $dragAnimation() }"
        class="fi-sidebar-group-items"
    >
        @foreach ($items as $item)
            @if ($item->isFolder())
                @include('livewire.app.favorites-sidebar-nav.folder', ['folder' => $item, 'folders' => $folders])
            @else
                @include('livewire.app.favorites-sidebar-nav.favorite', ['favorite' => $item])
            @endif
        @endforeach
    </ul>

    <div
        x-ref="menu"
        x-cloak
        x-float.placement.bottom-end.flip.teleport.offset="{ offset: 8 }"
        x-transition:enter-start="fi-opacity-0"
        x-transition:leave-end="fi-opacity-0"
        x-on:keydown.down="focusMenuItem(1, $event)"
        x-on:keydown.up="focusMenuItem(-1, $event)"
        x-on:keydown.tab="closeMenu()"
        id="{{ $menuId }}"
        role="menu"
        data-sheet
        x-bind:data-open="shown === 'menu'"
        class="fi-dropdown-panel fi-sidebar-favorite-menu"
    >
        @include('filament.app.sheet-bar', ['title' => $groupLabel])

        <div class="fi-dropdown-list" role="group">
            @foreach ([['previous', 'arrow-up', 'move_up', 'null, menu.previous'], ['next', 'arrow-down', 'move_down', 'menu.next, null']] as [$neighbour, $menuIcon, $menuLabel, $order])
                <button
                    type="button"
                    role="menuitem"
                    tabindex="-1"
                    x-on:click="menu.{{ $neighbour }} && menuMove(menu.parent, {{ $order }})"
                    x-bind:aria-disabled="menu.{{ $neighbour }} ? null : 'true'"
                    x-bind:class="{ 'fi-disabled': ! menu.{{ $neighbour }} }"
                    class="fi-dropdown-list-item"
                >
                    {!! $menuIcons[$menuIcon] !!}
                    <span class="fi-dropdown-list-item-label">{{ __("favorites.actions.{$menuLabel}") }}</span>
                </button>
            @endforeach
            @if ($folders->isNotEmpty())
                <x-filament::dropdown placement="right-start" width="fi-sidebar-favorite-folder-picker" teleport>
                    <x-slot name="trigger">
                        <button type="button" role="menuitem" tabindex="-1" x-on:keydown.right.prevent="open($event)" class="fi-dropdown-list-item">
                            {!! $menuIcons['folder-input'] !!}
                            <span class="fi-dropdown-list-item-label">{{ __('favorites.actions.move') }}</span>
                        </button>
                    </x-slot>

                    @foreach ([[null], $folders] as $choices)
                        <div class="fi-dropdown-list" role="group">
                            @foreach ($choices as $destination)
                                <button
                                    type="button"
                                    role="menuitem"
                                    tabindex="-1"
                                    x-on:click="menuMove(@js($destination?->getKey()), null, null)"
                                    class="fi-dropdown-list-item"
                                >
                                    {!! $menuIcons[$destination ? 'folder' : 'folder-output'] !!}
                                    <span class="fi-dropdown-list-item-label">
                                        <span class="flex w-full items-center gap-2">
                                            <span class="truncate">{{ $destination?->name ?? __('favorites.actions.no_folder') }}</span>
                                            <template x-if="menu.parent === @js($destination?->getKey())">
                                                {!! $menuIcons['check'] !!}
                                            </template>
                                        </span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </x-filament::dropdown>
            @endif
        </div>

        <div class="fi-dropdown-list" role="group">
            <button type="button" role="menuitem" tabindex="-1" x-on:click="closeMenu(); $wire.removeFavorite(menu.key)" class="fi-dropdown-list-item">
                {!! $menuIcons['star-off'] !!}
                <span class="fi-dropdown-list-item-label">{{ __('favorites.actions.remove') }}</span>
            </button>
        </div>
    </div>

    <div
        x-ref="folderMenu"
        x-cloak
        x-float.placement.bottom-end.flip.teleport.offset="{ offset: 8 }"
        x-transition:enter-start="fi-opacity-0"
        x-transition:leave-end="fi-opacity-0"
        x-on:keydown.down="focusMenuItem(1, $event)"
        x-on:keydown.up="focusMenuItem(-1, $event)"
        x-on:keydown.tab="closeMenu()"
        id="{{ $menuId }}-folder"
        role="menu"
        data-sheet
        x-bind:data-open="shown === 'folderMenu'"
        class="fi-dropdown-panel fi-sidebar-favorites-folder-menu"
    >
        @include('filament.app.sheet-bar', ['title' => $groupLabel])

        <div class="fi-dropdown-list" role="group">
            <button type="button" role="menuitem" tabindex="-1" x-on:click="closeMenu(); $wire.mountAction('renameFolder', { folder: menu.key })" class="fi-dropdown-list-item">
                {!! $menuIcons['square-pen'] !!}
                <span class="fi-dropdown-list-item-label">{{ __('favorites.folders.rename') }}</span>
            </button>
            <button type="button" role="menuitem" tabindex="-1" x-on:click="closeMenu(); $wire.mountAction('deleteFolder', { folder: menu.key })" class="fi-dropdown-list-item fi-color fi-color-danger fi-text-color-600 hover:fi-text-color-700 dark:fi-text-color-400 dark:hover:fi-text-color-400">
                {!! $menuIcons['trash'] !!}
                <span class="fi-dropdown-list-item-label">{{ __('favorites.folders.delete') }}</span>
            </button>
        </div>
    </div>
    @endif

    <x-filament-actions::modals />
</li>
