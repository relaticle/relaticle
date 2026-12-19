@php($valueActions = \Relaticle\CustomAttributes\CustomAttributes::valueActions())
<div
    x-data="{
        target: null,
        record: null,
        attribute: null,
        locked: false,
        hasConfidence: false,
        actions: [],
        hover: { cell: null, action: null, top: 0, left: 0 },
        card: { cell: null, level: null, reasoning: '', citations: [], top: 0, left: 0, pinned: false },
        cardTimer: null,
        menu: false,
        history: false,
        historyRequest: 0,
        loading: false,
        top: 0,
        left: 0,
        press: null,
        pressedAt: null,
        longPressed: false,
        swallowUntil: 0,
        opener: null,
        at: null,
        cell(event) {
            return this.beneath(event)
                ?? event.target.closest?.('[data-value-menu]')
                ?? event.target.closest?.('.fi-ta-cell')?.querySelector('[data-value-menu]')
                ?? null
        },
        beneath(event) {
            if (! event.target.closest?.('[data-value-hover-button]')) {
                return null
            }

            return document.elementsFromPoint(event.clientX, event.clientY).find((element) => element.matches('.fi-ta-cell'))?.querySelector('[data-value-menu]')
                ?? (this.hover.cell?.isConnected ? this.hover.cell : null)
        },
        frame(cell) {
            return cell?.closest('.fi-ta-cell') ?? cell
        },
        spot(cell) {
            const rect = cell?.isConnected ? this.frame(cell).getBoundingClientRect() : null

            return rect ? `${Math.round(rect.left)}:${Math.round(rect.top)}` : null
        },
        // A table refresh restores its scroll and fires scroll without moving anything, so only a moved anchor closes.
        scrolled(event) {
            if (this.hover.cell && this.spot(this.hover.cell) !== this.hover.at) {
                this.hideHover()
            }
            if (this.card.cell && this.spot(this.card.cell) !== this.card.at) {
                this.hideCard()
            }
            if ((this.menu || this.history) && ! event.target.closest?.('[data-value-history]') && this.spot(this.target) !== this.at) {
                this.close()
            }
        },
        open(cell, x, y) {
            this.frame(this.target)?.removeAttribute('data-value-menu-active')
            this.opener = this.frame(cell).contains(document.activeElement) ? document.activeElement : null
            this.target = cell
            this.record = cell.dataset.valueMenuRecord
            this.attribute = cell.dataset.valueMenu
            this.locked = cell.hasAttribute('data-value-menu-locked')
            this.hasConfidence = (cell.hasAttribute('data-confidence') ? cell : cell.closest('[data-confidence]')) !== null
            this.actions = (cell.dataset.valueActions ?? '').split(' ').filter(Boolean)
            this.hideHover()
            this.hideCard()
            this.history = false
            this.menu = true
            this.at = this.spot(cell)
            this.frame(cell).setAttribute('data-value-menu-active', '')
            this.$nextTick(() => {
                this.place(this.$refs.menu, x, y)
                this.items()[0]?.focus({ preventScroll: true })
            })
        },
        items() {
            return [...this.$refs.menu.querySelectorAll('[data-value-menu-item]:not([disabled])')].filter((item) => item.offsetParent !== null)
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
            const frame = this.frame(this.target ?? this.card.cell)
            const opener = this.opener
            this.close()
            this.hideCard()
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
        records(cell) {
            const own = cell.dataset.valueMenuRecord
            const [type] = own.split(':')
            const row = cell.closest('tr')
            if (! row?.querySelector('.fi-ta-record-checkbox')?.checked) {
                return [own]
            }
            const selected = [...row.closest('.fi-ta').querySelectorAll('.fi-ta-record-checkbox:checked')].map((box) => `${type}:${box.value}`)

            return [...new Set([own, ...selected])]
        },
        async act(name, cell = this.target) {
            if (! cell) {
                return
            }
            const records = this.records(cell)
            const attribute = cell.dataset.valueMenu
            this.close()
            this.hideHover()
            await this.$wire.act(name, records, attribute)
        },
        pointerOver(event) {
            if (event.pointerType !== 'mouse' || event.target.closest?.('[data-value-hover-button]')) {
                return
            }
            const cell = event.target.closest?.('.fi-ta-cell')?.querySelector('[data-value-hover]:not([data-value-pending])') ?? null
            if (cell === this.hover.cell) {
                return
            }
            if (! cell || this.menu || this.history) {
                this.hideHover()

                return
            }
            const rect = this.frame(cell).getBoundingClientRect()
            const end = getComputedStyle(cell).direction === 'rtl' ? rect.left : rect.right
            const inset = cell.hasAttribute('data-confidence') ? 32 : 8
            this.hover = { cell, at: this.spot(cell), action: cell.dataset.valueHover, top: rect.top + rect.height / 2, left: getComputedStyle(cell).direction === 'rtl' ? end + inset : end - inset }
        },
        hideHover() {
            this.hover = { cell: null, action: null, top: 0, left: 0 }
        },
        keepCard() {
            clearTimeout(this.cardTimer)
            this.cardTimer = null
        },
        pointerMove(event) {
            if (this.card.pinned) {
                return
            }
            if (event.target.closest?.('[data-confidence-card]')) {
                this.keepCard()

                return
            }
            const cell = event.target.closest?.('[data-confidence]')
            const rect = cell?.getBoundingClientRect()
            const rtl = cell && getComputedStyle(cell).direction === 'rtl'
            const dot = rect && { x: rtl ? rect.left + 16 : rect.right - 16, y: rect.top + rect.height / 2 }
            if (dot && Math.abs(event.clientX - dot.x) <= 10 && Math.abs(event.clientY - dot.y) <= 10) {
                this.keepCard()
                cell === this.card.cell || this.showCard(cell, dot)

                return
            }
            if (this.card.cell && ! this.cardTimer) {
                this.cardTimer = setTimeout(() => this.hideCard(), 200)
            }
        },
        openConfidence() {
            const cell = this.target?.hasAttribute('data-confidence') ? this.target : this.target?.closest('[data-confidence]')
            if (! cell) {
                return
            }
            const rect = this.frame(cell).getBoundingClientRect()
            this.close()
            this.showCard(cell, { x: rect.left + 12, y: rect.bottom }, true)
            this.$nextTick(() => this.$refs.card.focus({ preventScroll: true }))
        },
        showCard(cell, dot, pinned = false) {
            let citations = []
            try {
                citations = JSON.parse(cell.dataset.confidenceCitations ?? '[]').filter((url) => /^https?:\/\//i.test(url))
            } catch {}
            this.card = { cell, at: this.spot(cell), level: cell.dataset.confidence, reasoning: cell.dataset.confidenceReasoning ?? '', citations, top: dot.y + 10, left: dot.x - 12, pinned }
            this.$nextTick(() => {
                const panel = this.$refs.card
                this.card.left = Math.max(8, Math.min(this.card.left, window.innerWidth - panel.offsetWidth - 8))
                this.card.top = this.card.top + panel.offsetHeight > window.innerHeight - 8 ? Math.max(8, dot.y - 10 - panel.offsetHeight) : this.card.top
            })
        },
        hideCard() {
            clearTimeout(this.cardTimer)
            this.cardTimer = null
            this.card = { cell: null, level: null, reasoning: '', citations: [], top: 0, left: 0, pinned: false }
        },
        host(url) {
            try {
                return new URL(url).host
            } catch {
                return url
            }
        },
        async showHistory() {
            const rect = this.frame(this.target).getBoundingClientRect()
            const request = ++this.historyRequest
            this.menu = false
            this.loading = true
            this.history = true
            this.$nextTick(() => {
                this.placeBeside(rect)
                this.$refs.history.focus({ preventScroll: true })
            })
            await this.$wire.loadHistory(this.record, this.attribute)
            if (request !== this.historyRequest || ! this.history) {
                return
            }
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
    x-on:pointermove.window="pressMove($event); pointerMove($event)"
    x-on:pointerover.window="pointerOver($event)"
    x-on:pointerup.window="pressEnd()"
    x-on:pointercancel.window="pressEnd()"
    x-on:click.window.capture="click($event)"
    x-on:keydown.escape.window="(menu || history || card.cell) && escape()"
    x-on:resize.window="close(); hideHover(); hideCard()"
    x-on:scroll.window.capture="scrolled($event)"
    x-on:livewire:navigating.window="pressEnd(); close(); hideHover(); hideCard()"
    data-value-menu-root
>
    <div
        x-ref="menu"
        x-cloak
        x-bind:class="{ 'hidden': ! menu }"
        x-bind:style="{ top: `${top}px`, left: `${left}px` }"
        x-on:click.outside="menu && ! history && close()"
        x-on:focusout="menu && $event.relatedTarget && ! $refs.menu.contains($event.relatedTarget) && close()"
        x-on:keydown.arrow-down.prevent="step(1)"
        x-on:keydown.arrow-up.prevent="step(-1)"
        x-on:keydown.tab.prevent="escape()"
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
        @if ($valueActions !== [])
            <div class="fi-dropdown-list" x-show="! locked && actions.length > 0">
                @foreach ($valueActions as $name => $action)
                    <x-filament::dropdown.list.item
                        :icon="$action->icon"
                        role="menuitem"
                        :data-value-menu-item="$name"
                        x-show="actions.includes({{ \Illuminate\Support\Js::from($name) }})"
                        x-on:click="act({{ \Illuminate\Support\Js::from($name) }})"
                        wire:key="value-action-{{ $name }}"
                    >
                        {{ ($action->label)() }}
                    </x-filament::dropdown.list.item>
                @endforeach
            </div>
        @endif
        <div class="fi-dropdown-list">
            <x-filament::dropdown.list.item
                icon="lucide-info"
                role="menuitem"
                data-value-menu-item="confidence"
                x-show="hasConfidence"
                x-on:click="openConfidence()"
            >
                {{ __('custom-attributes::custom-attributes.value_menu.confidence') }}
            </x-filament::dropdown.list.item>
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
        class="fi-value-history fixed z-60 flex outline-none max-h-[min(24rem,calc(100dvh-1rem))] w-80 max-w-[calc(100vw-1rem)] flex-col rounded-menu bg-white shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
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
                                <x-filament::icon icon="lucide-zap" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" />
                            @elseif ($entry['source'] === \Relaticle\CustomAttributes\Enums\WriteSource::Ai->value)
                                <x-filament::icon icon="lucide-sparkles" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" />
                            @elseif (filled($entry['avatar']))
                                <img src="{{ $entry['avatar'] }}" alt="" class="size-4 shrink-0 rounded-full object-cover" />
                            @else
                                <x-filament::icon icon="lucide-circle-user" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" />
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

    @foreach ($valueActions as $name => $action)
        <button
            type="button"
            x-cloak
            x-show="hover.action === {{ \Illuminate\Support\Js::from($name) }}"
            x-bind:style="{ top: `${hover.top}px`, left: `${hover.left}px` }"
            x-on:click="act({{ \Illuminate\Support\Js::from($name) }}, beneath($event))"
            x-on:pointerleave="$event.relatedTarget?.closest?.('.fi-ta-cell')?.querySelector('[data-value-hover]') === hover.cell || hideHover()"
            wire:key="value-hover-{{ $name }}"
            data-value-hover-button="{{ $name }}"
            class="fixed z-30 inline-flex -translate-x-full -translate-y-1/2 items-center gap-1 rounded-menu-item bg-white px-1.5 py-0.5 text-xs font-medium text-gray-700 shadow-sm ring-1 ring-gray-950/10 hover:bg-gray-50 rtl:translate-x-0 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/20 dark:hover:bg-white/5"
        >
            <x-filament::icon :icon="$action->icon" class="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" />
            {{ ($action->hoverLabel)() }}
        </button>
    @endforeach

    <div
        x-ref="card"
        x-cloak
        x-show="card.cell !== null"
        x-bind:style="{ top: `${card.top}px`, left: `${card.left}px` }"
        x-on:pointerleave="! card.pinned && ! cardTimer && (cardTimer = setTimeout(() => hideCard(), 200))"
        x-on:click.outside="card.pinned && ! $event.target.closest('[data-value-menu-item]') && hideCard()"
        role="dialog"
        tabindex="-1"
        aria-label="{{ __('custom-attributes::custom-attributes.confidence.title') }}"
        data-confidence-card
        class="fixed z-60 w-72 max-w-[calc(100vw-1rem)] rounded-menu bg-white p-3 outline-none shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
    >
        <p class="flex items-center gap-2 text-sm font-medium text-gray-950 dark:text-white">
            <span class="size-2 shrink-0 rounded-full" x-bind:data-confidence-level="card.level"></span>
            {{ __('custom-attributes::custom-attributes.confidence.title') }}
            <span class="font-normal text-gray-500 dark:text-gray-400" x-text="{{ \Illuminate\Support\Js::from([
                'high' => __('custom-attributes::custom-attributes.confidence.high'),
                'medium' => __('custom-attributes::custom-attributes.confidence.medium'),
                'low' => __('custom-attributes::custom-attributes.confidence.low'),
            ]) }}[card.level] ?? ''"></span>
        </p>
        <p x-show="card.reasoning !== ''" x-text="card.reasoning" class="mt-1.5 text-sm text-gray-700 dark:text-gray-300" data-confidence-reasoning></p>
        <ul x-show="card.citations.length > 0" class="mt-2 flex flex-col gap-1 border-t border-gray-200 pt-2 dark:border-white/10">
            <template x-for="(url, index) in card.citations" x-bind:key="index">
                <li class="min-w-0">
                    <a x-bind:href="url" x-text="host(url)" target="_blank" rel="noreferrer noopener" class="block truncate text-sm text-primary-600 hover:underline dark:text-primary-400" data-confidence-citation></a>
                </li>
            </template>
        </ul>
    </div>
</div>
