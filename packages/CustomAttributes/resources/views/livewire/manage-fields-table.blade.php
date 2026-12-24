@php
    $columns = 'grid-cols-[2rem_minmax(0,1fr)_minmax(0,8rem)_2.5rem] xl:grid-cols-[2.5rem_minmax(10rem,1fr)_minmax(7.5rem,10rem)_minmax(6rem,9rem)_minmax(7.5rem,12rem)_3rem]';
@endphp

<div class="space-y-4">
    {{-- Header with search and create button --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex-1 max-w-sm">
            <x-filament::input.wrapper prefix-icon="lucide-search">
                <x-filament::input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        aria-label="{{ __('custom-attributes::custom-attributes.field.form.search_label') }}"
                        placeholder="{{ __('custom-attributes::custom-attributes.field.form.search_placeholder') }}"
                />
            </x-filament::input.wrapper>
        </div>

        {{ $this->createFieldAction() }}
    </div>

    {{-- Fields Table --}}
    <div class="fi-ta fi-attribute-list rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-hidden">
        <div>
            <div>
                {{-- Table Header --}}
                <div class="fi-attribute-head grid {{ $columns }} border-b border-gray-200 dark:border-white/10">
                    <div></div>
                    <div class="flex items-center gap-2 px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                        <x-filament::icon icon="lucide-tag" class="h-4 w-4 text-gray-400 shrink-0"/>
                        <span class="truncate">{{ __('custom-attributes::custom-attributes.field.form.name') }}</span>
                    </div>
                    <div class="flex items-center gap-2 px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                        <x-filament::icon icon="lucide-layers" class="h-4 w-4 text-gray-400 shrink-0"/>
                        <span class="truncate">{{ __('custom-attributes::custom-attributes.field.form.type') }}</span>
                    </div>
                    <div class="flex items-center gap-2 px-3 py-2 max-xl:hidden text-sm font-medium text-gray-700 dark:text-gray-200">
                        <x-filament::icon icon="lucide-lock" class="h-4 w-4 text-gray-400 shrink-0"/>
                        <span class="truncate">{{ __('custom-attributes::custom-attributes.common.constraints') }}</span>
                    </div>
                    <div class="flex items-center gap-2 px-3 py-2 max-xl:hidden text-sm font-medium text-gray-700 dark:text-gray-200">
                        <x-filament::icon icon="lucide-sliders-horizontal"
                                          class="h-4 w-4 text-gray-400 shrink-0"/>
                        <span class="truncate">{{ __('custom-attributes::custom-attributes.common.properties') }}</span>
                    </div>
                    <div></div>
                </div>

                {{-- Active Fields --}}
                <div
                        x-sortable
                        wire:end.stop="updateFieldsOrder($event.target.sortable.toArray())"
                        data-sortable-animation-duration="300"
                        class="divide-y divide-gray-200 dark:divide-white/10"
                >
                    @foreach($this->activeFields as $field)
                        @php($badges = \Relaticle\CustomAttributes\CustomAttributes::badges($field))
                        <div
                                x-sortable-item="{{ $field->getKey() }}"
                                wire:key="field-{{ $field->getKey() }}"
                                class="fi-ta-row grid {{ $columns }} items-center min-h-[50px] hover:bg-gray-50 dark:hover:bg-white/5 transition duration-75"
                        >
                            {{-- Drag Handle --}}
                            <div class="flex items-center justify-center py-3">
                                <button
                                        type="button"
                                        x-sortable-handle
                                        aria-label="{{ __('custom-attributes::custom-attributes.field.actions.reorder', ['name' => $field->name]) }}"
                                        class="cursor-grab active:cursor-grabbing text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors">
                                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <circle cx="7" cy="5" r="1.5"/>
                                        <circle cx="13" cy="5" r="1.5"/>
                                        <circle cx="7" cy="10" r="1.5"/>
                                        <circle cx="13" cy="10" r="1.5"/>
                                        <circle cx="7" cy="15" r="1.5"/>
                                        <circle cx="13" cy="15" r="1.5"/>
                                    </svg>
                                </button>
                            </div>

                            {{-- Name --}}
                            <div class="flex items-center gap-x-2 gap-y-1 px-3 py-3 text-sm text-gray-950 dark:text-white min-w-0 max-xl:flex-wrap">
                                <span class="flex min-w-0 items-center gap-2">
                                    @if($field->typeData?->icon)
                                        <x-filament::icon :icon="$field->typeData->icon"
                                                          class="h-4 w-4 text-gray-400 shrink-0"/>
                                    @endif
                                    <span class="truncate">{{ $field->name }}</span>
                                </span>
                                @if($field->system_defined)
                                    <span class="xl:hidden shrink-0 rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400">{{ __('custom-attributes::custom-attributes.common.system') }}</span>
                                @endif
                                @foreach($badges as $badge)
                                    <span data-attribute-badge class="xl:hidden shrink-0 rounded-md bg-(--enriched) px-2 py-1 text-xs font-medium text-primary-700 dark:text-primary-300">{{ $badge }}</span>
                                @endforeach
                            </div>

                            {{-- Type --}}
                            <div class="px-3 py-3 text-sm text-gray-600 dark:text-gray-400 truncate max-xl:whitespace-normal">
                                {{ $field->typeData?->label }}@if($field->settings?->unique_per_entity_type)<span class="xl:hidden"> · {{ __('custom-attributes::custom-attributes.common.unique') }}</span>@endif
                            </div>

                            {{-- Constraints --}}
                            <div class="max-xl:hidden px-3 py-3 text-sm text-gray-600 dark:text-gray-400 truncate">
                                @if($field->settings?->unique_per_entity_type)
                                    {{ __('custom-attributes::custom-attributes.common.unique') }}
                                @endif
                            </div>

                            {{-- Properties --}}
                            <div class="max-xl:hidden px-3 py-3 flex flex-wrap items-center gap-1.5 min-h-[28px]">
                                @if($field->system_defined)
                                    <span class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400 whitespace-nowrap">
                                        <x-filament::icon icon="lucide-settings" class="h-3 w-3 shrink-0"/>
                                        {{ __('custom-attributes::custom-attributes.common.system') }}
                                    </span>
                                @endif
                                @foreach($badges as $badge)
                                    <span data-attribute-badge class="inline-flex items-center gap-1 rounded-md bg-(--enriched) px-2 py-1 text-xs font-medium text-primary-700 dark:text-primary-300 whitespace-nowrap">
                                        {{ $badge }}
                                    </span>
                                @endforeach
                            </div>

                            {{-- Actions --}}
                            <div class="flex items-center justify-center py-3">
                                <x-filament-actions::group
                                        :actions="array_filter([
                                            ...\Relaticle\CustomAttributes\CustomAttributes::locked($field) ? [
                                                ($this->copyFieldIdAction)(['fieldId' => $field->getKey()]),
                                                ($this->copyFieldCodeAction)(['fieldId' => $field->getKey()]),
                                            ] : [
                                                ($this->editFieldAction)(['fieldId' => $field->getKey()]),
                                                !$field->isSystemDefined() ? ($this->deactivateFieldAction)(['fieldId' => $field->getKey()]) : null,
                                            ],
                                            blank($search) && ! $loop->first ? ($this->moveFieldUpAction)(['fieldId' => $field->getKey()]) : null,
                                            blank($search) && ! $loop->last ? ($this->moveFieldDownAction)(['fieldId' => $field->getKey()]) : null,
                                        ])"
                                        dropdown-placement="bottom-end"
                                />
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Inactive Section (Collapsible inside table) --}}
                @if($this->inactiveFields->count())
                    <div
                            x-data="{ open: {{ filled($search) ? 'true' : 'false' }} }"
                            x-init="$watch('$wire.search', value => open = value.length > 0)"
                            class="border-t border-gray-200 dark:border-white/10">
                        {{-- Inactive Header Row --}}
                        <button
                                type="button"
                                x-on:click="open = !open"
                                x-bind:aria-expanded="open ? 'true' : 'false'"
                                class="w-full grid grid-cols-[2rem_1fr] xl:grid-cols-[2.5rem_1fr] items-center hover:bg-gray-50 dark:hover:bg-white/5 transition duration-75 text-left"
                        >
                            <div class="flex items-center justify-center py-3">
                                <x-filament::icon
                                        icon="lucide-chevron-up"
                                        class="h-4 w-4 text-gray-400 transition-transform duration-200"
                                        x-bind:class="{ 'rotate-180': !open }"
                                />
                            </div>
                            <div class="px-3 py-3 text-sm font-medium text-gray-500 dark:text-gray-400">
                                {{ __('custom-attributes::custom-attributes.common.inactive') }}
                                <span class="text-gray-400 dark:text-gray-500">({{ $this->inactiveFields->count() }})</span>
                            </div>
                        </button>

                        {{-- Inactive Fields --}}
                        <div x-show="open" x-collapse class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach($this->inactiveFields as $field)
                                @php($badges = \Relaticle\CustomAttributes\CustomAttributes::badges($field))
                                <div
                                        wire:key="inactive-field-{{ $field->getKey() }}"
                                        class="fi-ta-row grid {{ $columns }} items-center min-h-[50px] hover:bg-gray-50 dark:hover:bg-white/5 transition duration-75"
                                >
                                    {{-- Empty (no drag handle) --}}
                                    <div></div>

                                    {{-- Name --}}
                                    <div class="flex items-center gap-x-2 gap-y-1 px-3 py-3 text-sm text-gray-950 dark:text-white opacity-60 min-w-0 max-xl:flex-wrap">
                                        <span class="flex min-w-0 items-center gap-2">
                                            @if($field->typeData?->icon)
                                                <x-filament::icon :icon="$field->typeData->icon"
                                                                  class="h-4 w-4 text-gray-400 shrink-0"/>
                                            @endif
                                            <span class="truncate">{{ $field->name }}</span>
                                        </span>
                                        @if($field->system_defined)
                                            <span class="xl:hidden shrink-0 rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400">{{ __('custom-attributes::custom-attributes.common.system') }}</span>
                                        @endif
                                        @foreach($badges as $badge)
                                            <span data-attribute-badge class="xl:hidden shrink-0 rounded-md bg-(--enriched) px-2 py-1 text-xs font-medium text-primary-700 dark:text-primary-300">{{ $badge }}</span>
                                        @endforeach
                                    </div>

                                    {{-- Type --}}
                                    <div class="px-3 py-3 text-sm text-gray-600 dark:text-gray-400 opacity-60 truncate max-xl:whitespace-normal">
                                        {{ $field->typeData?->label }}@if($field->settings?->unique_per_entity_type)<span class="xl:hidden"> · {{ __('custom-attributes::custom-attributes.common.unique') }}</span>@endif
                                    </div>

                                    {{-- Constraints --}}
                                    <div class="max-xl:hidden px-3 py-3 text-sm text-gray-600 dark:text-gray-400 opacity-60 truncate">
                                        @if($field->settings?->unique_per_entity_type)
                                            {{ __('custom-attributes::custom-attributes.common.unique') }}
                                        @endif
                                    </div>

                                    {{-- Properties --}}
                                    <div class="max-xl:hidden px-3 py-3 flex flex-wrap items-center gap-1.5 min-h-[28px] opacity-60">
                                        @if($field->system_defined)
                                            <span class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400 whitespace-nowrap">
                                                <x-filament::icon icon="lucide-settings"
                                                                  class="h-3 w-3 shrink-0"/>
                                                {{ __('custom-attributes::custom-attributes.common.system') }}
                                            </span>
                                        @endif
                                        @foreach($badges as $badge)
                                            <span data-attribute-badge class="inline-flex items-center gap-1 rounded-md bg-(--enriched) px-2 py-1 text-xs font-medium text-primary-700 dark:text-primary-300 whitespace-nowrap">
                                                {{ $badge }}
                                            </span>
                                        @endforeach
                                    </div>

                                    {{-- Actions (no opacity) --}}
                                    <div class="flex items-center justify-center py-3">
                                        <x-filament-actions::group
                                                :actions="array_filter(\Relaticle\CustomAttributes\CustomAttributes::locked($field) ? [
                                                    ($this->copyFieldIdAction)(['fieldId' => $field->getKey()]),
                                                    ($this->copyFieldCodeAction)(['fieldId' => $field->getKey()]),
                                                    ($this->activateFieldAction)(['fieldId' => $field->getKey()]),
                                                ] : [
                                                    ($this->editFieldAction)(['fieldId' => $field->getKey()]),
                                                    ($this->activateFieldAction)(['fieldId' => $field->getKey()]),
                                                    !$field->isSystemDefined() ? ($this->deleteFieldAction)(['fieldId' => $field->getKey()]) : null,
                                                ])"
                                                dropdown-placement="bottom-end"
                                        />
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Empty State --}}
        @if($this->activeFields->count() === 0 && $this->inactiveFields->count() === 0)
            <div class="px-6 py-12">
                <div class="mx-auto grid max-w-md justify-items-center text-center">
                    <div class="mb-4 rounded-full bg-gray-100 p-3 dark:bg-gray-800">
                        @if($search)
                            <x-filament::icon
                                    icon="lucide-search"
                                    class="h-6 w-6 text-gray-400 dark:text-gray-500"
                            />
                        @else
                            <x-filament::icon
                                    icon="lucide-square-plus"
                                    class="h-6 w-6 text-gray-400 dark:text-gray-500"
                            />
                        @endif
                    </div>
                    <h4 class="text-base font-semibold text-gray-950 dark:text-white">
                        @if($search)
                            {{ __('custom-attributes::custom-attributes.empty_states.search_no_results.heading') }}
                        @else
                            {{ __('custom-attributes::custom-attributes.empty_states.fields_no_sections.heading') }}
                        @endif
                    </h4>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        @if($search)
                            {{ __('custom-attributes::custom-attributes.empty_states.search_no_results.description') }}
                        @else
                            {{ __('custom-attributes::custom-attributes.empty_states.fields_no_sections.description') }}
                        @endif
                    </p>
                </div>
            </div>
        @endif
    </div>

    <x-filament-actions::modals/>
</div>
