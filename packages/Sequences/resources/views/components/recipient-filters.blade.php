@if ($filtered)
    <div data-insights-filters class="sequence-gutter flex shrink-0 flex-wrap items-center gap-2 border-b border-gray-200 py-2 text-xs dark:border-white/10">
        @includeWhen($report['filters']['owner'], 'sequences::components.owner-filter')
        @if ($report['filters']['from'] || $report['filters']['to'])
            <div class="fi-filter-chip max-w-full min-w-0" data-active-filter="range">
                <span class="fi-filter-seg fi-filter-field max-w-full! min-w-0"><x-filament::icon icon="lucide-calendar" /> <span class="truncate"><x-sequences::range-label :from="$report['filters']['from']" :to="$report['filters']['to']" /></span></span>
                <button type="button" data-clear-range class="fi-filter-seg fi-filter-more shrink-0" x-on:click="filter = 'range'; $wire.set('to', '', false); $wire.set('from', '')"
                    aria-label="{{ __('filament/panel.tables.filters.remove') }}: {{ __('sequences::insights.range') }}">
                    <x-filament::icon icon="lucide-x" />
                </button>
            </div>
        @endif
        @if ($report['filters']['outcome'])
            <x-sequences::filter-chip property="outcome" icon="lucide-flag" :label="__('sequences::report.outcome')" :chosen="$report['filters']['outcome']" :choices="[...$report['events'], ...$report['exits']]" />
        @endif
        <div class="flex grow items-center gap-2">
            <span aria-hidden="true" class="me-auto text-gray-500 tabular-nums dark:text-gray-400">{{ $summary }}</span>
            <button type="button" data-clear-filter wire:click="clearFilters" class="sequence-tool -me-1.5">{{ __('sequences::report.clear') }}</button>
        </div>
    </div>
@endif
