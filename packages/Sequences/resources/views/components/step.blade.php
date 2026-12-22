@use('Relaticle\Sequences\Data\Step')

@php
    $label = __('sequences::editor.step', ['number' => $index + 1]);
    $mode = Step::describe($step['kind'], $step['mode'] ?? 'reminder');
    $record = Step::writesRecord($step['kind']);
    $unattended = ($step['mode'] ?? 'reminder') !== 'reminder';
@endphp

<div data-sequence-step="{{ $id }}" wire:key="step-{{ $id }}" wire:sort:item="{{ $id }}"
    x-bind:class="detail && !preview && selected !== '{{ $id }}' && 'max-sm:hidden'"
    x-on:focusin="selected = '{{ $id }}'" x-on:click="selected = '{{ $id }}'"
    x-on:keydown.alt.arrow-up.prevent="remember($event.target); $wire.moveStep('{{ $id }}', {{ $index - 1 }})"
    x-on:keydown.alt.arrow-down.prevent="remember($event.target); $wire.moveStep('{{ $id }}', {{ $index + 1 }})">
    <div wire:key="timing-{{ $id }}-{{ $index ? 'wait' : 'start' }}" class="relative flex justify-center py-4" x-data="{ timing: false }">
        <div @class(['absolute bottom-0 w-px bg-gray-300 dark:bg-white/20', 'top-0' => $index, 'top-1/2' => ! $index])></div>
        <div class="relative flex min-h-8 items-center gap-0.5 rounded-lg border border-gray-200 bg-white px-1 text-xs text-gray-600 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
            @if ($index)
                <div x-show="!preview" x-bind:class="detail && 'max-sm:hidden'" class="me-0.5 border-e border-gray-200 pe-0.5 dark:border-white/10">
                    @include('sequences::components.add-step', ['position' => $index, 'append' => false])
                </div>
            @else
                <button type="button" data-start-timing class="sequence-tool" x-show="!timing && !Number($wire.steps['{{ $id }}'].gap)" x-bind:disabled="preview"
                    title="{{ __('sequences::editor.change_start') }}" x-on:click="timing = true; $nextTick(() => document.getElementById('gap-{{ $id }}').select())">
                    <x-filament::icon icon="lucide-play" /> {{ __('sequences::editor.starts_now') }}
                </button>
            @endif
            <div class="flex items-center gap-1 ps-1" @unless ($index) x-cloak x-on:focusin="timing = true" x-show="timing || Number($wire.steps['{{ $id }}'].gap)" @endunless>
                <x-filament::icon icon="lucide-clock-3" class="size-3.5 text-gray-500 dark:text-gray-400" />
                <label for="gap-{{ $id }}">{{ $index ? __('sequences::editor.wait') : __('sequences::editor.start_after') }}</label>
                <input type="number" id="gap-{{ $id }}" wire:model="steps.{{ $id }}.gap" min="0" max="365" x-bind:disabled="preview"
                    class="h-7 w-10 [appearance:textfield] rounded-md border-0 bg-transparent px-1 text-center text-xs font-medium text-gray-950 tabular-nums hover:bg-gray-950/5 focus:ring-0 focus:outline-2 focus:outline-offset-0 focus:outline-primary-500 dark:text-white dark:hover:bg-white/10 pointer-coarse:h-9 [&::-webkit-inner-spin-button]:appearance-none" />
                <select wire:model="steps.{{ $id }}.unit" aria-label="{{ __('sequences::editor.unit') }}" x-bind:disabled="preview" class="sequence-select">
                    @foreach (Step::UNITS as $unit)
                        <option value="{{ $unit }}" x-text="Number($wire.steps['{{ $id }}'].gap) === 1 ? @js(trans_choice('sequences::editor.'.$unit, 1)) : @js(trans_choice('sequences::editor.'.$unit, 2))">{{ trans_choice('sequences::editor.'.$unit, (int) $step['gap']) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <article class="group/step rounded-xl bg-white shadow-xs ring-1 dark:bg-gray-900"
        x-bind:class="selected === '{{ $id }}' ? 'ring-primary-500' : 'ring-gray-200 dark:ring-white/10'">
        <div class="flex min-h-12 items-center gap-2 border-b border-gray-100 px-4 dark:border-white/10">
            <span class="sequence-marker">
                <x-filament::icon :icon="Step::ICONS[$step['kind']]" class="size-3.5" />
            </span>
            <h2 class="shrink-0 font-medium">{{ $label }}</h2>
            <span class="me-auto truncate text-gray-500 dark:text-gray-400">{{ $mode }}</span>
            <div class="-me-2 flex shrink-0 items-center" x-show="!preview">
                <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-grip-vertical" :label="__('sequences::editor.move')" data-handle wire:sort:handle id="handle-{{ $id }}"
                    aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown" x-bind:class="detail && 'max-sm:hidden!'" class="m-0 cursor-grab touch-none active:cursor-grabbing" />
                <x-filament::dropdown placement="bottom-end" width="w-48" shift size>
                    <x-slot name="trigger">
                        <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-ellipsis-vertical" class="m-0" data-step-actions :label="__('sequences::editor.actions')" />
                    </x-slot>
                    <div class="fi-dropdown-list" data-step-menu>
                        @if ($index > 0)
                            <x-filament::dropdown.list.item icon="lucide-arrow-up" wire:click="moveStep('{{ $id }}', {{ $index - 1 }})">{{ __('sequences::editor.up') }}</x-filament::dropdown.list.item>
                        @endif
                        @if ($index < count($order) - 1)
                            <x-filament::dropdown.list.item icon="lucide-arrow-down" wire:click="moveStep('{{ $id }}', {{ $index + 1 }})">{{ __('sequences::editor.down') }}</x-filament::dropdown.list.item>
                        @endif
                        <x-filament::dropdown.list.item icon="lucide-copy" wire:click="duplicateStep('{{ $id }}')">{{ __('sequences::editor.duplicate') }}</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item icon="lucide-trash-2" color="danger" wire:click="removeStep('{{ $id }}')">{{ __('sequences::editor.remove') }}</x-filament::dropdown.list.item>
                    </div>
                </x-filament::dropdown>
            </div>
        </div>
        <button type="button" id="summary-{{ $id }}" x-bind:hidden="detail || preview" class="flex w-full items-center justify-between px-4 py-3 text-start font-medium sm:hidden"
            x-on:click="select('{{ $id }}')">
            <span class="truncate" x-text="$wire.steps['{{ $id }}'].title || @js(__('sequences::editor.title'))"></span>
            <x-filament::icon icon="lucide-chevron-right" class="size-4 shrink-0" />
        </button>
        <div x-bind:class="!detail && !preview && 'max-sm:hidden'">
            <div class="px-4">
                <label class="flex items-center gap-3 border-b border-gray-100 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400" x-bind:hidden="preview">
                    <span class="w-14 shrink-0">{{ __('sequences::editor.title') }}</span>
                    <input id="title-{{ $id }}" data-writing data-step-title wire:model="steps.{{ $id }}.title" maxlength="255"
                        class="h-11 min-w-0 grow border-0 bg-transparent p-0 text-sm font-medium text-gray-950 focus:ring-0 focus:outline-none dark:text-white" />
                </label>
                <div x-cloak x-show="preview" @class(['flex min-h-11 items-center gap-3 py-2', 'border-b border-gray-100 dark:border-white/10' => in_array($step['kind'], ['email', 'note', 'update'], true)])>
                    <span class="sequence-hint w-14 shrink-0">{{ __('sequences::editor.title') }}</span>
                    <p class="min-w-0 font-medium wrap-anywhere" x-text="$wire.steps['{{ $id }}'].title"></p>
                </div>
                @if (in_array($step['kind'], ['email', 'note'], true))
                    @foreach ($step['kind'] === 'note' ? ['body' => true] : ['subject' => false, 'body' => true] as $field => $rich)
                        <div id="{{ $field }}-{{ $id }}" data-sequence-field="{{ $field }}" wire:key="{{ $field }}-{{ $id }}"
                            x-load x-load-src="{{ Vite::asset('packages/Sequences/resources/js/sequence-editor.js') }}"
                            x-data="sequenceField({
                                step: '{{ $id }}', field: '{{ $field }}', rich: @js($rich), variables: () => variablesFor('{{ $id }}'), scopes,
                                placeholder: @js($step['kind'] === 'note' ? __('sequences::record.note_placeholder') : __('sequences::variables.'.$field.'_placeholder')),
                                texts: { ...fieldTexts, label: @js($step['kind'] === 'note' ? __('sequences::record.note_body') : __('sequences::variables.'.$field)) },
                            })"
                            x-effect="setEditable(!preview)" x-on:step-moved.window="refresh()" x-on:select-step.window="refresh()" x-on:click.outside="picking = false"
                            @if ($rich) x-bind:class="preview && !$wire.steps['{{ $id }}'].notes && 'border-b-0!'" @endif
                            @class(['relative border-b border-gray-100 last:border-b-0 dark:border-white/10', 'flex flex-wrap items-center gap-x-3' => ! $rich])>
                            @unless ($rich)
                                <span class="sequence-hint w-14 shrink-0" x-on:click="focusEditor()">{{ __('sequences::variables.subject') }}</span>
                            @endunless
                            <div x-ref="editor" wire:ignore data-{{ $field }}="{{ $id }}" @if ($rich) x-bind:class="preview && 'pb-4!'" @endif @class(['min-w-0 text-sm', 'flex-1 py-3 font-medium' => ! $rich, 'min-h-10 pt-4 pb-1' => $rich])></div>
                            @include('sequences::components.variable-picker', $step['kind'] === 'email' ? [] : ['templates' => collect()])
                        </div>
                    @endforeach
                @endif
                @if ($step['kind'] === 'update')
                    @include('sequences::components.record-change-editor')
                @endif
                @unless ($record)
                <div class="relative flex items-start gap-2" x-bind:hidden="preview">
                    <textarea id="notes-{{ $id }}" data-writing wire:model="steps.{{ $id }}.notes" rows="2" maxlength="10000"
                        aria-label="{{ __('sequences::editor.notes') }}" placeholder="{{ __('sequences::editor.notes') }}"
                        @class(['field-sizing-content block w-full min-w-0 resize-none border-0 bg-transparent px-0 py-3 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400', 'min-h-16' => $step['kind'] !== 'email'])></textarea>
                    @if ($writing !== 'unavailable')
                        <div class="shrink-0 pt-2" x-bind:class="selected !== '{{ $id }}' && 'invisible group-hover/step:visible'">@include('sequences::components.writing-popover', ['part' => 'trigger', 'labelled' => false, 'field' => 'notes'])</div>
                        @include('sequences::components.writing-popover', ['part' => 'popover', 'field' => 'notes'])
                    @endif
                </div>
                <p x-cloak x-show="preview && $wire.steps['{{ $id }}'].notes" class="py-4 whitespace-pre-wrap wrap-anywhere" x-text="$wire.steps['{{ $id }}'].notes"></p>
                @endunless
            </div>
            <div class="flex min-h-10 flex-wrap items-center gap-x-6 rounded-b-xl border-t border-gray-100 bg-gray-50/80 px-4 py-2 text-xs text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                @if ($unattended)
                    <p data-record-step-hint class="flex w-full items-center gap-1.5 py-1"><x-filament::icon icon="lucide-shield-check" class="size-4 shrink-0" />{{ __($step['mode'] === 'draft' ? 'sequences::authority.mode_draft' : 'sequences::record.editor_hint') }}</p>
                @endif
                @if (! $record)
                <label class="flex min-w-0 items-center gap-1" title="{{ __('sequences::editor.assignee') }}">
                    <x-filament::icon icon="lucide-user-round" class="size-3.5 shrink-0 text-gray-500 dark:text-gray-400" />
                    <select wire:model="steps.{{ $id }}.assignee_id" aria-label="{{ __('sequences::editor.assignee') }}" x-bind:disabled="preview" class="sequence-select max-w-56">
                        <option value="">{{ __('sequences::editor.owner') }}</option>
                        @if ($step['assignee_id'] && ! $members->has($step['assignee_id']))
                            <option value="{{ $step['assignee_id'] }}" disabled>{{ __('sequences::sequences.former_member') }}</option>
                        @endif
                        @foreach ($members as $memberId => $name)
                            <option value="{{ $memberId }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex items-center gap-1" title="{{ __('sequences::editor.policy') }}">
                    <x-filament::icon icon="lucide-alarm-clock" class="size-3.5 shrink-0 text-gray-500 dark:text-gray-400" />
                    <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ __('sequences::editor.policy') }}</span>
                    <select wire:model="steps.{{ $id }}.policy" aria-label="{{ __('sequences::editor.policy') }}" x-bind:disabled="preview" class="sequence-select max-w-56">
                        @foreach (Step::POLICIES as $policy)
                            <option value="{{ $policy }}" @disabled($policy === 'expire' && $index === count($order) - 1)>{{ __('sequences::editor.'.$policy) }}</option>
                        @endforeach
                    </select>
                </label>
                @endif
            </div>
        </div>
    </article>
</div>
