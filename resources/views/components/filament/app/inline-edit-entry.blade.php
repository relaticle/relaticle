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

    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        @class(['fi-inline-editing', 'fi-inline-editing-panel' => $surface === 'panel'])
        data-inline-row="{{ $row }}"
        x-data="{
            failed: false,
            saving: false,
            expanded: false,
            clamped: false,
            closing: false,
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
                const control = visible('input:not([type=hidden]), select, textarea') ?? visible('button, [tabindex]')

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
            async closeOutside() {
                for (const element of this.$root.querySelectorAll('.fi-inline-edit-control [x-data]')) {
                    const list = Alpine.$data(element)

                    if (typeof list.settle === 'function' && ! await list.settle()) {
                        return
                    }
                }

                this.unchanged() ? this.dismiss() : this.save()
            },
            saveOnBlur(input) {
                if (this.saving || this.failed || ! $wire.editingField) {
                    return
                }

                this.unchanged() ? this.dismiss() : input.checkValidity() && this.save()
            },
        }"
        x-init="$nextTick(() => focusControl())"
        x-on:keydown.escape.window="$wire.cancelInlineEdit().then(() => {{ $focusRow }}).catch(() => {})"
        x-on:inline-edit-failed.window="if ($event.detail.row === {{ Js::from($row) }}) { failed = true; saving = false }"
    >
        @if ($surface === 'popover')
            <span x-ref="anchor" class="fi-inline-popover-anchor"></span>

            {{ $slot }}

            <div class="fi-inline-popover-backdrop" x-show="! saving && ! closing" x-on:click.stop="closeOutside()"></div>

            <div
                class="fi-inline-popover"
                x-anchor.bottom-start.fixed="$refs.anchor"
                x-bind:style="{ width: `${$refs.anchor.offsetWidth + 16}px` }"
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
                <div class="fi-inline-popover-backdrop" x-show="! saving && ! closing" x-on:click.stop="closeOutside()"></div>
            @endif

            <div
                class="fi-inline-edit-control fi-fixed-positioning-context"
                @if ($surface === 'row')
                    x-on:click.outside="dismiss()"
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
        $guarded = "if (! \$event.target.closest('a, button')) { \$event.preventDefault(); expanded = false; \$el.classList.remove('fi-editable-expanded'); document.documentElement.style.setProperty('--inline-row-height', \$el.querySelector('.fi-in-entry-content').offsetHeight + 'px'); \$el.classList.add('fi-inline-opening'); {$start}.finally(() => \$el.classList.remove('fi-inline-opening')) }";
    @endphp

    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        class="fi-editable-entry"
        data-inline-row="{{ $row }}"
        x-data="{
            expanded: false,
            clamped: false,
            init() {
                this.$nextTick(this.measure.bind(this))
            },
            measure() {
                const text = this.$el.querySelector('.fi-in-text-item')

                this.clamped = !! text && text.clientHeight < text.scrollHeight
            },
        }"
        x-bind:class="{ 'fi-editable-expanded': expanded }"
        role="button"
        tabindex="0"
        x-on:click="{{ $guarded }}"
        x-on:keydown.enter="{{ $guarded }}"
        x-on:keydown.space="{{ $guarded }}"
    >
        {{ $slot }}
    </x-filament-infolists::entry-wrapper>
@endif
