<div
    x-data="{
        target: null,
        record: null,
        attribute: null,
        locked: false,
        menu: false,
        history: false,
        loading: false,
        top: 0,
        left: 0,
        press: null,
        pressedAt: null,
        longPressed: false,
        swallowUntil: 0,
        opener: null,
        cell(event) {
            return event.target.closest?.('[data-value-menu]')
                ?? event.target.closest?.('.fi-ta-cell')?.querySelector('[data-value-menu]')
                ?? null
        },
        frame(cell) {
            return cell?.closest('.fi-ta-cell') ?? cell
        },
        open(cell, x, y) {
            this.frame(this.target)?.removeAttribute('data-value-menu-active')
            this.opener = this.frame(cell).contains(document.activeElement) ? document.activeElement : null
            this.target = cell
            this.record = cell.dataset.valueMenuRecord
            this.attribute = cell.dataset.valueMenu
            this.locked = cell.hasAttribute('data-value-menu-locked')
            this.history = false
            this.menu = true
            this.frame(cell).setAttribute('data-value-menu-active', '')
            this.$nextTick(() => {
                this.place(this.$refs.menu, x, y)
                this.items()[0]?.focus({ preventScroll: true })
            })
        },
        items() {
            return [...this.$refs.menu.querySelectorAll('[data-value-menu-item]:not([disabled])')]
        },
        step(by) {
            const items = this.items()
            const at = items.indexOf(document.activeElement)
            items[(at + by + items.length) % items.length]?.focus({ preventScroll: true })
        },
        place(panel, x, y) {
            const room = 8
            const width = panel.offsetWidth
            const height = panel.offsetHeight
            this.left = Math.max(room, Math.min(x, window.innerWidth - width - room))
            this.top = Math.max(room, Math.min(y, window.innerHeight - height - room))
        },
        contextMenu(event) {
            const cell = this.cell(event)
            if (! cell) {
                return
            }
            event.preventDefault()
            if (event.clientX === 0 && event.clientY === 0) {
                const rect = this.frame(cell).getBoundingClientRect()
                this.open(cell, rect.left, rect.bottom)

                return
            }
            this.open(cell, event.clientX, event.clientY)
        },
        pressStart(event) {
            this.longPressed = false
            this.swallowUntil = 0
            if (event.pointerType === 'mouse') {
                return
            }
            const cell = this.cell(event)
            if (! cell) {
                return
            }
            this.pressedAt = { x: event.clientX, y: event.clientY }
            this.press = setTimeout(() => {
                this.press = null
                this.longPressed = true
                this.open(cell, this.pressedAt.x, this.pressedAt.y)
            }, 500)
        },
        pressMove(event) {
            if (this.press && Math.hypot(event.clientX - this.pressedAt.x, event.clientY - this.pressedAt.y) > 10) {
                this.pressEnd()
            }
        },
        pressEnd() {
            clearTimeout(this.press)
            this.press = null
            if (this.longPressed) {
                this.longPressed = false
                this.swallowUntil = performance.now() + 400
            }
        },
        click(event) {
            if (performance.now() < this.swallowUntil) {
                this.swallowUntil = 0
                event.preventDefault()
                event.stopPropagation()
            }
        },
        close() {
            this.menu = false
            this.history = false
            this.frame(this.target)?.removeAttribute('data-value-menu-active')
            this.target = null
        },
        escape() {
            const frame = this.frame(this.target)
            const opener = this.opener
            this.close()
            if (opener?.isConnected) {
                opener.focus({ preventScroll: true })

                return
            }
            if (frame?.isConnected) {
                frame.hasAttribute('tabindex') || frame.setAttribute('tabindex', '-1')
                frame.focus({ preventScroll: true })
            }
        },
        notify(title, danger = false) {
            const notification = new window.FilamentNotification().title(title)
            ;(danger ? notification.danger() : notification.success()).send()
        },
        refresh(target) {
            const owner = target?.closest('[wire\\:id]')
            owner && window.Livewire.find(owner.getAttribute('wire:id'))?.$refresh()
        },
        async copy() {
            const text = this.target?.dataset.valueMenuCopy ?? this.target?.innerText.trim() ?? ''
            this.close()
            try {
                await navigator.clipboard.writeText(text)
                this.notify(@js(__('custom-attributes::custom-attributes.value_menu.copied')))
            } catch {
                this.notify(@js(__('custom-attributes::custom-attributes.value_menu.clipboard_denied')), true)
            }
        },
        async paste() {
            if (this.locked) {
                return
            }
            const target = this.target
            this.close()
            let text = null
            try {
                text = await navigator.clipboard.readText()
            } catch {
                this.notify(@js(__('custom-attributes::custom-attributes.value_menu.clipboard_denied')), true)

                return
            }
            if (await this.$wire.paste(this.record, this.attribute, text)) {
                this.refresh(target)
            }
        },
        async clear() {
            if (this.locked) {
                return
            }
            const target = this.target
            this.close()
            if (await this.$wire.clear(this.record, this.attribute)) {
                this.refresh(target)
            }
        },
        async showHistory() {
            const rect = this.frame(this.target).getBoundingClientRect()
            this.menu = false
            this.loading = true
            this.history = true
            this.$nextTick(() => {
                this.placeBeside(rect)
                this.$refs.history.focus({ preventScroll: true })
            })
            await this.$wire.loadHistory(this.record, this.attribute)
            this.loading = false
            this.$nextTick(() => this.placeBeside(rect))
        },
        placeBeside(rect) {
            const panel = this.$refs.history
            const room = 8
            const width = panel.offsetWidth
            const fits = rect.right + room + width <= window.innerWidth - room
            this.place(panel, fits ? rect.right + room : rect.left - width - room, rect.top)
        },
    }"
    x-on:contextmenu.window="contextMenu($event)"
    x-on:pointerdown.window="pressStart($event)"
    x-on:pointermove.window="pressMove($event)"
    x-on:pointerup.window="pressEnd()"
    x-on:pointercancel.window="pressEnd()"
    x-on:click.window.capture="click($event)"
    x-on:keydown.escape.window="(menu || history) && escape()"
    x-on:resize.window="close()"
    x-on:scroll.window.capture="$event.target.closest?.('[data-value-history]') || close()"
    x-on:livewire:navigating.window="close()"
    data-value-menu-root
>
    <div
        x-ref="menu"
        x-cloak
        x-bind:class="{ 'hidden': ! menu }"
        x-bind:style="{ top: `${top}px`, left: `${left}px` }"
        x-on:click.outside="menu && ! history && close()"
        x-on:keydown.arrow-down.prevent="step(1)"
        x-on:keydown.arrow-up.prevent="step(-1)"
        role="menu"
        aria-label="{{ __('custom-attributes::custom-attributes.value_menu.label') }}"
        class="fi-dropdown-panel fi-value-menu"
    >
        <div class="fi-dropdown-list">
            <x-filament::dropdown.list.item icon="lucide-copy" role="menuitem" data-value-menu-item="copy" x-on:click="copy()">
                {{ __('custom-attributes::custom-attributes.value_menu.copy') }}
            </x-filament::dropdown.list.item>
            <x-filament::dropdown.list.item
                icon="lucide-clipboard-paste"
                role="menuitem"
                data-value-menu-item="paste"
                x-bind:disabled="locked"
                x-bind:aria-disabled="locked.toString()"
                x-bind:class="{ 'fi-disabled': locked }"
                x-on:click="paste()"
            >
                {{ __('custom-attributes::custom-attributes.value_menu.paste') }}
            </x-filament::dropdown.list.item>
        </div>
        <div class="fi-dropdown-list">
            <x-filament::dropdown.list.item icon="lucide-history" role="menuitem" data-value-menu-item="history" x-on:click="showHistory()">
                {{ __('custom-attributes::custom-attributes.value_menu.history') }}
            </x-filament::dropdown.list.item>
        </div>
        <div class="fi-dropdown-list">
            <x-filament::dropdown.list.item
                icon="lucide-eraser"
                role="menuitem"
                data-value-menu-item="clear"
                x-bind:disabled="locked"
                x-bind:aria-disabled="locked.toString()"
                x-bind:class="{ 'fi-disabled': locked }"
                x-on:click="clear()"
            >
                {{ __('custom-attributes::custom-attributes.value_menu.clear') }}
            </x-filament::dropdown.list.item>
        </div>
    </div>

    <div
        x-ref="history"
        x-cloak
        x-bind:class="{ 'hidden': ! history }"
        x-bind:style="{ top: `${top}px`, left: `${left}px` }"
        x-on:click.outside="$event.target.closest('[data-value-menu-item]') || close()"
        role="dialog"
        tabindex="-1"
        aria-label="{{ __('custom-attributes::custom-attributes.history.title') }}"
        class="fi-value-history fixed z-60 flex outline-none max-h-96 w-80 max-w-[calc(100vw-1rem)] flex-col rounded-menu bg-white shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
        data-value-history
    >
        <p class="px-3 pt-3 pb-2 text-sm font-medium text-gray-950 dark:text-white">
            {{ __('custom-attributes::custom-attributes.history.title') }}
        </p>

        <div class="min-h-0 overflow-y-auto px-3 pb-3">
            <p x-show="loading" class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('custom-attributes::custom-attributes.history.loading') }}
            </p>

            <ol x-show="! loading" class="relative">
                @forelse ($entries as $index => $entry)
                    <li wire:key="value-history-{{ $index }}" data-value-history-entry class="relative pb-3 ps-5 last:pb-0">
                        @unless ($loop->last)
                            <span class="absolute start-[5px] top-3 bottom-0 w-px bg-gray-200 dark:bg-white/10" aria-hidden="true"></span>
                        @endunless
                        <span class="absolute start-0.5 top-1.5 size-2 rounded-full border border-gray-300 bg-white dark:border-white/20 dark:bg-gray-900" aria-hidden="true"></span>

                        <p class="flex min-w-0 items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                            @if ($entry['source'] === \Relaticle\CustomAttributes\Enums\WriteSource::Enrichment->value)
                                <x-filament::icon icon="lucide-zap" class="size-4 shrink-0 text-gray-400" />
                            @elseif ($entry['source'] === \Relaticle\CustomAttributes\Enums\WriteSource::Ai->value)
                                <x-filament::icon icon="lucide-sparkles" class="size-4 shrink-0 text-gray-400" />
                            @elseif (filled($entry['avatar']))
                                <img src="{{ $entry['avatar'] }}" alt="" class="size-4 shrink-0 rounded-full object-cover" />
                            @else
                                <x-filament::icon icon="lucide-circle-user" class="size-4 shrink-0 text-gray-400" />
                            @endif
                            <span class="truncate font-medium text-gray-950 dark:text-white" data-value-history-actor>{{ $entry['actor'] }}</span>
                            <span aria-hidden="true">·</span>
                            <span class="shrink-0 tabular-nums">{{ $entry['at'] }}</span>
                        </p>

                        <p class="mt-0.5 line-clamp-3 text-sm text-gray-950 dark:text-white" data-value-history-value>
                            @if ($entry['value'] === null)
                                <span class="text-gray-500 dark:text-gray-400">{{ __('custom-attributes::custom-attributes.history.cleared') }}</span>
                            @else
                                <span class="text-gray-500 dark:text-gray-400">{{ __('custom-attributes::custom-attributes.history.updated') }}</span>
                                {{ $entry['value'] }}
                            @endif
                        </p>
                    </li>
                @empty
                    <li class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('custom-attributes::custom-attributes.history.empty') }}
                    </li>
                @endforelse
            </ol>
        </div>
    </div>
</div>
