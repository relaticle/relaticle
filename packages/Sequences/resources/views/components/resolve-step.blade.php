@use('Relaticle\Sequences\Models\Enrollment')

<div data-step-controls tabindex="-1" class="flex flex-col gap-2 text-sm focus:outline-none" x-data="{
        choice: '', label: '', trigger: null, offline: false,
        choose(event, value) {
            const button = event.currentTarget;
            const controls = button.closest('[data-step-controls]');
            this.trigger = button.closest('[role=menu]') ? controls.querySelector('[data-run-menu]') : button;
            this.label = button.textContent.trim();
            this.choice = value;
            this.$nextTick(() => this.$refs.form.querySelector('input:enabled, select:enabled, [data-confirm-step]')?.focus());
        },
        cancel() {
            this.choice = '';
            this.$nextTick(() => this.trigger?.focus());
        },
    }" x-on:keydown.escape="if (choice) { $event.stopPropagation(); $event.preventDefault(); cancel() }"
    x-on:step-updated="choice = ''; $el.focus({ preventScroll: true })">
    @unless ($progress)
        <div class="flex items-center gap-2">
            @if ($url)
                <a data-run-link href="{{ $url }}" class="flex min-w-0 items-center gap-1.5 font-medium hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">
                    <x-filament::icon icon="lucide-send-horizontal" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                    <span class="truncate" title="{{ $sequence->name }}">{{ $sequence->name }}</span>
                </a>
            @else
                <p class="truncate font-medium">{{ $sequence->name }}</p>
            @endif
            @if ($canAct)
                @php($look = Enrollment::stateLook($status))
                <x-filament::badge size="sm" :color="$look['color']" :icon="$look['icon']" class="ms-auto shrink-0">{{ Enrollment::stateLabel($status) }}</x-filament::badge>
            @endif
        </div>
        @if ($canAct)
            <p class="wrap-anywhere">
                {{ $step->title }}
                @if ($overdue)
                    <span data-overdue class="ms-1 text-xs font-medium text-danger-600 dark:text-danger-400">{{ __('sequences::progress.overdue') }}</span>
                @endif
            </p>
            @if ($hold)
                <p class="text-warning-700 dark:text-warning-400">{{ __('sequences::progress.blocked_'.$hold) }}</p>
            @elseif ($automationText)
                <p data-hold-reason class="text-warning-700 dark:text-warning-400">{{ $automationText }}</p>
            @endif
        @endif
        @if ($recipient || $address)
            <p class="text-xs text-gray-500 wrap-anywhere dark:text-gray-400">{{ implode(' · ', array_filter([$recipient, $address])) }}</p>
        @endif
    @endunless
    @foreach ($pending as $task)
        <p role="alert" class="wrap-anywhere text-warning-700 dark:text-warning-400">
            {{ __('sequences::work.pending') }}
            @if ($task['url'])
                <a href="{{ $task['url'] }}" class="font-medium underline">{{ $task['title'] }}</a>
            @else
                {{ $task['title'] }}
            @endif
        </p>
    @endforeach
    @if ($suppressed && ! ($progress && $automation === 'suppressed'))
        <p role="status" data-suppressed-notice class="flex items-start gap-2 text-warning-700 dark:text-warning-400">
            <x-filament::icon icon="lucide-mail-x" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::work.suppressed_notice') }}
        </p>
    @endif
    @if ($canAct)
        @if ($status === 'outcome_needed')
            <p role="status" class="font-medium text-warning-700 dark:text-warning-400">{{ __('sequences::work.outcome_needed') }}</p>
        @endif
        @php($outcomes = $state === 'open' ? $step->outcomes() : [])
        @php($alone = ! $canSkip && ! in_array($state, ['waiting', 'open', 'paused']))
        <div class="flex flex-wrap items-center gap-2 not-first:mt-1" x-bind:class="choice && 'hidden!'">
            @foreach (array_diff($outcomes, ['skipped']) as $result)
                <x-filament::button type="button" size="sm" :color="$loop->first ? 'primary' : 'gray'" data-outcome="{{ $result }}"
                    x-on:click="choose($event, '{{ $result }}')">{{ __('sequences::work.'.$result) }}</x-filament::button>
            @endforeach
            @if ($canSkip)
                <x-filament::button type="button" size="sm" color="gray" icon="lucide-skip-forward" data-outcome="skipped" x-on:click="choose($event, 'skipped')">{{ __('sequences::work.skipped') }}</x-filament::button>
            @endif
            @if ($state === 'paused')
                <x-filament::button type="button" size="sm" :color="$matchNeeded ? 'gray' : 'primary'" icon="lucide-play" data-resume-run x-on:click="choose($event, 'resumed')">{{ __('sequences::work.resumed') }}</x-filament::button>
            @elseif (in_array($state, ['waiting', 'open']))
                <x-filament::button type="button" size="sm" color="gray" icon="lucide-pause" data-pause-run x-on:click="choose($event, 'paused')">{{ __('sequences::work.paused') }}</x-filament::button>
            @endif
            <x-filament::dropdown placement="bottom-start" width="w-56" shift size wire:key="run-menu-{{ $enrollmentId }}">
                <x-slot name="trigger">
                    <button type="button" data-run-menu @class(['sequence-tool h-8! min-w-8!', '-ms-1.5' => $alone]) aria-label="{{ __('sequences::work.menu') }}" title="{{ __('sequences::work.menu') }}">
                        <x-filament::icon icon="lucide-ellipsis" /> @if ($alone) {{ __('sequences::work.menu') }} @endif
                    </button>
                </x-slot>
                <div class="fi-dropdown-list" data-run-actions>
                    @if (in_array('skipped', $outcomes, true))
                        <x-filament::dropdown.list.item icon="lucide-skip-forward" data-outcome="skipped" x-on:click="choose($event, 'skipped')">{{ __('sequences::work.skipped') }}</x-filament::dropdown.list.item>
                    @endif
                    @if (in_array($state, ['waiting', 'open', 'paused']) && ! $step->isUnattended())
                        <x-filament::dropdown.list.item icon="lucide-user-round-cog" data-reassign-step x-on:click="choose($event, 'reassigned')">{{ __('sequences::work.reassigned') }}</x-filament::dropdown.list.item>
                    @endif
                    @if ($address && ! $suppressed)
                        <x-filament::dropdown.list.item icon="lucide-mail-x" data-opt-out x-on:click="choose($event, 'opted_out')">{{ __('sequences::work.opted_out') }}</x-filament::dropdown.list.item>
                    @endif
                    <x-filament::dropdown.list.item icon="lucide-circle-stop" color="danger" data-stop-run x-on:click="choose($event, 'stopped')">{{ __('sequences::work.stopped') }}</x-filament::dropdown.list.item>
                </div>
            </x-filament::dropdown>
        </div>
        <div x-cloak x-bind:class="choice ? 'flex' : 'hidden'" x-ref="form" class="flex-wrap items-end gap-2 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
            <label class="min-w-0 flex-auto" x-bind:hidden="!['paused','stopped'].includes(choice)">
                {{ __('sequences::work.reason') }}
                <x-filament::input.wrapper>
                    <x-filament::input data-run-reason wire:model="reason" maxlength="255" x-bind:disabled="!['paused','stopped'].includes(choice)" x-on:keydown.enter.prevent.stop="$refs.confirm.click()" />
                </x-filament::input.wrapper>
            </label>
            <label class="min-w-0 flex-auto" x-bind:hidden="choice !== 'reassigned'">
                {{ __('sequences::editor.assignee') }}
                <x-filament::input.wrapper>
                    <x-filament::input.select data-assignee wire:model="assignee" x-bind:disabled="choice !== 'reassigned'">
                        <option value="">{{ __('sequences::work.member') }}</option>
                        @foreach ($members as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @unless ($matchNeeded)
                <label class="min-w-0 flex-auto" x-bind:hidden="['paused','stopped','reassigned','skipped','opted_out'].includes(choice)">
                    {{ __('sequences::work.'.($state === 'paused' ? 'new_date' : 'attempt')) }} · {{ str_replace('_', ' ', $zone) }}
                    <x-filament::input.wrapper>
                        <x-filament::input type="datetime-local" data-attempt-date wire:model="date" x-bind:disabled="['paused','stopped','reassigned','skipped','opted_out'].includes(choice)" x-on:keydown.enter.prevent.stop="$refs.confirm.click()" />
                    </x-filament::input.wrapper>
                </label>
            @endunless
            <p class="min-w-0 flex-auto basis-full" x-bind:hidden="choice !== 'opted_out'">{{ __('sequences::work.opted_out_hint') }}</p>
            <x-filament::button type="button" size="sm" color="gray" x-on:click="cancel()">{{ __('sequences::work.cancel') }}</x-filament::button>
            <x-filament::button type="button" size="sm" data-confirm-step x-ref="confirm" wire:loading.attr="disabled"
                x-on:click="offline = false; $wire.apply(choice).catch(() => offline = true)">
                {{ __('sequences::work.confirm') }} · <span x-text="label"></span>
            </x-filament::button>
        </div>
    @endif
    <p x-show="offline" x-cloak role="alert">{{ __('sequences::editor.failed') }}</p>
    <x-filament::loading-indicator wire:loading class="size-4" />
    @if ($errors->any())
        <p role="alert" class="text-danger-600 dark:text-danger-400">{{ $errors->first() }}</p>
    @elseif ($saved)
        <p role="status" class="text-gray-600 dark:text-gray-300">{{ __('sequences::progress.'.$saved) }}</p>
    @endif
</div>
