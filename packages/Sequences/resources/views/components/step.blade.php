@use('Relaticle\Sequences\Data\Step')

@php
    $label = __('sequences::editor.step', ['number' => $index + 1]);
    $mode = Step::describe($step['kind'], $step['mode'] ?? 'reminder');
    $record = Step::writesRecord($step['kind']);
    $unattended = ($step['mode'] ?? 'reminder') !== 'reminder';
    $nextMode = $steps[$order[$index + 1] ?? '']['mode'] ?? null;
@endphp

<div data-sequence-step="{{ $id }}" wire:key="step-{{ $id }}" wire:sort:item="{{ $id }}"
    x-bind:class="detail && !preview && selected !== '{{ $id }}' && 'max-sm:hidden'"
    x-on:focusin="selected = '{{ $id }}'" x-on:click="selected = '{{ $id }}'; fresh = fresh.filter(id => id !== '{{ $id }}')"
    x-on:keydown.alt.arrow-up.prevent="preview || (remember($event.target), $wire.moveStep('{{ $id }}', {{ $index - 1 }}))"
    x-on:keydown.alt.arrow-down.prevent="preview || (remember($event.target), $wire.moveStep('{{ $id }}', {{ $index + 1 }}))">
    <div wire:key="timing-{{ $id }}-{{ $index ? 'wait' : 'start' }}" class="relative flex justify-center py-3">
        <div class="absolute inset-y-0 w-px bg-gray-300 dark:bg-white/20"></div>
        <div class="relative flex min-w-0 items-center gap-1.5">
            @if ($index)
                <div x-bind:hidden="preview" x-bind:class="detail && 'max-sm:hidden'" class="rounded-lg border border-gray-200 bg-white sm:absolute sm:end-full sm:me-1.5 dark:border-white/10 dark:bg-gray-900">
                    @include('sequences::components.add-step', ['position' => $index, 'append' => false])
                </div>
            @endif
            <div class="flex min-h-8 min-w-0 items-center gap-0.5 rounded-lg border border-gray-200 bg-white px-1 text-xs text-gray-600 pointer-coarse:text-base dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                <x-sequences::wait :path="'steps.'.$id" :id="'gap-'.$id" :first="$index === 0" disabled="preview" />
            </div>
        </div>
    </div>

    <article class="sequence-card group/step" x-data="{ folded: false }"
        x-on:select-step.window="if ($event.detail.id === '{{ $id }}') folded = false"
        x-bind:class="(selected === '{{ $id }}' && !preview || fresh.includes('{{ $id }}')) && 'ring-primary-500'">
        <div class="flex items-start gap-3 px-4 pt-3 max-sm:pb-2" x-bind:class="(preview ? @js($step['kind'] === 'task') && !$wire.steps['{{ $id }}'].notes : folded) && 'sm:pb-2'">
            <span class="sequence-marker mt-0.5 size-8! rounded-lg!">
                <x-filament::icon :icon="Step::ICONS[$step['kind']]" class="size-4" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="heading-{{ $id }}" tabindex="-1" class="sequence-hint outline-none"><span class="font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span> · {{ $mode }}
                    <span x-cloak x-show="fresh.includes('{{ $id }}')" data-just-changed class="chat-chip ms-1">{{ __('sequences::editor.just_changed') }}</span>
                </h2>
                <input id="title-{{ $id }}" data-writing data-step-title wire:model="steps.{{ $id }}.title" maxlength="255"
                    aria-label="{{ __('sequences::editor.title') }}" placeholder="{{ __('sequences::editor.title') }}" x-bind:hidden="preview" x-bind:class="!detail && 'max-sm:hidden'"
                    class="-mx-1.5 block h-8 text-ellipsis w-[calc(100%+0.75rem)] rounded-md border-0 bg-transparent px-1.5 text-base font-semibold text-gray-950 hover:bg-gray-950/5 focus:bg-transparent focus:ring-0 focus:outline-2 focus:-outline-offset-2 focus:outline-primary-500 dark:text-white dark:hover:bg-white/5" />
                <p hidden x-bind:hidden="!preview" class="py-1 text-base font-semibold wrap-anywhere" x-text="$wire.steps['{{ $id }}'].title || @js(__('sequences::editor.title'))"></p>
                <button type="button" id="summary-{{ $id }}" x-bind:hidden="detail || preview" class="flex min-h-8 w-full items-center gap-2 text-start text-base font-semibold sm:hidden"
                    x-on:click="select('{{ $id }}', false)">
                    <span class="line-clamp-3 min-w-0 pe-5 wrap-anywhere">
                        <span x-text="$wire.steps['{{ $id }}'].title || @js(__('sequences::editor.title'))"></span><span class="relative"><x-filament::icon icon="lucide-chevron-right" class="absolute start-1 top-1/2 size-4 -translate-y-1/2 text-gray-500 dark:text-gray-400" /></span>
                    </span>
                </button>
            </div>
            <div class="-me-2 flex shrink-0 items-center" x-bind:hidden="preview">
                <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-chevron-down" :label="$label" data-fold-step aria-controls="content-{{ $id }}" x-bind:aria-expanded="!folded"
                    x-on:click="folded = !folded" x-bind:class="folded && '[&>svg]:-rotate-90'" class="m-0 max-sm:hidden! [&>svg]:transition" />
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
        <div id="content-{{ $id }}"
            x-bind:class="{ 'max-sm:hidden': !detail && !preview, 'sm:hidden': folded && !preview }">
            <div class="px-4 sm:ps-15">
                @if (in_array($step['kind'], ['email', 'note'], true))
                    @foreach ($step['kind'] === 'note' ? ['body' => true] : ['subject' => false, 'body' => true] as $field => $rich)
                        <div id="{{ $field }}-{{ $id }}" data-sequence-field="{{ $field }}" wire:key="{{ $field }}-{{ $id }}"
                            x-load x-load-src="{{ Vite::asset('packages/Sequences/resources/js/sequence-editor.js') }}"
                            x-data="sequenceField({
                                step: '{{ $id }}', field: '{{ $field }}', rich: @js($rich), variables: () => variablesFor('{{ $id }}'), scopes,
                                answered: () => answers('{{ $id }}'), media: @js($step['kind'] === 'email') ? media : null,
                                placeholder: @js($step['kind'] === 'note' ? __('sequences::record.note_placeholder') : __('sequences::variables.'.$field.'_placeholder')),
                                texts: {
                                    ...fieldTexts, label: @js($step['kind'] === 'note' ? __('sequences::record.note_body') : __('sequences::variables.'.$field)),
                                    missing: @js($step['kind'] === 'note' ? __('sequences::record.note_missing') : __('sequences::variables.'.$field.'_missing')),
                                },
                            })"
                            x-effect="setEditable(!preview && tab === 'steps')" x-on:step-moved.window="refresh()" x-on:select-step.window="refresh()" x-on:click.outside="picking = false; linking = null; writing = null"
                            @if ($rich) x-bind:class="{ 'border-b-0!': preview && !$wire.steps['{{ $id }}'].notes, 'not-has-[[data-step-ending],[data-step-files]]:pb-3': preview }" @endif
                            @class(['relative border-b border-gray-100 last:border-b-0 dark:border-white/10', 'flex flex-wrap items-center gap-x-3' => ! $rich])>
                            @unless ($rich)
                                <span class="sequence-hint shrink-0 max-sm:me-auto max-sm:py-2.5" x-on:click="focusEditor()">{{ __('sequences::variables.subject') }}</span>
                            @endunless
                            <div x-ref="editor" wire:ignore x-on:click="showChip()" data-{{ $field }}="{{ $id }}" x-bind:class="{ 'min-h-0!': preview, 'sequence-answer': isAnswer() }" @class(['min-w-0 text-sm pointer-coarse:text-base', 'flex-1 py-3 font-medium max-sm:order-1 max-sm:basis-full max-sm:pt-0' => ! $rich, 'pt-4 pb-1 min-h-10' => $rich && $step['kind'] === 'email', 'pt-3 pb-1' => $step['kind'] === 'note'])></div>
                            @if ($rich && $step['kind'] === 'email')
                                @if ($unattended)
                                    <div data-step-ending class="sequence-hint space-y-0.5 pt-1 pb-3">
                                        <p x-show="$wire.settings.signature">{{ __('sequences::mail.compose.signature') }}</p>
                                        <p class="underline" x-text="@js(__('sequences::mail.unsubscribe'))[$wire.settings.unsubscribe]"></p>
                                    </div>
                                @endif
                                <x-sequences::files :files="$step['attachments']" :links="$links" :removable="$id" class="pt-1 pb-3" />
                            @elseif (! $rich)
                                <span x-cloak x-show="answers('{{ $id }}')" data-same-conversation class="shrink-0"><x-filament::badge size="sm" color="gray">{{ __('sequences::mail.compose.same_conversation') }}</x-filament::badge></span>
                            @endif
                            @include('sequences::components.variable-picker', $step['kind'] === 'email' ? [] : ['templates' => collect()])
                        </div>
                    @endforeach
                @endif
                @if ($step['kind'] === 'update')
                    @include('sequences::components.record-change-editor')
                @endif
                @unless ($record)
                @if ($step['kind'] === 'email')
                    <label for="notes-{{ $id }}" class="sequence-hint block pt-3" x-bind:hidden="preview && !$wire.steps['{{ $id }}'].notes">{{ __('sequences::editor.instructions') }}</label>
                @endif
                <div x-bind:hidden="preview">
                    <textarea id="notes-{{ $id }}" data-writing wire:model="steps.{{ $id }}.notes" rows="{{ $step['kind'] === 'email' ? 1 : 2 }}" maxlength="10000"
                        aria-label="{{ __('sequences::editor.notes') }}" placeholder="{{ __($step['kind'] === 'email' ? 'sequences::editor.email_notes' : 'sequences::editor.notes') }}"
                        @class(['field-sizing-content block w-full min-w-0 resize-none border-0 bg-transparent px-0 pb-3 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400', 'pt-1' => $step['kind'] === 'email', 'pt-3' => $step['kind'] !== 'email'])></textarea>
                </div>
                <p hidden x-bind:hidden="!preview || !$wire.steps['{{ $id }}'].notes" @class(['whitespace-pre-wrap wrap-anywhere pointer-coarse:text-base', 'pt-1 pb-3' => $step['kind'] === 'email', 'py-3' => $step['kind'] !== 'email']) x-text="$wire.steps['{{ $id }}'].notes"></p>
                @endunless
            </div>
            <div class="flex min-h-10 flex-wrap items-center gap-x-6 gap-y-1 rounded-b-xl border-t border-gray-100 px-4 py-1.5 sm:ps-15 text-xs pointer-coarse:text-sm text-gray-600 dark:border-white/10 dark:text-gray-300">
                @if ($step['kind'] === 'email' && ($synced || $unattended))
                    <label class="flex min-w-0 flex-wrap items-center gap-x-2" wire:key="mode-{{ $id }}-{{ $loads }}">
                        <x-filament::icon icon="lucide-send" class="-me-1 size-3.5 shrink-0 max-[22rem]:hidden text-gray-500 dark:text-gray-400" />
                        <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ __('sequences::editor.mode') }}</span>
                        <select data-step-mode aria-label="{{ __('sequences::editor.mode') }}" x-bind:disabled="preview" wire:change="setMode('{{ $id }}', $event.target.value)" class="sequence-select -ms-1">
                            @foreach (Step::MODES as $choice)
                                <option value="{{ $choice }}" @selected($step['mode'] === $choice) @disabled(! $synced && $choice !== 'reminder')>{{ __('sequences::editor.mode_'.$choice) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if (! $record)
                <label class="flex min-w-0 flex-wrap items-center gap-x-2" title="{{ __('sequences::editor.assignee') }}">
                    <x-filament::icon icon="lucide-user-round" class="size-3.5 shrink-0 max-sm:-me-1 max-[22rem]:hidden text-gray-500 dark:text-gray-400" />
                    <span class="shrink-0 text-gray-500 sm:hidden dark:text-gray-400">{{ __('sequences::editor.assignee') }}</span>
                    <select wire:model="steps.{{ $id }}.assignee_id" aria-label="{{ __('sequences::editor.assignee') }}" x-bind:disabled="preview" class="sequence-select -ms-1 sm:max-w-56">
                        <option value="">{{ __('sequences::editor.owner') }}</option>
                        @if ($step['assignee_id'] && ! $members->has($step['assignee_id']))
                            <option value="{{ $step['assignee_id'] }}" disabled>{{ __('sequences::sequences.former_member') }}</option>
                        @endif
                        @foreach ($members as $memberId => $name)
                            <option value="{{ $memberId }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex min-w-0 flex-wrap items-center gap-x-2" title="{{ __('sequences::editor.policy') }}">
                    <x-filament::icon icon="lucide-alarm-clock" class="-me-1 size-3.5 shrink-0 max-[22rem]:hidden text-gray-500 dark:text-gray-400" />
                    <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ __('sequences::editor.policy') }}</span>
                    <select wire:model="steps.{{ $id }}.policy" aria-label="{{ __('sequences::editor.policy') }}" x-bind:disabled="preview" class="sequence-select -ms-1">
                        @foreach (Step::POLICIES as $policy)
                            <option value="{{ $policy }}">{{ Step::describePolicy($policy, $step['mode'] ?? 'reminder', $nextMode) }}</option>
                        @endforeach
                    </select>
                </label>
                @endif
                @if ($unattended)
                    <p data-record-step-hint class="flex w-full items-start gap-1.5 py-1"><x-filament::icon icon="lucide-shield-check" class="size-4 shrink-0 pointer-coarse:mt-0.5" />{{ __($record ? 'sequences::record.editor_hint' : 'sequences::editor.'.$step['mode'].'_hint') }}</p>
                @endif
                @if ($step['kind'] === 'email' && $step['mode'] === 'automatic')
                    <p x-cloak x-show="holdsAi('{{ $id }}')" data-unread-ai class="flex w-full items-start gap-1.5 py-1 font-medium text-warning-700 dark:text-warning-400"><x-filament::icon icon="lucide-triangle-alert" class="size-4 shrink-0 pointer-coarse:mt-0.5" />{{ __('sequences::writing.needs_reader') }}</p>
                @endif
            </div>
        </div>
    </article>
</div>
