@php
    use App\Filament\Components\Infolists\EditableField;
    use Illuminate\Support\Js;

    $livewire = $entry->getLivewire();
    $field = $entry->getName();
    $row = $entry->getKey();
    $isEditing = $livewire->editingField === $field && $livewire->editingRow === $row;
    $surface = $isEditing ? EditableField::surface(collect($livewire->inlineEditForm->getFlatFields(withHidden: true))->first()) : null;
    $focusRow = 'document.querySelector(`[data-inline-row=\'${CSS.escape('.Js::from($row).')}\']`)?.focus()';
@endphp

@if ($isEditing)
    @php
        $entry->url(null);
    @endphp

    {{-- Livewire morphs the resting row into this one, whose old bindings still read `phone` during the swap. --}}
    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        @class(['fi-inline-editing', 'fi-inline-editing-panel' => $surface === 'panel'])
        data-inline-row="{{ $row }}"
        x-data="{
            phone: window.phoneScreen.matches,
            failed: false,
            saving: false,
            expanded: false,
            clamped: false,
            closing: false,
            pressedRow: null,
            snapshot: JSON.stringify($wire.inlineEditData),
            focusControl(tries = 20) {
                const trigger = {{ Js::from($surface === 'panel') }} && this.$el.querySelector('.fi-inline-edit-control [x-ref=trigger]')

                if (trigger) {
                    trigger.click()

                    return setTimeout(() => this.$el.querySelector('.fi-inline-edit-control [x-ref=panel] input:not([type=hidden])')?.focus(), 50)
                }

                const picker = this.$el.querySelector('.fi-inline-edit-control .fi-linked-records')

                if (picker) {
                    return Alpine.$data(picker).openPanel()
                }

                if (this.$el.querySelector('.fi-inline-edit-control .fi-fo-select:not(.fi-fo-select-native)')) {
                    const select = this.$el.querySelector('.fi-inline-edit-control .fi-select-input-btn')

                    if (select) {
                        select.closest('.fi-inline-edit-control').style.setProperty('--inline-select-width', `${select.offsetWidth}px`)
                    }

                    return select ? select.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true })) : tries && setTimeout(() => this.focusControl(tries - 1), 50)
                }

                if (this.$el.querySelector('.fi-inline-edit-control .fi-fo-date-time-picker') && ! this.$el.querySelector('.fi-inline-edit-control .fi-fo-date-time-picker input[type^=date]')) {
                    const calendar = this.$el.querySelector('.fi-inline-edit-control .fi-fo-date-time-picker-trigger')

                    return calendar && Alpine.$data(calendar).togglePanelVisibility ? Alpine.$data(calendar).togglePanelVisibility() : tries && setTimeout(() => this.focusControl(tries - 1), 50)
                }

                const visible = (selector) => [...this.$el.querySelectorAll(`.fi-inline-edit-control :is(${selector})`)].find((element) => element.checkVisibility())
                const control = visible('input:not([type=hidden]), textarea') ?? visible('select, button, [tabindex]')

                control?.focus()

                if (document.activeElement !== control) {
                    return tries && setTimeout(() => this.focusControl(tries - 1), 50)
                }
            },
            save() {
                if (this.saving) {
                    return
                }

                this.failed = false
                this.saving = true

                $wire.saveInlineEdit()
                    .catch(() => {})
                    .finally(() => this.saving = false)
            },
            dismiss() {
                if (this.saving || this.failed || this.closing) {
                    return
                }

                this.closing = true
                $wire.cancelInlineEdit().catch(() => this.closing = false)
            },
            unchanged() {
                return JSON.stringify($wire.inlineEditData) === this.snapshot
            },
            async closeOutside(event) {
                for (const element of this.$root.querySelectorAll('.fi-inline-edit-control [x-data]')) {
                    const list = Alpine.$data(element)

                    if (typeof list.settle === 'function' && ! await list.settle()) {
                        return
                    }
                }

                this.unchanged() ? this.dismiss() : this.save()

                if (! this.failed) {
                    document.elementsFromPoint(event.clientX, event.clientY)
                        .map((element) => element.closest('.fi-editable-entry, .fi-editable-linked'))
                        .find((row) => row && ! this.$root.contains(row))
                        ?.click()
                }
            },
            saveOnBlur(input) {
                if (this.saving || this.failed || ! $wire.editingField || this.leavesForRow()) {
                    return
                }

                this.unchanged() ? this.dismiss() : input.checkValidity() && this.save()
            },
            leavesForRow() {
                return this.pressedRow !== null && ! this.$root.contains(this.pressedRow)
            },
            leave() {
                if (this.saving || this.failed || this.closing || this.unchanged()) {
                    return
                }

                this.save()
            },
        }"
        x-on:pointerdown.window="pressedRow = $event.target.closest('.fi-editable-entry, .fi-editable-linked')"
        x-bind:style="$store.inlineRow?.row === {{ Js::from($row) }} ? { '--inline-row-height': `${$store.inlineRow.height}px` } : {}"
        x-init="$nextTick(() => focusControl())"
        x-on:keydown.escape.window="$wire.cancelInlineEdit().then(() => {{ $focusRow }}).catch(() => {})"
        x-on:inline-edit-failed.window="if ($event.detail.row === {{ Js::from($row) }}) { failed = true; saving = false }"
    >
        @if ($surface === 'popover')
            <span x-ref="anchor" class="fi-inline-popover-anchor"></span>

            {{ $slot }}

            <div class="fi-inline-popover-backdrop" x-show="! saving && ! closing" x-on:click.stop="closeOutside($event)"></div>

            <div
                class="fi-inline-popover"
                x-anchor.bottom-start.fixed="$refs.anchor"
                x-bind:style="{ '--inline-anchor-width': `${$refs.anchor.offsetWidth}px` }"
                x-on:keydown.meta.enter.prevent="save()"
                x-on:keydown.ctrl.enter.prevent="save()"
            >
                <div class="fi-inline-edit-control fi-fixed-positioning-context">
                    {{ $livewire->inlineEditForm }}
                </div>

                @include('components.filament.app.inline-edit-feedback')
            </div>
        @else
            @if ($surface === 'panel')
                <div class="fi-inline-popover-backdrop" x-show="! saving && ! closing" x-on:click.stop="closeOutside($event)"></div>
            @endif

            <div
                class="fi-inline-edit-control fi-fixed-positioning-context"
                @if ($surface === 'row')
                    x-on:click.outside="$event.target.closest('.fi-editable-entry, .fi-editable-linked') || dismiss()"
                @endif
                @if ($surface === 'panel')
                    x-on:keydown.enter="$event.target.matches('input') && ! $event.defaultPrevented && save()"
                @endif
            >
                {{ $livewire->inlineEditForm }}
            </div>

            @include('components.filament.app.inline-edit-feedback')
        @endif
    </x-filament-infolists::entry-wrapper>
@else
    @php
        $start = '$wire.startInlineEdit('.Js::from($field).', '.Js::from($row).')';
        $leave = "const open = document.querySelector('.fi-inline-editing'); open && ! open.contains(\$el) && Alpine.\$data(open).leave();";
        $guarded = "if (! window.phoneScreen.matches && ! \$event.target.closest('a, button')) { \$event.preventDefault(); {$leave} expanded = false; \$el.classList.remove('fi-editable-expanded'); Alpine.store('inlineRow', { row: ".Js::from($row).", height: \$el.querySelector('.fi-in-entry-content').offsetHeight }); \$el.classList.add('fi-inline-opening'); {$start}.finally(() => \$el.classList.remove('fi-inline-opening')) }";
    @endphp

    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        class="fi-editable-entry"
        data-inline-row="{{ $row }}"
        x-data="{
            phone: window.phoneScreen.matches,
            expanded: false,
            clamped: false,
            init() {
                this.observer = new ResizeObserver(this.measure.bind(this))
                this.observer.observe(this.$el)
            },
            destroy() {
                this.observer?.disconnect()
            },
            measure() {
                const text = this.$el.querySelector('.fi-in-text-item')

                this.clamped = !! text && text.clientHeight < text.scrollHeight
            },
        }"
        x-bind:class="{ 'fi-editable-expanded': expanded }"
        role="button"
        tabindex="0"
        x-bind:role="phone ? null : 'button'"
        x-bind:tabindex="phone ? null : 0"
        x-on:resize.window="phone = window.phoneScreen.matches"
        x-on:click="{{ $guarded }}"
        x-on:keydown.enter="{{ $guarded }}"
        x-on:keydown.space="{{ $guarded }}"
    >
        {{ $slot }}
    </x-filament-infolists::entry-wrapper>
@endif
