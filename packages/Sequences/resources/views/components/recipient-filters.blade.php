@if ($filtered)
    <div data-insights-filters class="sequence-gutter flex shrink-0 flex-wrap items-center gap-2 border-b border-gray-200 py-2 text-xs dark:border-white/10">
        @includeWhen($report['filters']['owner'], 'sequences::components.owner-filter')
        @if ($report['filters']['outcome'])
            <x-sequences::filter-chip property="outcome" icon="lucide-flag" :label="__('sequences::report.outcome')" :chosen="$report['filters']['outcome']" :choices="[...$report['events'], ...$report['exits']]" />
        @endif
        <span aria-hidden="true" class="me-auto text-gray-500 tabular-nums dark:text-gray-400">{{ $summary }}</span>
        <button type="button" data-clear-filter wire:click="clearFilters" class="sequence-tool -me-1.5">{{ __('sequences::report.clear') }}</button>
    </div>
@endif
