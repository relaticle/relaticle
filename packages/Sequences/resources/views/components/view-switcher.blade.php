@php
    $views = ['cards' => ['info', 'lucide-layout-grid'], 'table' => ['success', 'lucide-table-2']];
    $active = isset($views[$display]) ? $display : 'cards';
    [$tone, $icon] = $views[$active];
@endphp

<x-filament::dropdown placement="bottom-start" width="w-56" shift size class="fi-view-switcher" :data-sheet-title="__('filament/panel.phone.views')">
    <x-slot name="trigger">
        <x-filament::button color="gray" size="sm" class="fi-view-switcher-trigger" data-sequence-views
            :aria-label="__('filament/panel.tables.views.switch', ['name' => __('sequences::sequences.'.$active)])">
            <span class="fi-view-tile fi-view-tile-{{ $tone }}"><x-filament::icon :icon="$icon" /></span>
            <span class="fi-view-switcher-label max-sm:hidden!">{{ __('sequences::sequences.'.$active) }}</span>
            <x-filament::icon icon="lucide-chevron-down" class="fi-view-switcher-chevron" />
        </x-filament::button>
    </x-slot>
    <div class="fi-dropdown-list" data-sequence-views-panel>
        @foreach ($views as $view => [$tone, $icon])
            <x-filament::dropdown.list.item data-display="{{ $view }}" wire:click="$set('display', '{{ $view }}')" :aria-current="$view === $active ? 'true' : null">
                @include('filament.app.view-switcher-entry', ['entry' => ['tone' => $tone, 'icon' => $icon, 'label' => __('sequences::sequences.'.$view), 'active' => $view === $active]])
            </x-filament::dropdown.list.item>
        @endforeach
    </div>
</x-filament::dropdown>
