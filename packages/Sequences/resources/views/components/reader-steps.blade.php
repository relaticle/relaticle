@use('Relaticle\Sequences\Data\Conversation')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\StepFiles')
@use('Relaticle\Sequences\Data\Variable')

@php($named = static fn (string $path): string => Variable::describe($path, ($variables[$path] ?? null)?->label))
@php($links = StepFiles::ofSequence($sequence->id))

@if ($definition->steps === [])
    <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-list-ordered" :heading="__('sequences::library.no_steps')" />
@else
    <p class="sequence-hint">{{ collect($definition->days)->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ') }} · {{ $definition->startsAt }} – {{ $definition->endsAt }} · {{ str_replace('_', ' ', $definition->timezone) }}</p>
    <ol class="grid gap-3">
        @foreach (Conversation::steps($definition, $definition->steps) as $step)
            <li wire:key="read-{{ $step->id }}" data-read-step="{{ $step->id }}" class="sequence-card flex items-start gap-3 p-4">
                <span class="sequence-marker mt-0.5 size-8! rounded-lg!"><x-filament::icon :icon="Step::ICONS[$step->kind]" class="size-4" /></span>
                <div class="min-w-0 flex-1 space-y-2">
                    <div>
                        <p class="sequence-hint">{{ __('sequences::editor.step', ['number' => $loop->iteration]) }} · {{ $step->label() }} · {{ $step->gap || ! $loop->first ? Step::describeWait($step->gap, $step->unit) : __('sequences::authority.timing_start') }}</p>
                        <h3 class="text-base font-semibold wrap-anywhere">{{ $step->title }}</h3>
                    </div>
                    @if ($step->notes)
                        <p class="whitespace-pre-wrap wrap-anywhere text-gray-600 dark:text-gray-300">{{ $step->notes }}</p>
                    @endif
                    @if ($step->subject !== '')
                        <p class="font-medium wrap-anywhere"><span class="sr-only">{{ __('sequences::variables.subject') }}:</span> {!! Variable::chips(e($step->subject), $named) !!}</p>
                    @endif
                    @if ($step->body !== '')
                        <div class="sequence-text wrap-anywhere">{!! Variable::chips($links->shown($step->body), $named) !!}</div>
                    @endif
                    <x-sequences::files :files="$step->attachments" :$links />
                    @foreach ($writes[$step->id] ?? [] as $write)
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span>{{ $write['label'] }}</span>
                            <x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0 self-center text-gray-400" />
                            <span class="font-medium">{{ $write['text'] ?? __('sequences::record.cleared') }}</span>
                        </p>
                    @endforeach
                    <p class="sequence-hint flex items-center gap-1"><x-filament::icon icon="lucide-user-round" class="size-3.5 shrink-0" />{{ $step->assigneeId ? $members->get($step->assigneeId, __('sequences::sequences.former_member')) : __('sequences::editor.owner') }}</p>
                </div>
            </li>
        @endforeach
    </ol>
@endif
