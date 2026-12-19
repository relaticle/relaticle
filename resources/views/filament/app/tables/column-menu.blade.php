<div
    x-data="tableColumnMenu"
    x-on:column-menu-open.window="open($event.detail)"
    x-on:resize.window="close(false)"
    x-on:scroll.window.capture="close(false)"
    x-on:livewire:navigating.window="close(false)"
    x-on:column-menu-close.window="close(false)"
    class="contents" wire:ignore wire:key="{{ $this->getId() }}.table.column-menu">
    <div
        x-init="panel = $el"
        role="menu"
        aria-label="{{ __('filament/panel.tables.column_menu.options') }}"
        x-cloak
        x-bind:class="{ 'hidden': column === null }"
        x-bind:style="{ top: `${top}px`, left: `${left}px` }"
        x-on:keydown.escape.prevent.stop="close(true)"
        x-on:keydown.arrow-down.prevent="step(1)"
        x-on:keydown.arrow-up.prevent="step(-1)"
        x-on:keydown.home.prevent="items()[0]?.focus()"
        x-on:keydown.end.prevent="items().at(-1)?.focus()"
        x-on:focusout="focusLeft($event)"
        x-on:click.outside="$event.target.closest('.column-resize-handle-bar') || ! $event.target.closest('thead th[x-data^=resizableColumn]') ? close(false) : null"
        class="fi-dropdown-panel fi-ta-column-menu"
    >
        <div class="fi-dropdown-list" x-show="sortable">
            <x-filament::dropdown.list.item
                icon="lucide-arrow-up-narrow-wide"
                role="menuitemradio"
                data-column-menu-item="sortAscending"
                x-bind:aria-checked="(sorted === 'asc').toString()"
                x-on:click="sortBy('asc')"
            >
                {{ __('filament/panel.tables.column_menu.sort_ascending') }}
                <x-filament::icon icon="lucide-check" class="fi-menu-check" x-show="sorted === 'asc'" />
            </x-filament::dropdown.list.item>
            <x-filament::dropdown.list.item
                icon="lucide-arrow-down-wide-narrow"
                role="menuitemradio"
                data-column-menu-item="sortDescending"
                x-bind:aria-checked="(sorted === 'desc').toString()"
                x-on:click="sortBy('desc')"
            >
                {{ __('filament/panel.tables.column_menu.sort_descending') }}
                <x-filament::icon icon="lucide-check" class="fi-menu-check" x-show="sorted === 'desc'" />
            </x-filament::dropdown.list.item>
        </div>
        <div class="fi-dropdown-list" x-show="movable">
            <x-filament::dropdown.list.item
                icon="lucide-arrow-left"
                data-column-menu-item="moveLeft"
                x-bind:disabled="! canMoveLeft"
                x-bind:aria-disabled="(! canMoveLeft).toString()"
                x-bind:class="{ 'fi-disabled': ! canMoveLeft }"
                x-on:click="refresh() && canMoveLeft && choose(() => $wire.moveTableColumn(column, before.left), column)"
            >
                {{ __('filament/panel.tables.column_menu.move_left') }}
            </x-filament::dropdown.list.item>
            <x-filament::dropdown.list.item
                icon="lucide-arrow-right"
                data-column-menu-item="moveRight"
                x-bind:disabled="! canMoveRight"
                x-bind:aria-disabled="(! canMoveRight).toString()"
                x-bind:class="{ 'fi-disabled': ! canMoveRight }"
                x-on:click="refresh() && canMoveRight && choose(() => $wire.moveTableColumn(column, before.right), column)"
            >
                {{ __('filament/panel.tables.column_menu.move_right') }}
            </x-filament::dropdown.list.item>
        </div>
        @foreach (\Relaticle\CustomAttributes\CustomAttributes::valueActions() as $name => $valueAction)
            @if (($valueAction->configurable)() || ($valueAction->authorized)())
                <div class="fi-dropdown-list" x-show="valueAction === @js($name)" wire:key="column-value-action-{{ $name }}">
                    @if (($valueAction->configurable)())
                        <x-filament::dropdown.list.item
                            icon="lucide-settings"
                            :data-column-menu-item="$valueAction->settingsAction"
                            x-on:click="window.columnPopoverAnchor = anchor?.getBoundingClientRect(); window.columnPopoverReturn = ((button) => () => button?.click())(trigger); choose(() => $wire.mountAction({{ \Illuminate\Support\Js::from($valueAction->settingsAction) }}, { attribute }), null)"
                        >
                            {{ ($valueAction->settingsLabel)() }}
                        </x-filament::dropdown.list.item>
                    @endif
                    @if (($valueAction->authorized)())
                        <x-filament::dropdown.list.item
                            :icon="$valueAction->icon"
                            :data-column-menu-item="$valueAction->columnAction"
                            x-on:click="choose(() => $wire.mountAction({{ \Illuminate\Support\Js::from($valueAction->columnAction) }}, { attribute }), null)"
                        >
                            {{ ($valueAction->hoverLabel)() }}
                        </x-filament::dropdown.list.item>
                    @endif
                </div>
            @endif
        @endforeach
        <div class="fi-dropdown-list">
            <x-filament::dropdown.list.item
                icon="lucide-pin"
                data-column-menu-item="pin"
                x-show="! pinned"
                x-on:click="choose(() => $wire.pinTableColumn(column), column)"
            >
                {{ __('filament/panel.tables.column_menu.pin') }}
            </x-filament::dropdown.list.item>
            <x-filament::dropdown.list.item
                icon="lucide-pin-off"
                data-column-menu-item="unpin"
                x-show="pinned"
                x-on:click="choose(() => $wire.unpinTableColumn(column), column)"
            >
                {{ __('filament/panel.tables.column_menu.unpin') }}
            </x-filament::dropdown.list.item>
        </div>
        <div class="fi-dropdown-list">
            <x-filament::dropdown.list.item
                icon="lucide-tag"
                data-column-menu-item="editLabel"
                x-on:click="editLabel()"
            >
                {{ __('filament/panel.tables.column_menu.edit_label') }}
            </x-filament::dropdown.list.item>
            <x-filament::dropdown.list.item
                icon="lucide-eye-off"
                data-column-menu-item="hide"
                x-show="hideable"
                x-on:click="refresh() && choose(() => $wire.hideTableColumn(column), neighbour)"
            >
                {{ __('filament/panel.tables.column_menu.hide') }}
            </x-filament::dropdown.list.item>
        </div>
        @if (\Relaticle\CustomAttributes\CustomAttributesPlugin::get()->isAuthorized())
            <div class="fi-dropdown-list" x-show="attribute !== null">
                <x-filament::dropdown.list.item
                    icon="lucide-pencil"
                    data-column-menu-item="editAttribute"
                    x-on:click="choose(() => $wire.mountAction('editAttribute', { attribute }), null)"
                >
                    {{ __('filament/panel.tables.column_menu.edit_attribute') }}
                </x-filament::dropdown.list.item>
            </div>
        @endif
    </div>
</div>
