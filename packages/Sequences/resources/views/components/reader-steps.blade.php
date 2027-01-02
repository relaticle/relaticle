@use('Relaticle\Sequences\Data\Conversation')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\StepFiles')
@use('Relaticle\Sequences\Data\Trigger')
@use('Relaticle\Sequences\Data\Variable')

@php
    $named = static fn (string $path): string => Variable::describe($path, ($variables[$path] ?? null)?->label);
    $links = StepFiles::ofSequence($sequence->id);
    $held = in_array($entry, ['fallback', 'blocked'], true);
@endphp

@if ($definition->steps === [])
    <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-list-ordered" :heading="__('sequences::library.no_steps')" />
@else
    <p class="sequence-hint flex items-start gap-2">
        <x-filament::icon icon="lucide-calendar-clock" class="size-4 shrink-0" />
        <span><span class="sr-only">{{ __('sequences::editor.schedule') }}:</span> {{ collect($definition->days)->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ') }} · {{ $definition->startsAt }} – {{ $definition->endsAt }} · {{ str_replace('_', ' ', $definition->timezone) }}</span>
    </p>
    <div>
        <section data-read-entry="{{ $entry }}" class="sequence-card flex min-h-11 items-center gap-2 px-3 py-2 text-gray-600 sm:px-4 dark:text-gray-300">
            <x-filament::icon :icon="$held ? 'lucide-triangle-alert' : 'lucide-play'" @class(['size-4 shrink-0', 'text-warning-600 dark:text-warning-400' => $held]) />
            <div class="min-w-0 flex-1 wrap-anywhere">
                <h2 class="font-medium text-gray-950 dark:text-white"><span class="sr-only">{{ __('sequences::trigger.heading') }}</span> {{ $definition->trigger?->summary($sequence->workspace_id) ?? __('sequences::trigger.manual') }}</h2>
                @if ($entry !== 'none')
                    <p class="mt-1"><x-sequences::entry-state :state="$entry" /></p>
                    @if (! $sequence->enabled && $entry !== Trigger::OFF)
                        <p class="mt-1 text-xs font-medium text-warning-700 dark:text-warning-400">{{ __('sequences::trigger.waiting') }}</p>
                    @endif
                @endif
            </div>
        </section>
        <ol>
            @foreach (Conversation::steps($definition, $definition->steps) as $step)
                @php($facts = $step->isRecordStep() ? [] : array_filter([
                    'lucide-send' => $step->kind === 'email' ? [__('sequences::editor.mode'), __('sequences::editor.mode_'.$step->mode)] : null,
                    'lucide-user-round' => [__('sequences::editor.assignee'), $step->assigneeId ? $members->get($step->assigneeId, __('sequences::sequences.former_member')) : __('sequences::editor.owner')],
                    'lucide-alarm-clock' => [__('sequences::editor.policy'), $step->policy === 'ask' ? __('sequences::library.overdue_ask') : Step::describePolicy($step->policy, $step->mode, $definition->steps[$loop->index + 1]->mode ?? null)],
                ]))
                <li wire:key="read-{{ $step->id }}" data-read-step="{{ $step->id }}">
                    <div class="relative flex justify-center py-3 before:absolute before:inset-y-0 before:w-px before:bg-gray-300 dark:before:bg-white/20">
                        <p class="relative flex min-h-8 min-w-0 items-center gap-1 rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-600 pointer-coarse:text-sm dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                            <x-filament::icon icon="lucide-clock-3" class="size-3.5 shrink-0 text-gray-500 dark:text-gray-400" />
                            <span>{{ __('sequences::editor.'.match (true) { $loop->first => $step->gap ? 'first_after' : 'first_starts', default => $step->gap ? 'wait' : 'starts' }) }}
                                <span class="font-medium text-gray-950 dark:text-white">{{ $step->gap ? $step->gap.' '.trans_choice('sequences::editor.'.$step->unit, $step->gap) : __('sequences::editor.right_away') }}</span></span>
                        </p>
                    </div>
                    <article class="sequence-card">
                        <div @class(['flex items-start gap-3 px-4 pt-3', 'pb-2' => $step->kind === 'task' && ! $step->notes])>
                            <span class="sequence-marker mt-0.5 size-8! rounded-lg!"><x-filament::icon :icon="Step::ICONS[$step->kind]" class="size-4" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="sequence-hint"><span class="font-medium text-gray-700 dark:text-gray-200">{{ __('sequences::editor.step', ['number' => $loop->iteration]) }}</span> · {{ $step->label() }}</p>
                                <h2 class="py-1 text-base font-semibold wrap-anywhere">{{ $step->title }}</h2>
                            </div>
                        </div>
                        <div class="divide-y divide-gray-100 px-4 sm:ps-15 pointer-coarse:text-base dark:divide-white/10">
                            @if ($step->kind === 'email')
                                <div class="flex flex-wrap items-center gap-x-3">
                                    <p class="sequence-hint shrink-0 max-sm:me-auto max-sm:py-2.5">{{ __('sequences::variables.subject') }}</p>
                                    <p @class(['min-w-0 flex-1 py-3 wrap-anywhere max-sm:order-1 max-sm:basis-full max-sm:pt-0', 'font-medium' => $step->subject !== '', 'text-gray-500 dark:text-gray-400' => $step->subject === ''])>{!! $step->subject === '' ? e(__('sequences::variables.subject_missing')) : Variable::chips(e($step->subject), $named) !!}</p>
                                    @if (Conversation::continues($definition, $definition->steps, $step->id))
                                        <x-filament::badge size="sm" color="gray" class="shrink-0">{{ __('sequences::mail.compose.same_conversation') }}</x-filament::badge>
                                    @endif
                                </div>
                            @endif
                            @if (in_array($step->kind, ['email', 'note'], true))
                                <div class="space-y-2 py-3">
                                    @if ($step->body !== '')
                                        <div class="sequence-text">{!! Variable::chips($links->shown($step->body), $named) !!}</div>
                                    @else
                                        <p class="text-gray-500 dark:text-gray-400">{{ __($step->kind === 'note' ? 'sequences::record.note_missing' : 'sequences::variables.body_missing') }}</p>
                                    @endif
                                    @if ($step->kind === 'email' && $step->isUnattended())
                                        <div data-step-ending class="sequence-hint space-y-0.5">
                                            @if ($definition->signature)
                                                <p>{{ __('sequences::mail.compose.signature') }}</p>
                                            @endif
                                            <p class="underline">{{ __('sequences::mail.unsubscribe.'.$definition->unsubscribe) }}</p>
                                        </div>
                                    @endif
                                    <x-sequences::files :files="$step->attachments" :$links />
                                </div>
                            @endif
                            @if ($step->kind === 'update')
                                <div class="space-y-1 py-3">
                                    <x-sequences::read-changes :entity="$step->entity" :changes="$writes[$step->id]" />
                                </div>
                            @endif
                            @if ($step->notes && ! $step->isRecordStep())
                                <div class="space-y-1 py-3">
                                    @if ($step->kind === 'email')
                                        <p class="sequence-hint">{{ __('sequences::editor.instructions') }}</p>
                                    @endif
                                    <p class="whitespace-pre-wrap wrap-anywhere">{{ $step->notes }}</p>
                                </div>
                            @endif
                        </div>
                        <div class="space-y-2 border-t border-gray-100 px-4 py-3 text-xs text-gray-600 sm:ps-15 pointer-coarse:text-sm dark:border-white/10 dark:text-gray-300">
                            @if ($facts)
                                <dl class="flex flex-wrap gap-x-6 gap-y-2 max-sm:flex-col">
                                    @foreach ($facts as $icon => [$label, $value])
                                        <div class="flex min-w-0 items-start gap-1.5">
                                            <x-filament::icon :$icon class="mt-px size-3.5 shrink-0 text-gray-500 pointer-coarse:mt-[3px] dark:text-gray-400" />
                                            <dt @class(['shrink-0 text-gray-500 dark:text-gray-400', 'sm:sr-only' => $icon === 'lucide-user-round'])>{{ $label }}</dt>
                                            <dd class="min-w-0 font-medium wrap-anywhere text-gray-950 dark:text-white">{{ $value }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                            @if ($step->isUnattended())
                                <p class="flex items-start gap-1.5"><x-filament::icon icon="lucide-shield-check" class="size-4 shrink-0 pointer-coarse:mt-0.5" />{{ __($step->isRecordStep() ? 'sequences::record.editor_hint' : 'sequences::editor.'.$step->mode.'_hint') }}</p>
                            @endif
                        </div>
                    </article>
                </li>
            @endforeach
        </ol>
    </div>
@endif
