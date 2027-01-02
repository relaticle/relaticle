<button type="button" x-data data-open-suppressions class="fi-phone-bar-btn" aria-label="{{ __('sequences::suppressions.title') }}"
    x-on:click="$dispatch('open-modal', { id: 'sequence-suppressions' })">
    <x-filament::icon icon="lucide-mail-x" />
</button>
@if ($canCreate)
    <button type="button" x-data data-new-sequence class="fi-phone-bar-btn" aria-label="{{ __('sequences::sequences.new') }}"
        x-on:click="$el.focus(); $wire.openDraft()">
        <x-filament::icon icon="lucide-plus" />
    </button>
@endif
