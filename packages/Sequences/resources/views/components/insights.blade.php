@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Queries\SequenceReportQuery')
@use('Illuminate\Support\Arr')

@php
    $outcome = $report['filters']['outcome'];
    $urgency = ['failed', 'held', 'active', 'review', 'waiting', 'paused', 'finished'];
    $both = static fn (array $total): string => $total['events'] === $total['runs']
        ? (string) $total['events']
        : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => $total['events']]);
    $ended = array_filter($report['exits'], static fn (array $total): bool => $total['runs'] > 0 || $outcome === $total['key']);
    $shown = array_filter($report['filters']);
    $of = static fn (?array $rate): string => $rate && $rate['of'] > 0 ? __('sequences::insights.of', $rate) : '—';
    $owners = array_filter($report['owners'], static fn (array $total): bool => $total['runs'] > 0);
@endphp

<div data-insights x-data="{ open: $persist(false).as('sequence-insights') }" @if (Arr::hasAny($shown, ['outcome', 'from', 'to'])) x-init="open = true" @endif
    x-bind:class="showing && 'max-md:hidden'" class="shrink-0 border-b border-gray-200 dark:border-white/10">
    <div class="sequence-gutter flex h-12 items-center gap-2">
        <div role="group" aria-label="{{ __('sequences::sequences.status') }}" class="relative -ms-2.5 flex min-w-0 flex-1 items-center gap-1 overflow-x-auto mask-r-from-[calc(100%-1.5rem)] p-1 pe-6 max-sm:mask-r-from-[calc(100%-3.5rem)] max-sm:pe-14 [scrollbar-width:none]"
            x-init="showChosen($el)">
            <button type="button" data-total="all" wire:click="$set('status', '')" aria-pressed="{{ $status === '' ? 'true' : 'false' }}" class="sequence-total">
                {{ __('sequences::progress.all') }} <span>{{ $report['runs'] + (Arr::except($shown, 'status') === [] ? $report['proposals'] : 0) }}</span>
            </button>
            @if ($undecided || $status === Enrollment::DECISION)
                <button type="button" data-total="{{ Enrollment::DECISION }}" wire:key="total-decision" wire:click="$set('status', '{{ $status === Enrollment::DECISION ? '' : Enrollment::DECISION }}')"
                    aria-pressed="{{ $status === Enrollment::DECISION ? 'true' : 'false' }}" class="sequence-total sequence-total-decision">
                    <x-filament::icon icon="lucide-circle-alert" class="size-3.5 shrink-0" />{{ __('sequences::progress.decision') }} <span>{{ $undecided }}</span>
                </button>
            @endif
            @foreach (collect($report['statuses'])->sortBy(fn (array $total): int => array_search($total['key'], $urgency, true)) as $total)
                @continue($total['runs'] === 0 && $status !== $total['key'])
                <button type="button" wire:key="total-{{ $total['key'] }}" data-total="{{ $total['key'] }}"
                    wire:click="$set('status', '{{ $status === $total['key'] ? '' : $total['key'] }}')" aria-pressed="{{ $status === $total['key'] ? 'true' : 'false' }}" class="sequence-total">
                    {{ $total['label'] }} <span>{{ $total['runs'] }}</span>
                </button>
            @endforeach
        </div>
        <button type="button" data-insights-toggle x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="insights-report-{{ $report['sequence_id'] }}" class="sequence-tool -me-1.5">
            <x-filament::icon icon="lucide-chart-no-axes-column" class="size-4 sm:hidden" />
            <span class="max-sm:sr-only">{{ __('sequences::report.heading') }}</span>
            <x-filament::icon icon="lucide-chevron-down" class="size-3.5 transition" x-bind:class="open && 'rotate-180'" />
        </button>
    </div>
    <div x-cloak x-show="open" id="insights-report-{{ $report['sequence_id'] }}" data-insights-outcomes class="border-t border-gray-100 dark:border-white/10">
        <div class="sequence-gutter flex items-center gap-2 py-2">
            <x-sequences::range-filter :from="$report['filters']['from']" :to="$report['filters']['to']" />
            <div class="ms-auto">
                @livewire('sequences.export-runs', ['sequenceId' => $report['sequence_id'], 'filters' => [...$shown, ...array_filter(['status' => $status])], 'search' => $search], key('export-runs'))
            </div>
        </div>
        <div class="sequence-gutter grid max-h-[max(7rem,calc(100dvh-28rem))] gap-x-10 gap-y-5 overflow-y-auto pt-1 pb-4 max-md:mask-b-from-[calc(100%-1.5rem)] max-md:pb-6 lg:grid-cols-2">
            @if ($report['opened'] > 0 || $report['deleted'] > 0)
                <div class="flex min-w-0 flex-col gap-5">
                    @if ($report['opened'] > 0)
                        <div class="grid grid-cols-2 gap-4">
                            @foreach (['reply_rate' => 'no_emails', 'contact_rate' => null] as $rate => $none)
                                @php($percent = $report[$rate] ? SequenceReportQuery::percent($report[$rate]) : null)
                                <div data-rate="{{ $rate }}">
                                    @if ($percent !== null)
                                        <p class="text-2xl font-semibold tabular-nums">{{ $percent }}%</p>
                                    @endif
                                    <p class="sequence-hint text-pretty">{{ match (true) {
                                        $report[$rate] === null => __('sequences::insights.no_mailbox'),
                                        $percent === null && $none !== null => __('sequences::insights.'.$none),
                                        default => trans_choice('sequences::insights.'.$rate, $report[$rate]['of'], $report[$rate]),
                                    } }}</p>
                                </div>
                            @endforeach
                        </div>
                        <table data-step-results class="w-full text-xs">
                            <thead class="sequence-hint">
                                <tr>
                                    <th scope="col" class="pb-1 text-start font-medium">{{ __('sequences::insights.step') }}</th>
                                    <th scope="col" class="w-2/5 pb-1 text-start font-medium">{{ __('sequences::insights.people') }}</th>
                                    <th scope="col" class="pb-1 ps-3 text-end font-medium">{{ __('sequences::insights.replied') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['steps'] as $step)
                                    <tr data-step-result="{{ $step['id'] }}" class="align-baseline">
                                        <th scope="row" class="py-1 pe-3 text-start font-normal wrap-anywhere">
                                            {{ $step['removed'] ? __('sequences::insights.removed') : $loop->iteration }} · {{ $step['title'] }}
                                        </th>
                                        <td class="py-1">
                                            <span class="flex items-center gap-2">
                                                <span aria-hidden="true" class="h-1.5 min-w-0 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                                    <span class="block h-full rounded-full bg-primary-500" style="width: {{ round(100 * $step['people'] / max(1, $report['contact_rate']['of'])) }}%"></span>
                                                </span>
                                                <span class="min-w-6 text-end tabular-nums">{{ $step['people'] }}</span>
                                            </span>
                                        </td>
                                        <td class="py-1 ps-3 text-end whitespace-nowrap tabular-nums">
                                            @if ($step['kind'] !== 'email' && $step['emails_sent'] === 0)
                                                <span class="text-gray-500 dark:text-gray-400">{{ __('sequences::insights.no_email') }}</span>
                                            @else
                                                {{ $of($step['reply_rate']) }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if (count($owners) > 1)
                            <table data-owner-results class="w-full text-xs">
                                <thead class="sequence-hint">
                                    <tr>
                                        <th scope="col" class="pb-1 text-start font-medium">{{ __('sequences::insights.owner') }}</th>
                                        <th scope="col" class="pb-1 ps-3 text-end font-medium">{{ __('sequences::insights.replied') }}</th>
                                        <th scope="col" class="pb-1 ps-3 text-end font-medium">{{ __('sequences::insights.contact') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($owners as $total)
                                        <tr data-owner-result="{{ $total['id'] }}" class="align-baseline">
                                            <th scope="row" class="py-1 text-start font-normal wrap-anywhere">{{ $total['name'] ?? __($total['id'] === SequenceReportQuery::NO_OWNER ? 'sequences::report.no_owner' : 'sequences::sequences.former_member') }}</th>
                                            <td class="py-1 ps-3 text-end whitespace-nowrap tabular-nums">{{ $total['reply_rate'] === null ? __('sequences::insights.without_mailbox') : $of($total['reply_rate']) }}</td>
                                            <td class="py-1 ps-3 text-end whitespace-nowrap tabular-nums">{{ $of($total['contact_rate']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @endif
                    @if ($report['deleted'] > 0)
                        <p data-deleted-runs class="sequence-hint">{{ trans_choice('sequences::insights.deleted', $report['deleted'], ['count' => $report['deleted']]) }}</p>
                    @endif
                </div>
            @endif
            <div class="flex min-w-0 flex-col gap-4">
                @foreach (['recorded' => $report['events'], 'ended' => $ended] as $heading => $totals)
                    @continue($totals === [])
                    <div>
                        <h2 class="sequence-hint font-medium">{{ __('sequences::report.'.$heading) }}</h2>
                        <div class="-ms-2.5 flex flex-wrap gap-1">
                            @foreach ($totals as $total)
                                @php($count = $total['events'] ?? $total['runs'])
                                <button type="button" wire:key="total-{{ $heading }}-{{ $total['key'] }}" data-total="{{ $total['key'] }}"
                                    wire:click="$set('outcome', '{{ $outcome === $total['key'] ? '' : $total['key'] }}')" aria-pressed="{{ $outcome === $total['key'] ? 'true' : 'false' }}"
                                    @disabled($count === 0 && $outcome !== $total['key']) class="sequence-total">
                                    {{ $total['label'] }} <span>{{ isset($total['events']) ? $both($total) : $count }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                @if ($report['weeks'] !== [])
                    <div data-weekly-chart wire:key="weekly-chart" class="sequence-chart">
                        @livewire('sequences.weekly-starts-chart', ['weeks' => $report['weeks']], key('weekly-starts-chart'))
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
