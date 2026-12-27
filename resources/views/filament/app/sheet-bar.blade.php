{{-- The top of a bottom sheet on a phone: a handle to drag, its name, and a button that closes. A dropdown takes
     its name from data-sheet-title, or from the button that opened it, once it opens: a wide screen never needs one. `$heading` is an Alpine expression, for a sheet whose name changes. --}}
<div class="fi-sheet-bar">
    <span aria-hidden="true" class="fi-sheet-handle"></span>
    @isset($backWhen)
        <button type="button" x-show="{{ $backWhen }}" x-on:click="back()" aria-label="{{ __('filament/panel.tables.views.back') }}" class="fi-phone-bar-btn fi-sheet-back">
            <x-filament::icon icon="lucide-chevron-left" />
        </button>
    @endisset
    @if (filled($title ?? null))
        <span class="fi-sheet-title">{{ $title }}</span>
    @else
        <span class="fi-sheet-title" x-text="{{ $heading ?? "\$el.textContent || (isOpen ? \$root.dataset.sheetTitle || ((trigger) => trigger?.ariaLabel || trigger?.textContent.trim())(\$root.querySelector('.fi-dropdown-trigger :is(button, a, .ff-column-title)')) : '')" }}"></span>
    @endif
    <button type="button" x-on:click="close()" aria-label="{{ __('Close') }}" class="fi-phone-bar-btn">
        <x-filament::icon icon="lucide-x" />
    </button>
</div>
