@use('Relaticle\Sequences\Data\Step')

<section data-run-steps>
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
        <h3 id="steps-{{ $active->id }}" class="font-medium">{{ __('sequences::progress.steps') }}</h3>
        <span class="text-xs text-gray-500 dark:text-gray-400">{{ str_replace('_', ' ', $zone) }}</span>
    </div>
    <ol aria-labelledby="steps-{{ $active->id }}" class="sequence-card divide-y divide-gray-100 dark:divide-white/10">
        @foreach ($progress['steps'] as $step)
            @php($date = $progress['dates'][$step->id])
            @php($outcome = $progress['events']->where('step_id', $step->id)->whereIn('reason', [...$step->outcomes(), 'expired', 'message_sent', 'marked_sent', 'note_added', 'record_changed', 'record_unchanged', 'skipped'])->first())
            @php($found = $outcome ? $progress['found'][$outcome->id] ?? null : null)
            @php($current = ! $outcome && ! $active->ended_at && $step->id === $progress['currentStep'] && $progress['state'] !== 'pending')
            @php($missed = $outcome && in_array($outcome->reason, ['skipped', 'expired'], true))
            @php($text = $current ? '' : trim(view('sequences::components.run-step-text', ['step' => $step, 'progress' => $progress, 'zone' => $zone])->render()))
            <li data-timeline-step wire:key="run-step-{{ $step->id }}" x-data="{ open: false }" class="flex items-start gap-3 p-4">
                <x-filament::icon :icon="match (true) { $missed => 'lucide-circle-slash', $outcome !== null => 'lucide-circle-check', $current => 'lucide-circle-dot', default => 'lucide-circle-dashed' }"
                    @class(['mt-0.5 size-4 shrink-0', match (true) {
                        $missed => 'text-gray-500 dark:text-gray-400',
                        $outcome !== null => 'text-success-600 dark:text-success-400',
                        $current => 'text-primary-600 dark:text-primary-400',
                        default => 'text-gray-400 dark:text-gray-500',
                    }]) />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h4 class="min-w-0 font-medium wrap-anywhere">
                            @if ($text === '')
                                {{ $step->title }}
                            @else
                                <button type="button" data-step-toggle class="cursor-pointer rounded-sm text-start hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
                                    x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="run-step-text-{{ $step->id }}">
                                    {{ $step->title }}
                                    <x-filament::icon icon="lucide-chevron-down" class="inline size-3.5 text-gray-500 transition dark:text-gray-400" x-bind:class="open && 'rotate-180'" />
                                </button>
                            @endif
                        </h4>
                        @if ($current)
                            <x-filament::badge size="sm" color="primary" aria-current="step">{{ __('sequences::progress.current') }}</x-filament::badge>
                        @endif
                        <span class="text-xs text-gray-500 max-sm:basis-full sm:ms-auto dark:text-gray-400">
                            @if ($outcome)
                                {{ __('sequences::progress.'.$outcome->reason) }}@if (! $found) · {{ $outcome->occurred_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}@if ($outcome->actor_id) · <span data-step-actor>{{ $members[$outcome->actor_id] ?? __('sequences::sequences.former_member') }}</span>@endif @endif
                            @else
                                <time datetime="{{ $date->planned_at->toIso8601String() }}">{{ __('sequences::progress.'.($current || $active->ended_at ? 'planned' : 'forecast')) }} · {{ $date->planned_at->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')) }}</time>
                            @endif
                        </span>
                    </div>
                    @if ($found)
                        <p data-step-found class="mt-0.5 wrap-anywhere text-gray-600 dark:text-gray-300">{{ $found }}</p>
                    @endif
                    <p class="sequence-hint mt-1 flex flex-wrap gap-x-2">
                        <span>{{ implode(' · ', array_filter([$step->label(), $members[$active->assignee($step)] ?? __('sequences::sequences.former_member'), $step->gap ? Step::describeWait($step->gap, $step->unit) : null])) }}</span>
                        @if ($outcome)
                            <time class="max-sm:basis-full sm:ms-auto" datetime="{{ $date->planned_at->toIso8601String() }}">{{ __('sequences::progress.planned') }} · {{ $date->planned_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                        @endif
                        @if (! $date->original_at->equalTo($date->planned_at))
                            <span @class(['max-sm:basis-full', 'sm:ms-auto' => ! $outcome])>{{ __('sequences::progress.original') }} · {{ $date->original_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</span>
                        @endif
                    </p>
                    @if ($text !== '')
                        <div id="run-step-text-{{ $step->id }}" x-cloak x-show="open" class="mt-3">{!! $text !!}</div>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>
