@props(['property', 'label', 'icon', 'choices', 'chosen' => '', 'add' => 'lucide-plus'])

@php
    $isSet = filled($chosen);
    $value = collect($choices)->firstWhere('key', (string) $chosen)['label'] ?? '';
    $name = $isSet ? "$label: $value" : $label;
@endphp

<div @class(['min-w-0', 'fi-filter-chip max-w-full' => $isSet]) x-on:click="filter = '{{ $property }}'"
    @if ($isSet) role="group" aria-label="{{ $name }}" data-active-filter="{{ $chosen }}" @endif>
    @if ($isSet)
        <span class="fi-filter-seg fi-filter-field shrink-0"><x-filament::icon :icon="$icon" /> {{ $label }}</span>
        <span class="fi-filter-seg fi-filter-cond shrink-0">{{ __('sequences::sequences.is') }}</span>
    @endif
    <x-filament::dropdown placement="bottom-start" width="w-56" shift size class="min-w-0" :data-sheet-title="$label" wire:key="{{ $property }}-filter">
        <x-slot name="trigger" class="h-full min-w-0">
            <button type="button" data-{{ $property }}-filter aria-label="{{ $name }}" title="{{ $name }}"
                @class(['fi-filter-ghost' => ! $isSet, 'fi-filter-seg fi-filter-val h-full max-w-full!' => $isSet])>
                @if ($isSet)
                    <span>{{ $value }}</span>
                @else
                    <x-filament::icon :icon="$add" /> {{ $label }}
                @endif
            </button>
        </x-slot>
        <div class="fi-dropdown-list" data-{{ $property }}-panel>
            @foreach ($choices as $choice)
                @php($selected = (string) $chosen === $choice['key'])
                <x-filament::dropdown.list.item {{ $attributes->merge(['data-'.$property.'-choice' => $choice['key']]) }} wire:click="$set('{{ $property }}', '{{ $choice['key'] }}')" :aria-current="$selected ? 'true' : null">
                    <span class="flex items-center gap-2" title="{{ $choice['label'] }}">
                        <span class="me-auto min-w-0 truncate">{{ $choice['label'] }}</span>
                        @isset($choice['count'])
                            <span class="shrink-0 text-gray-500 tabular-nums dark:text-gray-400">{{ $choice['count'] }}</span>
                        @endisset
                    </span>
                    @if ($selected)
                        <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                    @endif
                </x-filament::dropdown.list.item>
            @endforeach
        </div>
    </x-filament::dropdown>
    @if ($isSet)
        <button type="button" data-clear-{{ $property }} class="fi-filter-seg fi-filter-more shrink-0" wire:click="$set('{{ $property }}', '')" aria-label="{{ __('filament/panel.tables.filters.remove') }}: {{ $label }}">
            <x-filament::icon icon="lucide-x" />
        </button>
    @endif
</div>
