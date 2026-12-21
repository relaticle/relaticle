@php
    use Illuminate\Support\Js;

    $livewire = $entry->getLivewire();
    $field = $entry->getName();
    $row = $entry->getKey();
    $isEditing = $livewire->editingField === $field && $livewire->editingRow === $row;
    $focusRow = 'document.querySelector(`[data-inline-row=\'${CSS.escape('.Js::from($row).')}\']`)?.focus()';
@endphp

@if ($isEditing)
    <x-filament-infolists::entry-wrapper
        :entry="$entry"
        class="fi-inline-editing"
        data-inline-row="{{ $row }}"
        x-data="{
            failed: false,
            saving: false,
            initial: null,
            focusControl(tries = 20) {
                const control = this.$el.querySelector('.fi-in-entry-content :is(input:not([type=hidden]), select, textarea, button, [tabindex])')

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
        x-on:keydown.escape="$wire.cancelInlineEdit().then(() => {{ $focusRow }})"
        x-on:inline-edit-failed.window="if ($event.detail.row === {{ Js::from($row) }}) { failed = true; saving = false }"
    >
        <div class="fi-inline-edit-control">
            {{ $livewire->inlineEditForm }}
        </div>

        <x-filament::loading-indicator
            wire:loading.delay
            wire:target="saveInlineEdit, inlineEditData"
            class="fi-inline-edit-saving"
        />

        <div x-show="failed" x-cloak class="fi-inline-edit-failed">
            <span>{{ __('filament/record-page.inline_edit.failed') }}</span>
            <button type="button" class="fi-link" x-on:click="save()">
                {{ __('filament/record-page.inline_edit.retry') }}
            </button>
        </div>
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
