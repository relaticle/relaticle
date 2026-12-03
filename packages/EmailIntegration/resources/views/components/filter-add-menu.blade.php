{{-- The filters a viewer can pick, other than the ones already set. Typed filters (from, to) come from the search box. --}}
@props(['chips', 'actions'])

@php
    use Relaticle\EmailIntegration\Enums\EmailFilter;

    $pickable = array_filter(
        EmailFilter::cases(),
        fn (EmailFilter $filter): bool => ! isset($chips[$filter->field()]) && (isset($actions[$filter->field()]) || $filter === EmailFilter::HasAttachment),
    );
@endphp

<x-filament::dropdown placement="bottom-start" size="sm" data-filter-add-menu>
    <x-slot name="trigger">
        <button
            type="button"
            class="fi-filter-ghost"
            aria-label="{{ __('filament/panel.tables.filters.add_label') }}"
            aria-haspopup="menu"
        >
            <x-filament::icon icon="lucide-plus" />
            @if ($chips === [])
                <span>{{ __('filament/panel.tables.filters.add') }}</span>
            @endif
        </button>
    </x-slot>

    <x-filament::dropdown.list>
        @foreach ($pickable as $filter)
            <x-filament::dropdown.list.item
                :icon="$filter->icon()"
                :wire:click="$filter === EmailFilter::HasAttachment ? 'toggleAttachmentFilter' : 'mountAction(\''.Str::camel($filter->field()).'Filter\')'"
                x-on:click="close()"
                data-filter-pick="{{ $filter->field() }}"
            >
                {{ $filter->label() }}
            </x-filament::dropdown.list.item>
        @endforeach
    </x-filament::dropdown.list>
</x-filament::dropdown>
