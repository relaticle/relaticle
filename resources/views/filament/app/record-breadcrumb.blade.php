<a href="{{ $url }}" wire:navigate class="fi-record-breadcrumb-link">
    <x-filament::icon icon="lucide-chevron-left" class="fi-record-breadcrumb-back" />
    <x-filament::icon :icon="$icon" class="fi-record-breadcrumb-icon" />
    <span class="fi-record-breadcrumb-label">{{ $label }}</span>
</a>
<span class="fi-record-breadcrumb-separator" aria-hidden="true">/</span>
@isset($kind)
    <span class="fi-phone-record-kind" aria-hidden="true">{{ $kind }}</span>
@endisset
