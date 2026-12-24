@use('Illuminate\Support\Number')

<div
    class="flex flex-col h-full sm:overflow-hidden"
    x-data="{
        timer: null,
        matchTimer: null,
        poll() {
            return setInterval(() => $wire.checkImportProgress(), 2000);
        },
        destroy() {
            if (this.timer) { clearInterval(this.timer); this.timer = null; }
            if (this.matchTimer) { clearInterval(this.matchTimer); this.matchTimer = null; }
        }
    }"
    x-init="
        if (@js($this->isImporting)) { timer = poll(); }
        $wire.on('import-polling-start', () => { if (!timer) { timer = poll(); } });
        $wire.on('import-polling-complete', () => { clearInterval(timer); timer = null; });

        if (@js($this->matchResolutionBatchId !== null)) {
            matchTimer = setInterval(() => $wire.checkMatchResolution(), 1000);
        }
        $wire.on('match-resolution-complete', () => { clearInterval(matchTimer); matchTimer = null; });
    "
>
    <div class="flex-1 flex flex-col sm:overflow-hidden min-h-[20rem]">
        @if($this->isCompleted)
            <div class="fi-import-done flex items-center gap-3 px-4 py-3 mb-3 shrink-0 bg-gray-50 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-xl">
                <x-lucide-circle-check class="h-5 w-5 text-success-600 dark:text-success-400 shrink-0" />
                <p class="text-sm font-medium text-gray-900 dark:text-white">{{ __('Import Complete') }}</p>

                @if($this->results)
                    <div class="flex items-center gap-4 text-xs ml-auto shrink-0">
                        <span class="flex items-center gap-1.5">
                            <span class="font-semibold text-success-700 dark:text-success-300">{{ Number::format($this->results['created'] ?? 0) }}</span>
                            <span class="text-gray-500 dark:text-gray-400">{{ __('created') }}</span>
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span class="font-semibold text-primary-700 dark:text-primary-300">{{ Number::format($this->results['updated'] ?? 0) }}</span>
                            <span class="text-gray-500 dark:text-gray-400">{{ __('updated') }}</span>
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span class="font-semibold text-danger-700 dark:text-danger-300">{{ Number::format($this->results['failed'] ?? 0) }}</span>
                            <span class="text-gray-500 dark:text-gray-400">{{ __('failed') }}</span>
                        </span>
                    </div>

                    @if(($this->results['failed'] ?? 0) > 0)
                        {{ $this->downloadFailedRowsAction }}
                    @endif
                @endif

                @if($this->continueUrl)
                    <x-filament::button tag="a" :href="$this->continueUrl" class="shrink-0">
                        {{ __('import-wizard-new::preview.continue_with_assistant', ['name' => config('chat.assistant_name')]) }}
                    </x-filament::button>
                @endif
            </div>
        @elseif($this->isImporting)
            <div class="flex items-center gap-3 px-4 py-3 mb-3 shrink-0 bg-gray-50 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-xl">
                <x-lucide-refresh-cw class="h-5 w-5 text-primary-600 dark:text-primary-400 animate-spin shrink-0" />

                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between mb-1.5">
                        <p class="text-sm font-medium text-gray-900 dark:text-white">
                            {{ __('Importing...') }}
                            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">
                                {{ __(':processed of :total rows', ['processed' => Number::format($this->processedCount), 'total' => Number::format($this->totalRowCount)]) }}
                            </span>
                        </p>
                        <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ $this->progressPercent }}%</span>
                    </div>
                    <div class="h-1.5 bg-gray-200 dark:bg-gray-700 rounded-full overflow-hidden">
                        <div
                            class="h-full bg-primary-500 rounded-full transition-all duration-500 ease-out"
                            style="width: {{ $this->progressPercent }}%"
                        ></div>
                    </div>
                </div>
            </div>
        @else
            @if($this->errorCount > 0)
                <div class="flex items-start gap-2.5 px-4 py-3 mb-3 shrink-0 bg-warning-50 dark:bg-warning-950/30 border border-warning-200 dark:border-warning-500/30 rounded-xl text-xs text-warning-800 dark:text-warning-300">
                    <x-filament::icon icon="lucide-triangle-exclamation-point" class="w-4 h-4 text-warning-500 shrink-0 mt-0.5" />
                    <p>{{ trans_choice('import-wizard-new::preview.unresolved_values_warning', $this->errorCount, ['count' => Number::format($this->errorCount)]) }}</p>
                </div>
            @endif

            @if($this->matchField === null && $this->createCount > 0)
                <div class="flex items-start gap-2.5 px-4 py-3 mb-3 shrink-0 bg-warning-50 dark:bg-warning-950/30 border border-warning-200 dark:border-warning-500/30 rounded-xl text-xs text-warning-800 dark:text-warning-300">
                    <x-filament::icon icon="lucide-triangle-exclamation-point" class="w-4 h-4 text-warning-500 shrink-0 mt-0.5" />
                    <p>{{ __('import-wizard-new::preview.no_match_field_warning') }}</p>
                </div>
            @endif
        @endif

        <div class="fi-import-panel border border-gray-200 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-900 flex flex-col flex-1 overflow-hidden">
            <div class="fi-import-tabs px-3 py-2 bg-gray-50 dark:bg-gray-800/50 border-b border-gray-200 dark:border-gray-700 rounded-t-xl shrink-0">
                <div class="flex gap-1 text-xs">
                    <button
                        wire:click="setActiveTab('all')"
                        @class([
                            'flex items-center gap-1.5 px-2.5 py-1.5 rounded transition-colors font-medium',
                            'bg-primary-100 dark:bg-primary-900/50 text-primary-700 dark:text-primary-300' => $activeTab === 'all',
                            'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800' => $activeTab !== 'all',
                        ])
                    >
                        <x-filament::icon :icon="$entityType->icon()" class="w-3.5 h-3.5"/>
                        {{ $entityType->label() }}
                        <span class="text-gray-400 dark:text-gray-500">{{ Number::format($this->totalRowCount) }}</span>
                    </button>

                    @foreach($this->relationshipTabs as $tab)
                        <button
                            wire:key="tab-{{ $tab['key'] }}"
                            wire:click="setActiveTab({{ Js::from($tab['key']) }})"
                            @class([
                                'flex items-center gap-1.5 px-2.5 py-1.5 rounded transition-colors font-medium',
                                'bg-primary-100 dark:bg-primary-900/50 text-primary-700 dark:text-primary-300' => $activeTab === $tab['key'],
                                'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800' => $activeTab !== $tab['key'],
                            ])
                        >
                            <x-filament::icon :icon="$tab['icon']" class="w-3.5 h-3.5"/>
                            {{ $tab['label'] }}
                            <span class="text-gray-400 dark:text-gray-500">{{ Number::format($tab['count']) }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            @if($activeTab === 'all')
                <div class="px-3 py-2 border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <div class="flex items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                        <span class="flex items-center gap-1">
                            <x-filament::icon icon="lucide-plus" class="w-3.5 h-3.5 text-success-500"/>
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ Number::format($this->createCount) }}</span>
                            {{ __('will be created') }}
                        </span>
                        <span class="flex items-center gap-1">
                            <x-filament::icon icon="lucide-refresh-cw" class="w-3.5 h-3.5 text-primary-500"/>
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ Number::format($this->updateCount) }}</span>
                            {{ __('will be updated') }}
                        </span>
                    </div>
                </div>

                <div class="flex-1 overflow-auto">
                    <div class="sm:min-w-max">
                        <div class="max-sm:hidden flex items-stretch text-[10px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 sticky top-0 z-10">
                            <div class="w-8 shrink-0 border-r border-gray-200 dark:border-gray-700 py-1.5"></div>
                            @foreach($this->columns as $column)
                                <div class="w-36 shrink-0 px-2 flex items-center gap-1 border-r border-gray-200 dark:border-gray-700 py-1.5" title="{{ $column->getLabel() }}">
                                    <x-filament::icon :icon="$column->getIcon()" class="w-3 h-3 shrink-0"/>
                                    <span class="truncate">{{ $column->getLabel() }}</span>
                                </div>
                            @endforeach
                        </div>

                        @forelse($this->previewRows as $row)
                            <div
                                wire:key="row-{{ $row->row_number }}"
                                class="fi-import-record flex items-stretch border-b border-gray-100 dark:border-gray-800 text-sm"
                            >
                                <div class="w-8 shrink-0 flex items-center justify-center border-r border-gray-200 dark:border-gray-700 py-2">
                                    @if($row->match_action)
                                        <x-filament::icon
                                            :icon="$row->match_action->icon()"
                                            @class(['w-4 h-4', $row->match_action->color()])
                                        />
                                    @endif
                                </div>
                                @foreach($this->columns as $column)
                                    <div data-label="{{ $column->getLabel() }}" class="w-36 shrink-0 px-2 min-w-0 flex flex-col justify-center border-r border-gray-200 dark:border-gray-700 py-2">
                                        @if($column->isEntityLinkMapping())
                                            @php
                                                $relMatch = $row->relationships?->first(fn ($m) => $m->relationship === $column->entityLink);
                                                $value = $row->corrections?->get($column->source) ?? $row->raw_data->get($column->source);
                                            @endphp
                                            @if($relMatch && filled($value))
                                                <span class="inline-flex items-center gap-1 text-xs truncate" title="{{ $value }}">
                                                    @if($relMatch->isExisting())
                                                        <x-filament::icon icon="lucide-link" class="w-3.5 h-3.5 text-primary-500 shrink-0"/>
                                                    @else
                                                        <x-filament::icon icon="lucide-plus" class="w-3.5 h-3.5 text-success-500 shrink-0"/>
                                                    @endif
                                                    <span class="text-gray-900 dark:text-white truncate">{{ Str::limit((string) $value, 28) }}</span>
                                                </span>
                                            @elseif(filled($value) && $row->hasValidationError($column->source) && ! $row->isValueSkipped($column->source))
                                                @php $linkError = $row->validationError($column->source); @endphp
                                                <span
                                                    @if(filled($linkError)) x-tooltip="{ content: @js($linkError), theme: $store.theme }" @endif
                                                    class="inline-flex items-center gap-1 text-xs text-warning-700 dark:text-warning-400 truncate cursor-help"
                                                    title="{{ $linkError ?? '' }}"
                                                >
                                                    <x-filament::icon icon="lucide-triangle-exclamation-point" class="w-3.5 h-3.5 text-warning-500 shrink-0"/>
                                                    <span class="truncate">{{ __('import-wizard-new::preview.unmatched') }}</span>
                                                </span>
                                            @endif
                                        @else
                                            @php $value = $row->getFinalValue($column->source) @endphp
                                            @if(filled($value))
                                                <span class="text-gray-900 dark:text-white text-xs truncate" title="{{ $value }}">{{ Str::limit((string) $value, 30) }}</span>
                                            @endif
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @empty
                            <div class="flex items-center justify-center py-8 text-sm text-gray-500 dark:text-gray-400">
                                {{ __('No rows to display') }}
                            </div>
                        @endforelse
                    </div>
                </div>

                @if($this->previewRows->lastPage() > 1)
                    <div class="fi-import-pages px-3 py-2 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 shrink-0 flex items-center justify-between">
                        <button
                            wire:click="previousPage"
                            @disabled($this->previewRows->onFirstPage())
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {{ __('Previous') }}
                        </button>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __(':from–:to of :total', ['from' => Number::format($this->previewRows->firstItem()), 'to' => Number::format($this->previewRows->lastItem()), 'total' => Number::format($this->previewRows->total())]) }}
                        </span>
                        <button
                            wire:click="nextPage"
                            @disabled(!$this->previewRows->hasMorePages())
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {{ __('Next') }}
                        </button>
                    </div>
                @endif
            @else
                <div class="px-3 py-2 border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <div class="flex items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                        <span class="flex items-center gap-1">
                            <x-filament::icon icon="lucide-link" class="w-3.5 h-3.5 text-primary-500"/>
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ Number::format($this->relationshipStats['link']) }}</span>
                            {{ __('will be linked') }}
                        </span>
                        <span class="flex items-center gap-1">
                            <x-filament::icon icon="lucide-plus" class="w-3.5 h-3.5 text-success-500"/>
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ Number::format($this->relationshipStats['create']) }}</span>
                            {{ __('will be created') }}
                        </span>
                    </div>
                </div>

                <div class="max-sm:hidden flex items-stretch text-[10px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400 bg-gray-50/50 dark:bg-gray-800/30 border-b border-gray-200 dark:border-gray-700">
                    <div class="w-8 shrink-0 border-r border-gray-200 dark:border-gray-700 py-1.5"></div>
                    <div class="w-2/5 px-2 py-1.5 border-r border-gray-200 dark:border-gray-700 flex items-center gap-1">
                        <x-filament::icon icon="lucide-tag" class="w-3 h-3 shrink-0"/>
                        {{ __('Value') }}
                    </div>
                    <div class="w-2/5 px-2 py-1.5 border-r border-gray-200 dark:border-gray-700 flex items-center gap-1">
                        <x-filament::icon icon="lucide-repeat" class="w-3 h-3 shrink-0"/>
                        {{ __('Resolution') }}
                    </div>
                    <div class="flex-1 px-2 py-1.5 flex items-center justify-end gap-1">
                        <x-filament::icon icon="lucide-list-ordered" class="w-3 h-3 shrink-0"/>
                        {{ __('Rows') }}
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto">
                    @forelse($this->relationshipSummary as $entry)
                        <div class="fi-import-link flex items-stretch border-b border-gray-100 dark:border-gray-800 text-sm">
                            <div class="w-8 shrink-0 flex items-center justify-center border-r border-gray-200 dark:border-gray-700 py-2">
                                @if($entry['action'] === 'link')
                                    <x-filament::icon icon="lucide-link" class="w-4 h-4 text-primary-500"/>
                                @else
                                    <x-filament::icon icon="lucide-plus" class="w-4 h-4 text-success-500"/>
                                @endif
                            </div>
                            <div class="w-2/5 min-w-0 px-2 py-2 flex items-center border-r border-gray-200 dark:border-gray-700">
                                <span class="text-gray-900 dark:text-white truncate text-xs" title="{{ $entry['name'] }}">{{ Str::limit($entry['name'], 30) }}</span>
                            </div>
                            <div class="w-2/5 px-2 py-2 flex items-center border-r border-gray-200 dark:border-gray-700">
                                @if($entry['action'] === 'link')
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-medium bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300">
                                        <x-filament::icon icon="lucide-link" class="w-3 h-3"/>
                                        {{ __('Link existing') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-medium bg-success-50 dark:bg-success-900/30 text-success-700 dark:text-success-300">
                                        <x-filament::icon icon="lucide-plus" class="w-3 h-3"/>
                                        {{ __('Create new') }}
                                    </span>
                                @endif
                            </div>
                            <div class="flex-1 px-2 py-2 flex items-center justify-end">
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $entry['count'] }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="flex items-center justify-center py-8 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('No relationships to display') }}
                        </div>
                    @endforelse
                </div>

                @if($this->relationshipSummary->lastPage() > 1)
                    <div class="fi-import-pages px-3 py-2 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 shrink-0 flex items-center justify-between">
                        <button
                            wire:click="previousPage"
                            @disabled($this->relationshipSummary->onFirstPage())
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {{ __('Previous') }}
                        </button>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __(':from–:to of :total', ['from' => Number::format($this->relationshipSummary->firstItem()), 'to' => Number::format($this->relationshipSummary->lastItem()), 'total' => Number::format($this->relationshipSummary->total())]) }}
                        </span>
                        <button
                            wire:click="nextPage"
                            @disabled(!$this->relationshipSummary->hasMorePages())
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {{ __('Next') }}
                        </button>
                    </div>
                @endif
            @endif
        </div>
    </div>

    <x-filament-actions::modals />

    @if(! $this->isImporting && ! $this->isCompleted)
        <div class="fi-import-nav flex justify-end gap-3 pt-4 mt-6 border-t border-gray-200 dark:border-gray-700 pb-1">
            <x-filament::button
                color="gray"
                wire:click="$parent.goBack()"
            >
                {{ __('Back') }}
            </x-filament::button>
            {{ $this->startImportAction }}
        </div>
    @endif
</div>
