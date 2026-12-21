@php
    use Illuminate\Support\Js;

    $livewire = $entry->getLivewire();
    $field = $entry->getName();
    $row = $entry->getKey();
    $isEditing = $livewire->editingField === $field && $livewire->editingRow === $row;
    $surface = $isEditing ? \App\Filament\Components\Infolists\EditableField::surface(collect($livewire->inlineEditForm->getFlatFields(withHidden: true))->first()) : null;
    $focusRow = 'document.querySelector(`[data-inline-row=\'${CSS.escape('.Js::from($row).')}\']`)?.focus()';
@endphp

@if ($isEditing)
    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        @class(['fi-inline-editing', 'fi-inline-editing-panel' => $surface === 'panel'])
        data-inline-row="{{ $row }}"
        x-data="{
            failed: false,
            saving: false,
            initial: null,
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

                const control = this.$el.querySelector('.fi-inline-edit-control :is(input:not([type=hidden]), select, textarea, button, [tabindex])')

                if (! control) {
                    return tries && setTimeout(() => this.focusControl(tries - 1), 50)
                }

                control.focus()
                this.initial = control.value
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
            saveOnBlur(input) {
                if (this.saving || this.failed || ! $wire.editingField) {
                    return
                }

                input.value === this.initial ? $wire.cancelInlineEdit() : input.checkValidity() && this.save()
            },
        }"
        x-init="focusControl()"
        x-on:keydown.escape.window="$wire.cancelInlineEdit().then(() => {{ $focusRow }})"
        x-on:inline-edit-failed.window="if ($event.detail.row === {{ Js::from($row) }}) { failed = true; saving = false }"
    >
        @if ($surface === 'popover')
            <span x-ref="anchor" class="fi-inline-popover-anchor"></span>

            {{ $slot }}

            <div class="fi-inline-popover-backdrop" x-on:click="save()"></div>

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
                <div class="fi-inline-popover-backdrop" x-on:click="save()"></div>
            @endif

            <div
                class="fi-inline-edit-control fi-fixed-positioning-context"
                @if ($surface === 'panel')
                    x-on:keydown.enter="$event.target.matches('input') && ! $event.defaultPrevented && save()"
                @endif
            >
                {{ $livewire->inlineEditForm }}
            </div>

            @include('components.filament.app.inline-edit-feedback')
        @endif
    </x-filament-infolists::entry-wrapper>
@elseif (\App\Filament\Components\Infolists\EditableField::isSwitch($entry))
    @php
        $isOn = (bool) $entry->getState();
        $onClasses = 'fi-toggle-on fi-color fi-color-primary fi-bg-color-500 fi-text-color-500 dark:fi-bg-color-400';
        $save = '$wire.saveFieldValue('.Js::from($field).', state, '.Js::from($entry->getRecord()?->updated_at?->toIso8601String() ?? '').')';
    @endphp

    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        class="fi-editable-entry fi-editable-switch"
        data-inline-row="{{ $row }}"
        x-on:click="$event.target.closest('a, button') || $el.querySelector('.fi-toggle')?.click()"
    >
        <button
            type="button"
            role="switch"
            x-data="{ state: {{ Js::from($isOn) }}, pending: false }"
            x-on:inline-edit-refused.window="pending && (state = ! state)"
            x-bind:aria-checked="state ? 'true' : 'false'"
            x-bind:class="{ {{ Js::from($onClasses) }}: state, 'fi-toggle-off': ! state }"
            x-on:click="state = ! state; pending = true; {{ $save }}.catch(() => state = ! state).finally(() => pending = false)"
            aria-checked="{{ $isOn ? 'true' : 'false' }}"
            aria-label="{{ $entry->getLabel() }}"
            @class(['fi-toggle', $onClasses => $isOn, 'fi-toggle-off' => ! $isOn])
        >
            <div>
                <div aria-hidden="true"></div>
                <div aria-hidden="true"></div>
            </div>
        </button>
    </x-filament-infolists::entry-wrapper>
@else
    @php
        $start = '$wire.startInlineEdit('.Js::from($field).', '.Js::from($row).')';
        $guarded = "if (! \$event.target.closest('a, button')) { \$event.preventDefault(); \$el.classList.add('fi-inline-opening'); {$start}.finally(() => \$el.classList.remove('fi-inline-opening')) }";
    @endphp

    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        class="fi-editable-entry"
        data-inline-row="{{ $row }}"
        role="button"
        tabindex="0"
        x-on:click="{{ $guarded }}"
        x-on:keydown.enter="{{ $guarded }}"
        x-on:keydown.space="{{ $guarded }}"
    >
        {{ $slot }}
    </x-filament-infolists::entry-wrapper>
@endif
