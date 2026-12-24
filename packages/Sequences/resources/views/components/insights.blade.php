@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Queries\SequenceReportQuery')

@php
    $outcome = $report['filters']['outcome'];
    $urgency = ['failed', 'held', 'active', 'review', 'waiting', 'paused', 'finished'];
    $both = static fn (array $total): string => $total['events'] === $total['runs']
        ? (string) $total['events']
        : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => $total['events']]);
    $ended = array_filter($report['exits'], static fn (array $total): bool => $total['runs'] > 0 || $outcome === $total['key']);
@endphp

<div data-insights x-data="{ open: $persist(false).as('sequence-insights') }" @if ($outcome) x-init="open = true" @endif
    x-bind:class="showing && 'max-md:hidden'" class="shrink-0 border-b border-gray-200 dark:border-white/10">
    <div class="sequence-gutter flex h-12 items-center gap-2">
        <div role="group" aria-label="{{ __('sequences::sequences.status') }}" class="relative -ms-2.5 flex min-w-0 flex-1 items-center gap-1 overflow-x-auto mask-r-from-[calc(100%-1.5rem)] p-1 pe-6 max-sm:mask-r-from-[calc(100%-3.5rem)] max-sm:pe-14 [scrollbar-width:none]"
            x-init="showChosen($el)">
            <button type="button" data-total="all" wire:click="$set('status', '')" aria-pressed="{{ $status === '' ? 'true' : 'false' }}" class="sequence-total">
                {{ __('sequences::progress.all') }} <span>{{ $report['runs'] + ($outcome || $owner ? 0 : $report['proposals']) }}</span>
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
        <button type="button" data-insights-toggle x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="insights-outcomes-{{ $report['sequence_id'] }}" class="sequence-tool -me-1.5">
            <x-filament::icon icon="lucide-chart-no-axes-column" class="size-4 sm:hidden" />
            <span class="max-sm:sr-only">{{ __('sequences::report.outcomes') }}</span>
            <x-filament::icon icon="lucide-chevron-down" class="size-3.5 transition" x-bind:class="open && 'rotate-180'" />
        </button>
    </div>
    <div x-cloak x-show="open" id="insights-outcomes-{{ $report['sequence_id'] }}" data-insights-outcomes
        class="sequence-gutter grid max-h-[max(11rem,31dvh)] gap-x-4 gap-y-1 overflow-y-auto border-t border-gray-100 py-2 max-md:mask-b-from-[calc(100%-1.5rem)] max-md:pb-6 sm:grid-cols-[auto_minmax(0,1fr)] md:max-h-60 dark:border-white/10">
        @foreach (['recorded' => $report['events'], 'ended' => $ended] as $heading => $totals)
            @continue($totals === [])
            <h2 class="sequence-hint flex min-h-8 items-center font-medium">{{ __('sequences::report.'.$heading) }}</h2>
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
        @endforeach
    </div>
</div>
