@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Queries\SequenceReportQuery')
@use('Illuminate\Support\Arr')

@php
    $outcome = $report['filters']['outcome'];
    $urgency = ['failed', 'held', 'active', 'review', 'waiting', 'paused', 'finished'];
    $number = static fn (array $total): string => ($total['events'] ?? $total['runs']) === $total['runs']
        ? "<span>{$total['runs']}</span>"
        : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => "<span>{$total['events']}</span>"]);
    $ended = array_filter($report['exits'], static fn (array $total): bool => $total['runs'] > 0 || $outcome === $total['key']);
    $shown = array_filter($report['filters']);
    $of = static fn (?array $rate): string => $rate && $rate['of'] > 0 ? __('sequences::insights.of', $rate) : '—';
    $owners = array_filter($report['owners'], static fn (array $total): bool => $total['runs'] > 0);
    $answers = ($report['reply_rate']['of'] ?? 0) > 0;
    $second = $answers ? 'w-3/10 sm:w-2/5' : 'w-2/5';
    $weeks = $answers ? $report['weeks'] : array_map(static fn (array $week): array => [...$week, 'replied' => null], $report['weeks']);
    $rows = count($report['steps']) + (count($owners) > 1 ? count($owners) : 0);
    // Up to five rows leave room under the tables, so on a wide screen the totals stand there.
    $under = $report['opened'] > 0 && $rows <= 5;
    $nothing = $report['opened'] === 0 && $ended === [] && array_sum(array_column($report['events'], 'runs')) === 0;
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
    <div x-cloak x-show="open" id="insights-report-{{ $report['sequence_id'] }}" data-insights-outcomes x-bind:class="selecting && 'max-md:hidden'" class="border-t border-gray-100 dark:border-white/10">
        <div class="sequence-gutter flex items-center gap-2 py-2">
            <x-sequences::range-filter :from="$report['filters']['from']" :to="$report['filters']['to']" />
            <div class="ms-auto">
                @livewire('sequences.export-runs', ['sequenceId' => $report['sequence_id'], 'filters' => [...$shown, ...array_filter(['status' => $status])], 'search' => $search], key('export-runs'))
            </div>
        </div>
        <div @class(['sequence-gutter grid max-h-[max(7rem,calc(100dvh-28rem))] gap-x-10 gap-y-5 overflow-y-auto pt-3 pb-6 mask-t-from-[calc(100%-0.75rem)] mask-b-from-[calc(100%-1.5rem)] lg:grid-cols-2', 'lg:grid-rows-[auto_auto_1fr]' => $under])>
            @if ($nothing)
                <p data-no-insights class="sequence-hint col-span-full">{{ __('sequences::insights.empty') }}</p>
            @endif
            @if ($report['opened'] > 0)
                <div @class(['flex min-w-0 flex-col gap-5', 'lg:row-span-3' => $under])>
                    <div class="grid grid-cols-2 gap-4">
                        @foreach (['reply_rate' => 'no_emails', 'contact_rate' => null] as $rate => $none)
                            @php($percent = $report[$rate] ? SequenceReportQuery::percent($report[$rate]) : null)
                            <div data-rate="{{ $rate }}">
                                <h2 class="sequence-hint font-medium">{{ __('sequences::insights.'.$rate.'_label') }}</h2>
                                <p @class(['text-2xl font-semibold tabular-nums', 'text-gray-400 dark:text-gray-500' => $percent === null])>{{ $percent === null ? $of(null) : $percent.'%' }}</p>
                                <p class="sequence-hint text-pretty">{{ match (true) {
                                    $report[$rate] === null => __('sequences::insights.no_mailbox'),
                                    $percent === null && $none !== null => __('sequences::insights.'.$none),
                                    default => trans_choice('sequences::insights.'.$rate, $report[$rate]['of'], $report[$rate]),
                                } }}</p>
                            </div>
                        @endforeach
                    </div>
                    @if ($weeks !== [])
                        <div data-weekly-chart wire:key="weekly-chart" class="sequence-chart" style="--rows: {{ $rows }}">
                            @livewire('sequences.weekly-starts-chart', ['weeks' => $weeks], key('weekly-starts-chart'))
                        </div>
                    @endif
                </div>
                <div class="flex min-w-0 flex-col gap-5">
                    <table data-step-results class="sequence-results">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('sequences::insights.step') }}</th>
                                <th scope="col" @class(['text-start', $second])>{{ __('sequences::insights.people') }}</th>
                                @if ($answers)
                                    <th scope="col" class="w-24">{{ __('sequences::insights.replied') }}</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['steps'] as $step)
                                <tr data-step-result="{{ $step['id'] }}">
                                    <th scope="row">
                                        {{ $step['removed'] ? __('sequences::insights.removed') : $loop->iteration }} · {{ $step['title'] }}
                                    </th>
                                    <td>
                                        <span class="flex items-baseline gap-2">
                                            <span aria-hidden="true" class="h-1.5 min-w-0 flex-1 self-center overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                                <span class="block h-full rounded-full bg-primary-500" style="width: {{ round(100 * $step['people'] / max(1, $report['contact_rate']['of'])) }}%"></span>
                                            </span>
                                            <span class="min-w-7">{{ $step['people'] }}</span>
                                        </span>
                                    </td>
                                    @if ($answers)
                                        <td>
                                            @if ($step['kind'] !== 'email' && $step['emails_sent'] === 0)
                                                <span class="text-gray-500 dark:text-gray-400">{{ __('sequences::insights.no_email') }}</span>
                                            @else
                                                {{ $of($step['reply_rate']) }}
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if (count($owners) > 1)
                        <table data-owner-results class="sequence-results">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('sequences::insights.owner') }}</th>
                                    <th scope="col" class="{{ $second }}">{{ __('sequences::insights.contact') }}</th>
                                    @if ($answers)
                                        <th scope="col" class="w-24">{{ __('sequences::insights.replied') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($owners as $total)
                                    <tr data-owner-result="{{ $total['id'] }}">
                                        <th scope="row">{{ $total['name'] ?? __($total['id'] === SequenceReportQuery::NO_OWNER ? 'sequences::report.no_owner' : 'sequences::sequences.former_member') }}</th>
                                        <td>{{ $of($total['contact_rate']) }}</td>
                                        @if ($answers)
                                            <td @class(['text-gray-500 dark:text-gray-400' => $total['reply_rate'] === null])>{{ $total['reply_rate'] === null ? __('sequences::insights.without_mailbox') : $of($total['reply_rate']) }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endif
            @foreach (['recorded' => $report['events'], 'ended' => $ended] as $heading => $totals)
                @continue($nothing || $totals === [])
                <div @class(['@container min-w-0', 'lg:col-span-full' => ! $under && $ended === []])>
                    <h2 class="sequence-hint font-medium">{{ __('sequences::report.'.$heading) }}</h2>
                    <div class="sequence-totals">
                        @foreach ($totals as $total)
                            <button type="button" wire:key="total-{{ $heading }}-{{ $total['key'] }}" data-total="{{ $total['key'] }}"
                                wire:click="$set('outcome', '{{ $outcome === $total['key'] ? '' : $total['key'] }}')" aria-pressed="{{ $outcome === $total['key'] ? 'true' : 'false' }}"
                                @disabled($total['runs'] === 0 && $outcome !== $total['key']) class="sequence-total">
                                {{ $total['label'] }}&nbsp;{!! $number($total) !!}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
            @if ($report['deleted'] > 0)
                <p data-deleted-runs class="sequence-hint col-span-full">{{ trans_choice('sequences::insights.deleted', $report['deleted'], ['count' => $report['deleted']]) }}</p>
            @endif
        </div>
    </div>
</div>
