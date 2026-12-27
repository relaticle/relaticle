{{-- The top of a field's picker on a phone. sheet-backdrop.js fills in the field's name and wires the button. --}}
<div class="fi-sheet-bar">
    <span aria-hidden="true" class="fi-sheet-handle"></span>
    <button type="button" aria-label="{{ __('filament/panel.tables.views.back') }}" class="fi-phone-bar-btn fi-sheet-back">
        <x-filament::icon icon="lucide-chevron-left" />
    </button>
    <span class="fi-sheet-title"></span>
</div>
