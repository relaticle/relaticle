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
