@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Queries\SequenceReportQuery')

@php
    $chosen = [...$report['filters'], 'status' => $status ?: null];
    $both = static fn (array $total): string => $total['events'] === $total['runs']
        ? (string) $total['events']
        : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => $total['events']]);
    $row = '-mx-2 flex min-h-8 min-w-0 items-center gap-2 rounded-lg px-2 py-1 text-start text-xs hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 disabled:text-gray-500 disabled:hover:bg-transparent dark:disabled:text-gray-400 aria-pressed:bg-primary-50 aria-pressed:font-medium dark:hover:bg-white/5 dark:aria-pressed:bg-primary-500/10';
@endphp

@if (($part ?? 'totals') === 'filters')
    @php($owners = $report['owners'])
    @if ($filtered || count($owners) > 1)
        <div data-insights-filters class="sequence-gutter flex shrink-0 flex-wrap items-center gap-2 border-b border-gray-200 py-2 text-xs dark:border-white/10">
            @if ($filtered)
                <x-sequences::filter-chip property="status" icon="lucide-circle-check-big" :label="__('sequences::sequences.status')" :chosen="$chosen['status']" :choices="$statusChoices" />
            @endif
            @if (count($owners) > 1 || $chosen['owner'])
                <x-sequences::filter-chip property="owner" icon="lucide-user-round" :label="__('sequences::report.owner')" :chosen="$chosen['owner']" :choices="[
                    ['key' => '', 'label' => __('sequences::report.all_owners')],
                    ...array_map(static fn (array $owner): array => [
                        'key' => (string) $owner['id'], 'count' => $owner['runs'],
                        'label' => $owner['name'] ?? __($owner['id'] === SequenceReportQuery::NO_OWNER ? 'sequences::report.no_owner' : 'sequences::sequences.former_member'),
                    ], $owners),
                ]" />
            @endif
            @if ($chosen['outcome'])
                <x-sequences::filter-chip property="outcome" icon="lucide-flag" :label="__('sequences::report.outcome')" :chosen="$chosen['outcome']" :choices="[...$report['events'], ...$report['exits']]" />
            @endif
        </div>
    @endif
@else
    <footer data-insights x-data="{ open: $persist(false).as('sequence-insights') }" @if ($chosen['outcome']) x-init="open = true" @endif class="sequence-gutter min-h-16 max-h-3/5 overflow-y-auto border-t border-gray-200 py-4 dark:border-white/10">
        <div class="mb-2 flex items-center gap-2 text-xs">
            <h2 class="sequence-heading">{{ __('sequences::report.heading') }}</h2>
            <span data-insights-runs class="min-w-0 truncate text-gray-500 tabular-nums dark:text-gray-400">{{ trans_choice('sequences::report.'.($opened === $report['runs'] ? 'total' : 'opened'), $report['runs'], ['count' => $report['runs'], 'opened' => $opened]) }}</span>
            <button type="button" data-insights-toggle x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="insights-outcomes-{{ $report['sequence_id'] }}" class="sequence-tool ms-auto -me-1.5">
                {{ __('sequences::report.outcomes') }}
                <x-filament::icon icon="lucide-chevron-up" class="size-3.5 transition" x-bind:class="open && 'rotate-180'" />
            </button>
        </div>
        <div x-cloak x-show="open" id="insights-outcomes-{{ $report['sequence_id'] }}" data-insights-outcomes class="mb-4 space-y-3 border-b border-gray-200 pb-4 dark:border-white/10">
            @foreach (['recorded' => $report['events'], 'ended' => array_filter($report['exits'], static fn (array $total): bool => $total['runs'] > 0 || $chosen['outcome'] === $total['key'])] as $heading => $totals)
                @continue($totals === [])
                <h3 class="sequence-hint mb-1 font-medium">{{ __('sequences::report.'.$heading) }}</h3>
                <div class="grid grid-cols-1">
                    @foreach ($totals as $total)
                        @php($count = isset($total['events']) ? $total['events'] : $total['runs'])
                        <button type="button" wire:key="total-{{ $heading }}-{{ $total['key'] }}" data-total="{{ $total['key'] }}"
                            wire:click="$set('outcome', '{{ $chosen['outcome'] === $total['key'] ? '' : $total['key'] }}')" aria-pressed="{{ $chosen['outcome'] === $total['key'] ? 'true' : 'false' }}"
                            @disabled($count === 0 && $chosen['outcome'] !== $total['key']) class="{{ $row }}">
                            <span class="min-w-0 flex-1 truncate" title="{{ $total['label'] }}">{{ $total['label'] }}</span>
                            <span class="shrink-0 font-semibold tabular-nums">{{ isset($total['events']) ? $both($total) : $total['runs'] }}</span>
                        </button>
                    @endforeach
                </div>
            @endforeach
        </div>
        @if ($undecided)
            @php($deciding = $chosen['status'] === Enrollment::DECISION)
            <button type="button" data-total="{{ Enrollment::DECISION }}" wire:click="$set('status', '{{ $deciding ? '' : Enrollment::DECISION }}')" aria-pressed="{{ $deciding ? 'true' : 'false' }}"
                class="mb-3 rounded-lg ring-warning-600 focus-visible:ring-2 focus-visible:ring-primary-500 aria-pressed:ring-1 dark:ring-warning-400">
                <x-filament::badge size="sm" color="warning" icon="lucide-circle-alert" class="tabular-nums hover:bg-warning-100 dark:hover:bg-warning-400/20">{{ trans_choice('sequences::sequences.undecided', $undecided) }}</x-filament::badge>
            </button>
        @endif
        <div class="grid grid-cols-2 gap-x-6">
            @foreach ($report['statuses'] as $total)
                @php($look = Enrollment::stateLook(SequenceReportQuery::STATUSES[$total['key']][0]))
                <button type="button" wire:key="total-{{ $total['key'] }}" data-total="{{ $total['key'] }}" title="{{ $total['label'] }}"
                    wire:click="$set('status', '{{ $chosen['status'] === $total['key'] ? '' : $total['key'] }}')" aria-pressed="{{ $chosen['status'] === $total['key'] ? 'true' : 'false' }}"
                    @disabled($total['runs'] === 0 && $chosen['status'] !== $total['key']) class="{{ $row }}">
                    <x-filament::icon :icon="$look['icon']" @class(['size-3.5 shrink-0', $total['runs'] === 0 ? 'text-gray-400 dark:text-gray-500' : match ($look['color']) {
                        'warning' => 'text-warning-600 dark:text-warning-400',
                        'danger' => 'text-danger-600 dark:text-danger-400',
                        'success' => 'text-success-600 dark:text-success-400',
                        'primary' => 'text-primary-600 dark:text-primary-400',
                        default => 'text-gray-500 dark:text-gray-400',
                    }]) />
                    <span class="min-w-0 flex-1 truncate">{{ $total['label'] }}</span>
                    <span class="shrink-0 font-semibold tabular-nums">{{ $total['runs'] }}</span>
                </button>
            @endforeach
        </div>
    </footer>
@endif
