@props(['icon'])

<div class="fi-record-overview-empty">
    <span class="fi-record-overview-empty-icon">
        <x-filament::icon :icon="$icon" />
    </span>
    {{ $slot }}
</div>
