@php
    $create = collect($this->getCachedHeaderActions())
        ->first(fn (\Filament\Actions\Action | \Filament\Actions\ActionGroup $action): bool => $action instanceof \Filament\Actions\Action && $action->isVisible());
    $hasFilterBar = method_exists($this, 'getFilterBarData');
@endphp

<button
    type="button"
    x-data
    data-phone-tools
    data-pop-trigger
    x-on:click="{{ $hasFilterBar ? "\$dispatch('phone-tools', \$el)" : "openPhoneSheet('.fi-header-actions-ctn .fi-dropdown', \$el)" }}"
    aria-haspopup="dialog"
    aria-label="{{ $hasFilterBar ? __('filament/panel.phone.tools') : __('filament/panel.phone.more') }}"
    class="fi-phone-bar-btn"
>
    <x-filament::icon :icon="$hasFilterBar ? 'lucide-sliders-horizontal' : 'lucide-ellipsis'" />
</button>

@if ($create)
    <button
        type="button"
        x-data
        x-on:click="$wire.mountAction(@js($create->getName()))"
        aria-label="{{ $create->getLabel() }}"
        class="fi-phone-bar-btn"
    >
        <x-filament::icon icon="lucide-plus" />
    </button>
@endif
