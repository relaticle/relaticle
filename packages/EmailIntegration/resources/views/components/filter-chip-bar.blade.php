{{-- The set filters as chips that scroll sideways on a phone. A picked chip reopens its picker; a
     typed chip goes back into the search box as text when its label is pressed. --}}
@props(['chips', 'actions', 'editable'])

@php
    use Relaticle\EmailIntegration\Enums\EmailFilter;
@endphp

<div
    role="group"
    aria-label="{{ __('filament/pages/email-inbox.filters.label') }}"
    class="fi-filter-bar-start overflow-x-auto"
    data-filter-chips
>
    @foreach (EmailFilter::cases() as $filter)
        @php
            $field = $filter->field();
            $value = $chips[$field] ?? null;
        @endphp

        @continue($value === null)

        <span class="fi-filter-chip" data-filter-chip="{{ $field }}" wire:key="filter-chip-{{ $field }}">
            @php
                $edit = match (true) {
                    isset($editable[$field]) => "editFilter('{$field}')",
                    isset($actions[$field]) => "mountAction('".Str::camel($field)."Filter')",
                    default => null,
                };
            @endphp

            @if ($edit)
                <button
                    type="button"
                    wire:click="{{ $edit }}"
                    @if (isset($editable[$field])) x-tooltip="{ content: @js(__('filament/pages/email-inbox.filters.edit', ['filter' => $filter->label()])), theme: $store.theme }" @endif
                    class="fi-filter-seg fi-filter-field"
                >
                    <x-filament::icon :icon="$filter->icon()" />
                    <span>{{ $filter->label() }}</span>
                    @unless ($filter === EmailFilter::HasAttachment)
                        <span class="fi-filter-val">{{ $value }}</span>
                    @endunless
                </button>
            @else
                <span class="fi-filter-seg fi-filter-field">
                    <x-filament::icon :icon="$filter->icon()" />
                    <span>{{ $filter === EmailFilter::HasAttachment ? $filter->label() : $filter->label().' '.$value }}</span>
                </span>
            @endif

            <button
                type="button"
                class="fi-filter-seg fi-filter-more"
                wire:click="removeFilter('{{ $field }}')"
                aria-label="{{ __('filament/pages/email-inbox.filters.remove', ['filter' => $filter->label()]) }}"
            >
                <x-filament::icon icon="lucide-x" />
            </button>
        </span>
    @endforeach

    @if (count($chips) >= 2)
        <x-filament::link tag="button" size="sm" color="gray" wire:click="clearFilters" class="shrink-0">
            {{ __('filament/pages/email-inbox.filters.clear_all') }}
        </x-filament::link>
    @endif
</div>
