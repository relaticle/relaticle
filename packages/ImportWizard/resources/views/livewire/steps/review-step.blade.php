@php
    use Illuminate\Support\Number;
    use Relaticle\ImportWizard\Enums\DateFormat;
    use Relaticle\ImportWizard\Enums\NumberFormat;
    use Relaticle\ImportWizard\Enums\ReviewFilter;
    use Relaticle\ImportWizard\Enums\SortField;
    use Relaticle\ImportWizard\Enums\SortDirection;
    use Relaticle\ImportWizard\Support\Validation\ValidationError;
@endphp
<div
    class="flex flex-col h-full md:overflow-hidden"
    x-data="{
        timer: null,
        startPolling() {
            if (!this.timer) {
                this.timer = setInterval(() => $wire.checkProgress(), 2000);
            }
        },
        stopPolling() {
            if (this.timer) { clearInterval(this.timer); this.timer = null; }
        },
        destroy() {
            this.stopPolling();
        }
    }"
    x-init="
        if (@js(count($batchIds) > 0)) { startPolling(); }
        $wire.on('validation-started', () => startPolling());
        $wire.on('polling-complete', () => stopPolling());
    "
>
    @if ($failedColumns !== [])
        <div role="alert" class="mb-4 flex items-center justify-between gap-4 rounded-xl bg-danger-50 p-4 text-sm text-danger-700 dark:bg-danger-950/50 dark:text-danger-300">
            <span>{{ isset($failedColumns['__reentry']) ? __('import-wizard-new::store.busy') : __('Validation failed. Retry before continuing.') }}</span>
            <x-filament::button wire:click="retryFailedValidation" color="danger" size="sm">
                {{ __('Retry validation') }}
            </x-filament::button>
        </div>
    @endif

    {{-- Main Content --}}
    <div class="flex-1 flex flex-col md:flex-row gap-4 md:overflow-hidden min-h-[12rem]">
        {{-- Column List (Left Panel) --}}
        <div
            class="fi-import-columns md:w-56 md:shrink-0 max-md:max-h-48 border border-gray-200 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-900 flex flex-col overflow-hidden">
            <div
                class="px-3 py-2 text-[11px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50 border-b border-gray-200 dark:border-gray-700 rounded-t-xl shrink-0">
                {{ __('Mapped Columns') }}
            </div>

            <div class="flex-1 overflow-y-auto">
                @foreach ($this->columns as $column)
                    @php $isSelected = $selectedColumn->source === $column->source @endphp
                    <button
                        wire:key="col-{{ md5($column->source) }}"
                        wire:click="selectColumn({{ Js::from($column->source) }})"
                        @class([
                            'fi-import-column w-full px-3 py-2.5 text-left border-b border-gray-100 dark:border-gray-800 last:border-b-0 transition-colors data-[loading]:opacity-50',
                            'fi-active bg-primary-50 dark:bg-primary-950/30' => $isSelected,
                            'fi-import-column-problem' => $this->columnErrorStatuses[$column->source] ?? false,
                            'hover:bg-gray-50 dark:hover:bg-gray-800/50' => !$isSelected,
                        ])
                    >
                        <div class="flex gap-2 items-start">
                            <div @class([
                                'w-5 h-5 mt-0.5 rounded flex items-center justify-center shrink-0',
                                'bg-primary-100 dark:bg-primary-900/50' => $isSelected,
                                'bg-gray-100 dark:bg-gray-800' => !$isSelected,
                            ])>
                                <x-filament::icon
                                    :icon="$column->getIcon()"
                                    @class([
                                        'w-3 h-3',
                                        'text-primary-500 dark:text-primary-400' => $isSelected,
                                        'text-gray-500 dark:text-gray-400' => !$isSelected,
                                    ])
                                />
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span @class([
                                        'text-sm font-medium truncate',
                                        'text-primary-700 dark:text-primary-300' => $isSelected,
                                        'text-gray-900 dark:text-white' => !$isSelected,
                                    ])>{{ $column->getLabel() }}</span>
                                    @if ($column->getMatcher())
                                        <span class="text-gray-400 dark:text-gray-500">·</span>
                                        <span class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ $column->getMatcher()->label }}</span>
                                    @endif
                                </div>
                                <span class="text-[11px] text-gray-500 dark:text-gray-400 truncate block">{{ $column->source }}</span>
                            </div>
                            @if ($this->columnErrorStatuses[$column->source] ?? false)
                                <span class="w-1.5 h-1.5 mt-2 rounded-full bg-amber-400 shrink-0"></span>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Values Panel (Right Panel) --}}
        <div
            class="fi-import-panel flex-1 border border-gray-200 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-900 flex flex-col overflow-hidden">
            {{-- Header (always visible) --}}
            <div
                class="px-3 py-2 bg-gray-50 dark:bg-gray-800/50 border-b border-gray-200 dark:border-gray-700 rounded-t-xl shrink-0">
                <div class="flex items-start justify-between gap-2 max-sm:flex-col max-sm:[&>.relative]:w-full">
                    <div>
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white">{{ $selectedColumn->source }}</h3>
                        <p class="text-[10px] text-gray-500 dark:text-gray-400">
                            {{ __('Mapped to') }} <span class="font-medium">{{ $selectedColumn->getLabel() }}</span>
                            @if (!$this->isSelectedColumnValidating)
                                · {{ trans_choice(':count unique value|:count unique values', $this->selectedColumnRows->total(), ['count' => Number::format($this->selectedColumnRows->total())]) }}
                            @endif
                        </p>
                    </div>

                    @if (!$this->isSelectedColumnValidating)
                        @if ($this->selectedColumn->getType()->isDateOrDateTime())
                            <div class="flex flex-col items-end gap-1">
                                <x-import-wizard-new::select-menu
                                    wire:key="date-format-{{ $this->selectedColumn->getType()->value }}"
                                    :options="DateFormat::toOptions($this->selectedColumn->getType()->isTimestamp())"
                                    :searchable="false"
                                    :inline-label="$this->selectedColumn->getType()->isTimestamp() ? __('Timestamp format:') : __('Date format:')"
                                    icon="lucide-settings"
                                    :value="$this->selectedColumn->dateFormat ?? DateFormat::ISO"
                                    @input="$wire.setColumnFormat('date', $event.detail)"
                                />
                                @if ($this->selectedColumn->getType()->isTimestamp())
                                    <p class="text-[10px] text-gray-500 dark:text-gray-400">
                                        {{ __('import-wizard-new::preview.timestamp_timezone', ['timezone' => $this->importerTimezone]) }}
                                    </p>
                                @endif
                            </div>
                        @endif

                        @if ($this->selectedColumn->getType()->isFloat())
                            <x-import-wizard-new::select-menu
                                :options="NumberFormat::toOptions()"
                                :searchable="false"
                                :inline-label="__('Decimal separator:')"
                                icon="lucide-settings"
                                :value="$this->selectedColumn->numberFormat ?? NumberFormat::POINT"
                                @input="$wire.setColumnFormat('number', $event.detail)"
                            />
                        @endif
                    @endif
                </div>
            </div>

            @if ($this->isSelectedColumnValidating)
                {{-- Loading State with Fake Progress Animation --}}
                <div
                    x-data="{
                        progress: 5,
                        interval: null,
                        init() {
                            this.interval = setInterval(() => {
                                if (this.progress < 90) {
                                    this.progress += Math.random() * 8;
                                    if (this.progress > 90) this.progress = 90;
                                }
                            }, 200);
                            $wire.on('validation-complete', () => {
                                clearInterval(this.interval);
                                this.progress = 100;
                            });
                        },
                        destroy() {
                            if (this.interval) { clearInterval(this.interval); }
                        }
                    }"
                    class="flex-1 flex items-center justify-center"
                >
                    <div class="flex flex-col items-center text-center max-w-sm">
                        <x-filament::icon icon="lucide-refresh-cw" class="h-12 w-12 text-primary-500 animate-spin" />
                        <p class="mt-6 text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Processing column values...') }}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Validating and preparing data for review') }}</p>

                        {{-- Fake Progress Bar --}}
                        <div class="w-full mt-6">
                            <div class="flex items-center justify-between text-xs mb-2">
                                <span class="font-medium text-gray-900 dark:text-white" x-text="Math.round(progress) + '%'"></span>
                                <span class="text-gray-500 dark:text-gray-400">{{ __('complete') }}</span>
                            </div>
                            <div class="w-full h-1.5 bg-gray-200 dark:bg-gray-700 rounded-full overflow-hidden">
                                <div
                                    class="h-full bg-primary-500 rounded-full transition-all duration-200"
                                    :style="`width: ${progress}%`"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                {{-- Filters --}}
                <div class="fi-import-filters px-3 py-2 border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <div class="flex items-center justify-between gap-3 max-md:flex-wrap">
                        <div class="flex gap-1 text-xs">
                            @foreach (ReviewFilter::cases() as $filterCase)
                                <button
                                    wire:key="filter-{{ $filterCase->value }}"
                                    wire:click="setFilter('{{ $filterCase->value }}')"
                                    class="flex items-center gap-1 px-2 py-1 rounded transition-colors data-[loading]:opacity-50 {{ $filter === $filterCase
                                            ? 'bg-primary-100 dark:bg-primary-900/50 text-primary-700 dark:text-primary-300'
                                            : 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800' }}"
                                >
                                    @if($icon = $filterCase->getIcon())
                                        <x-filament::icon :icon="$icon" class="w-3 h-3"/>
                                    @endif
                                    {{ $filterCase->getLabel() }} ({{ $this->filterCounts[$filterCase->value] ?? 0 }})
                                </button>
                            @endforeach
                        </div>

                        <div class="flex items-center gap-2">
                            {{-- Search --}}
                            <div class="relative">
                                <x-filament::icon
                                    icon="lucide-search"
                                    class="absolute left-2 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"
                                />
                                <input
                                    type="text"
                                    wire:model.live.debounce.300ms="search"
                                    placeholder="{{ __('Search...') }}"
                                    class="{{ $search !== '' ? 'w-48' : 'w-32' }} pl-7 pr-2 py-1 text-xs rounded border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500 focus:w-48 transition-all"
                                />
                            </div>

                            {{-- Sort Dropdown --}}
                            <div x-data="{ open: false, close() { this.open = false } }" data-picker class="relative">
                                <button
                                    @click="open = !open"
                                    @click.outside="open = false"
                                    :aria-expanded="open"
                                    class="flex items-center gap-1.5 px-2 py-1 text-xs rounded border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                                >
                                    <x-filament::icon :icon="$sortDirection->getIcon()" class="w-4 h-4"/>
                                    <span>{{ $sortField->getLabel() }}</span>
                                    <x-filament::icon icon="lucide-chevron-down" class="w-3 h-3"/>
                                </button>

                                <div
                                    x-show="open"
                                    data-sheet="close"
                                    data-sheet-title="{{ __('import-wizard-new::actions.sort') }}"
                                    :data-open="open"
                                    x-transition:enter="transition ease-out duration-100"
                                    x-transition:enter-start="opacity-0 scale-95"
                                    x-transition:enter-end="opacity-100 scale-100"
                                    x-transition:leave="transition ease-in duration-75"
                                    x-transition:leave-start="opacity-100 scale-100"
                                    x-transition:leave-end="opacity-0 scale-95"
                                    class="absolute right-0 mt-1 w-44 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg z-10"
                                >
                                    <div class="p-1 border-b border-gray-100 dark:border-gray-700">
                                        @foreach(SortField::cases() as $field)
                                            <button
                                                wire:click="setSortField('{{ $field->value }}')"
                                                @class([
                                                    'w-full flex items-center justify-between px-3 py-1.5 text-sm rounded hover:bg-gray-100 dark:hover:bg-gray-700',
                                                    'text-primary-600 dark:text-primary-400' => $sortField === $field,
                                                    'text-gray-700 dark:text-gray-300' => $sortField !== $field,
                                                ])
                                            >
                                                <span class="flex items-center gap-2">
                                                    <x-filament::icon :icon="$field->getIcon()" class="w-4 h-4"/>
                                                    {{ $field->getLabel() }}
                                                </span>
                                                @if($sortField === $field)
                                                    <x-filament::icon icon="lucide-check" class="w-4 h-4"/>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>

                                    <div class="p-1">
                                        @foreach(SortDirection::cases() as $direction)
                                            <button
                                                wire:click="setSortDirection('{{ $direction->value }}')"
                                                @class([
                                                    'w-full flex items-center justify-between px-3 py-1.5 text-sm rounded hover:bg-gray-100 dark:hover:bg-gray-700',
                                                    'text-primary-600 dark:text-primary-400' => $sortDirection === $direction,
                                                    'text-gray-700 dark:text-gray-300' => $sortDirection !== $direction,
                                                ])
                                            >
                                                <span class="flex items-center gap-2">
                                                    <x-filament::icon :icon="$direction->getIcon()" class="w-4 h-4"/>
                                                    {{ $direction->getLabel() }}
                                                </span>
                                                @if($sortDirection === $direction)
                                                    <x-filament::icon icon="lucide-check" class="w-4 h-4"/>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Table Header --}}
                <div
                    class="max-sm:hidden flex items-center px-3 py-1.5 text-[10px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/30 shrink-0">
                    <div class="w-1/2">{{ __('Raw Data') }}</div>
                    <div class="w-6 text-center">
                        <x-filament::icon icon="lucide-arrow-right" class="w-3 h-3 mx-auto"/>
                    </div>
                    <div class="flex-1">{{ __('Mapped Value') }}</div>
                </div>

                {{-- Values List --}}
                <div class="flex-1 overflow-y-auto">
                    @forelse ($this->selectedColumnRows as $index => $valueData)
                        @php
                            $rawValue = $valueData->raw_value ?? '';
                            $hasCorrection = $valueData->correction !== null;
                            $mappedValue = $hasCorrection ? $valueData->correction : $rawValue;
                            $isRawBlank = blank($rawValue);
                            $isSkipped = (bool) ($valueData->is_skipped ?? false);
                            $count = (int) $valueData->count;
                            $inlineError = $isSkipped
                                ? null
                                : ValidationError::fromStorageFormat($valueData->validation_error)?->getMessage();
                        @endphp

                        <div
                            wire:key="val-{{ $rowRevision }}-{{ $index }}-{{ crc32((string) $rawValue) }}"
                            class="fi-import-value flex items-start px-3 py-2 border-b border-gray-100 dark:border-gray-800 last:border-b-0"
                        >
                            {{-- Raw Data + Row Count --}}
                            <div class="w-1/2 min-w-0 pr-2 py-1 flex items-center gap-2">
                                <span
                                    @class([
                                        'text-sm truncate',
                                        'text-gray-400 dark:text-gray-500 italic' => $isRawBlank,
                                        'text-gray-900 dark:text-white' => !$isRawBlank,
                                    ])
                                    title="{{ $rawValue }}">
                                    {{ $isRawBlank ? __('(blank)') : Str::limit($rawValue, 35) }}
                                </span>
                                <span class="text-xs text-gray-400 dark:text-gray-500 shrink-0">
                                    {{ trans_choice(':count row|:count rows', $count) }}
                                </span>
                            </div>

                            {{-- Arrow --}}
                            <div class="max-sm:hidden w-6 py-2 text-center">
                                <x-filament::icon icon="lucide-arrow-right" class="w-3 h-3 text-gray-400 mx-auto"/>
                            </div>

                            {{-- Mapped Value + Actions --}}
                            <div class="flex-1 min-w-0 flex flex-col gap-1">
                                <div class="flex items-center gap-2">
                                    @if ($isSkipped)
                                        @include('import-wizard-new::livewire.steps.partials.value-row-skipped', compact('rawValue', 'selectedColumn'))
                                    @elseif ($isRawBlank)
                                        <span class="text-sm text-gray-400 dark:text-gray-500 italic py-1">{{ __('(blank)') }}</span>
                                    @elseif ($this->selectedColumn->getType()->isDateOrDateTime())
                                        @include('import-wizard-new::livewire.steps.partials.value-row-date', compact('rawValue', 'mappedValue', 'hasCorrection', 'selectedColumn', 'valueData'))
                                    @elseif ($this->selectedColumn->getType()->isFloat())
                                        @include('import-wizard-new::livewire.steps.partials.value-row-number', compact('rawValue', 'mappedValue', 'hasCorrection', 'selectedColumn', 'valueData'))
                                    @elseif ($this->selectedColumn->isMultiChoicePredefined())
                                        @include('import-wizard-new::livewire.steps.partials.value-row-choice', compact('rawValue', 'mappedValue', 'hasCorrection', 'selectedColumn', 'valueData'))
                                    @elseif ($this->selectedColumn->isMultiChoiceArbitrary())
                                        @include('import-wizard-new::livewire.steps.partials.value-row-multi-value', compact('rawValue', 'mappedValue', 'hasCorrection', 'selectedColumn', 'valueData'))
                                    @else
                                        @include('import-wizard-new::livewire.steps.partials.value-row-text', compact('rawValue', 'mappedValue', 'hasCorrection', 'selectedColumn', 'valueData'))
                                    @endif
                                </div>

                                @if (filled($inlineError))
                                    <p class="text-xs text-warning-700 dark:text-warning-400 leading-snug">
                                        {{ $inlineError }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center justify-center py-8 text-sm text-gray-500 dark:text-gray-400">
                            @if ($search !== '' && $filter !== ReviewFilter::All)
                                <x-filament::icon icon="lucide-search" class="w-8 h-8 mb-2 text-gray-300 dark:text-gray-600"/>
                                <span>{{ __('No values match your search and filter') }}</span>
                            @elseif ($search !== '')
                                <x-filament::icon icon="lucide-search" class="w-8 h-8 mb-2 text-gray-300 dark:text-gray-600"/>
                                <span>{{ __('No values match ":search"', ['search' => $search]) }}</span>
                            @elseif ($filter !== ReviewFilter::All)
                                <x-filament::icon icon="lucide-funnel" class="w-8 h-8 mb-2 text-gray-300 dark:text-gray-600"/>
                                <span>{{ __('No :filter values', ['filter' => $filter->getLabel()]) }}</span>
                            @else
                                {{ __('No values to display') }}
                            @endif

                            @if ($search !== '' || $filter !== ReviewFilter::All)
                                <button
                                    wire:click="clearFilters"
                                    class="mt-2 text-xs text-primary-600 dark:text-primary-400 hover:underline"
                                >
                                    {{ __('Clear filters') }}
                                </button>
                            @endif
                        </div>
                    @endforelse
                </div>

                {{-- Pagination --}}
                @if ($this->selectedColumnRows->lastPage() > 1)
                    <div
                        class="fi-import-pages px-3 py-2 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 shrink-0 flex items-center justify-between">
                        <button
                            wire:click="previousPage"
                            @disabled($this->selectedColumnRows->onFirstPage())
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {{ __('Previous') }}
                        </button>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __(':from–:to of :total', ['from' => Number::format($this->selectedColumnRows->firstItem()), 'to' => Number::format($this->selectedColumnRows->lastItem()), 'total' => Number::format($this->selectedColumnRows->total())]) }}
                        </span>
                        <button
                            wire:click="nextPage"
                            @disabled(!$this->selectedColumnRows->hasMorePages())
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {{ __('Next') }}
                        </button>
                    </div>
                @endif
            @endif
        </div>
    </div>

    {{-- Navigation --}}
    <div class="fi-import-nav shrink-0 flex justify-end gap-3 pt-4 mt-6 border-t border-gray-200 dark:border-gray-700 pb-1">
        <x-filament::button color="gray" wire:click="$parent.goBack()">
            {{ __('Back') }}
        </x-filament::button>
        <x-filament::button
            wire:click="continueToPreview"
            :disabled="$this->isValidating || $failedColumns !== []"
        >
            {{ __('Continue') }}
        </x-filament::button>
    </div>
</div>
