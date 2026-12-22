@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Queries\SequenceReportQuery')

@php
    $chosen = [...$report['filters'], 'status' => $status ?: null];
    $both = static fn (array $total): string => $total['events'] === $total['runs']
        ? (string) $total['events']
        : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => $total['events']]);
    $row = 'flex min-h-7 min-w-0 items-center gap-2 rounded-lg px-2 py-0.5 text-start text-xs hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 disabled:text-gray-500 disabled:hover:bg-transparent dark:disabled:text-gray-400 aria-pressed:bg-primary-50 aria-pressed:font-medium dark:hover:bg-white/5 dark:aria-pressed:bg-primary-500/10';
@endphp

@if (($part ?? 'totals') === 'filters')
    @php($owners = $report['owners'])
    @php($chips = array_filter([['key' => Enrollment::DECISION, 'label' => __('sequences::progress.decision'), 'runs' => $undecided], ...$report['statuses'], ...$report['events'], ...$report['exits']], static fn (array $total): bool => in_array($total['key'], [$chosen['status'], $chosen['outcome']], true)))
    @if (array_filter($chosen) || count($owners) > 1)
        <div data-insights-filters class="flex shrink-0 flex-wrap items-center gap-1.5 border-b border-gray-200 px-3 py-1.5 text-xs dark:border-white/10">
            @if (count($owners) > 1 || $chosen['owner'])
                @php($ownerName = static fn (array $choice): string => $choice['name'] ?? __($choice['id'] === SequenceReportQuery::NO_OWNER ? 'sequences::report.no_owner' : 'sequences::sequences.former_member'))
                @php($ownerChoice = collect($owners)->firstWhere('id', $chosen['owner']))
                <x-filament::dropdown placement="bottom-start" width="w-56" shift size class="min-w-0" wire:key="owner-filter">
                    <x-slot name="trigger" class="min-w-0">
                        <button type="button" data-owner-filter class="fi-filter-ghost fi-set max-w-44" aria-label="{{ __('sequences::report.owner') }}: {{ $ownerChoice ? $ownerName($ownerChoice) : __('sequences::report.all_owners') }}">
                            <x-filament::icon icon="lucide-user-round" />
                            <span class="truncate">{{ $ownerChoice ? $ownerName($ownerChoice) : __('sequences::report.all_owners') }}</span>
                        </button>
                    </x-slot>
                    <div class="fi-dropdown-list" data-owner-panel>
                        @foreach ([['id' => '', 'name' => __('sequences::report.all_owners'), 'runs' => null], ...$owners] as $choice)
                            <x-filament::dropdown.list.item data-owner-choice="{{ $choice['id'] }}" wire:click="$set('owner', '{{ $choice['id'] }}')" :aria-current="(string) $chosen['owner'] === (string) $choice['id'] ? 'true' : null">
                                <span class="flex items-center gap-2">
                                    <span class="min-w-0 truncate">{{ $ownerName($choice) }}</span>
                                    @if ($choice['runs'] !== null)
                                        <span class="shrink-0 text-gray-500 tabular-nums dark:text-gray-400">{{ $choice['runs'] }}</span>
                                    @endif
                                </span>
                                @if ((string) $chosen['owner'] === (string) $choice['id'])
                                    <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                @endif
                            </x-filament::dropdown.list.item>
                        @endforeach
                    </div>
                </x-filament::dropdown>
            @endif
            @foreach ($chips as $total)
                <span data-active-filter="{{ $total['key'] }}" class="inline-flex min-h-7 max-w-full items-center gap-1 rounded-lg bg-primary-50 px-2 font-medium text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                    <span class="truncate">{{ $total['label'] }}</span>
                    <span class="shrink-0 tabular-nums">· {{ isset($total['events']) ? $both($total) : $total['runs'] }}</span>
                </span>
            @endforeach
            @if (array_filter($chosen))
                <button type="button" data-clear-filter wire:click="clearFilters" class="fi-filter-ghost fi-set ms-auto">{{ __('sequences::report.clear') }}</button>
            @endif
        </div>
    @endif
@elseif ($report['runs'] === 0 && $report['proposals'] === 0 && ! array_filter($chosen))
    <footer data-insights class="shrink-0 border-t border-gray-200 p-3 dark:border-white/10">
        <p data-insights-empty class="text-center text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::report.empty') }}</p>
    </footer>
@else
    <footer data-insights x-data="{ open: $persist(false).as('sequence-insights') }" @if ($chosen['outcome']) x-init="open = true" @endif class="shrink-0 border-t border-gray-200 p-3 dark:border-white/10">
        <div class="mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
            <h2 class="font-medium">{{ __('sequences::report.heading') }}</h2>
            <span data-insights-runs class="text-gray-500 tabular-nums dark:text-gray-400">{{ trans_choice('sequences::report.'.($opened === $report['runs'] ? 'total' : 'opened'), $report['runs'], ['count' => $report['runs'], 'opened' => $opened]) }}</span>
            @if ($undecided)
                @php($deciding = $chosen['status'] === Enrollment::DECISION)
                <button type="button" data-total="{{ Enrollment::DECISION }}" wire:click="$set('status', '{{ $deciding ? '' : Enrollment::DECISION }}')" aria-pressed="{{ $deciding ? 'true' : 'false' }}"
                    class="rounded-md bg-warning-50 px-1.5 py-0.5 text-warning-700 tabular-nums hover:bg-warning-100 focus-visible:ring-2 focus-visible:ring-primary-500 aria-pressed:ring-1 aria-pressed:ring-warning-600 dark:bg-warning-400/10 dark:text-warning-400 dark:hover:bg-warning-400/20">
                    {{ trans_choice('sequences::sequences.undecided', $undecided) }}
                </button>
            @endif
            <button type="button" data-insights-toggle x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="insights-outcomes-{{ $report['sequence_id'] }}" class="sequence-tool ms-auto">
                {{ __('sequences::report.outcomes') }}
                <x-filament::icon icon="lucide-chevron-up" class="size-3.5 transition" x-bind:class="open && 'rotate-180'" />
            </button>
        </div>
        <div class="grid grid-cols-2 gap-x-1">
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
        <div x-cloak x-show="open" id="insights-outcomes-{{ $report['sequence_id'] }}" data-insights-outcomes class="mt-2 max-h-56 space-y-1 overflow-y-auto">
            @foreach (['recorded' => $report['events'], 'ended' => array_filter($report['exits'], static fn (array $total): bool => $total['runs'] > 0 || $chosen['outcome'] === $total['key'])] as $heading => $totals)
                @continue($totals === [])
                <h3 class="px-2 pt-1 text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('sequences::report.'.$heading) }}</h3>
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
    </footer>
@endif
