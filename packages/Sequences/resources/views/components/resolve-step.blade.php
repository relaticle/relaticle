@use('Relaticle\Sequences\Models\Enrollment')

<div data-step-controls tabindex="-1" class="flex min-w-0 flex-col gap-2 rounded-lg text-sm wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500" x-data="{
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
        <div class="flex items-start gap-1.5">
            <x-filament::icon icon="lucide-send-horizontal" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            @if ($url)
                <a data-run-link href="{{ $url }}" title="{{ $sequence->name }}" class="line-clamp-2 min-w-0 font-medium hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">{{ $sequence->name }}</a>
            @else
                <p class="line-clamp-2 min-w-0 font-medium" title="{{ $sequence->name }}">{{ $sequence->name }}</p>
            @endif
        </div>
        @if ($canAct)
            @php($look = Enrollment::stateLook($status))
            @if (! $hold || $overdue)
                <div class="flex flex-wrap items-center gap-1.5">
                    @unless ($hold)
                        <x-filament::badge size="sm" :color="$look['color']" :icon="$look['icon']">{{ Enrollment::stateLabel($status) }}</x-filament::badge>
                    @endunless
                    @if ($overdue)
                        <x-filament::badge size="sm" color="danger" data-overdue>{{ __('sequences::progress.overdue') }}</x-filament::badge>
                    @endif
                </div>
            @endif
            <p class="wrap-anywhere">{{ $step->title }}</p>
            @if ($hold)
                <p class="flex items-start gap-1.5 text-warning-700 dark:text-warning-400">
                    <x-filament::icon :icon="$look['icon']" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::progress.blocked_'.$hold) }}
                </p>
            @elseif ($automationText)
                <p data-hold-reason class="text-warning-700 dark:text-warning-400">{{ $automationText }}</p>
            @endif
        @endif
        @if ($recipient || $address)
            <p class="text-xs text-gray-500 wrap-anywhere dark:text-gray-400">{{ implode(' · ', array_filter([$recipient, $address])) }}</p>
        @endif
    @endunless
    @foreach ($pending as $task)
        <p role="alert" class="rounded-lg bg-warning-50 px-3 py-2 text-warning-800 dark:bg-warning-400/10 dark:text-warning-300">
            {{ __('sequences::work.pending') }}
            @if ($task['url'])
                <a href="{{ $task['url'] }}" class="font-medium underline">{{ $task['title'] }}</a>
            @else
                {{ $task['title'] }}
            @endif
        </p>
    @endforeach
    @if ($suppressed && ! ($progress && $automation === 'suppressed'))
        <p role="status" data-suppressed-notice class="flex items-start gap-2 rounded-lg bg-warning-50 px-3 py-2 text-warning-800 dark:bg-warning-400/10 dark:text-warning-300">
            <x-filament::icon icon="lucide-mail-x" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::work.suppressed_notice') }}
        </p>
    @endif
    @if ($canAct)
        @if ($status === 'outcome_needed')
            <p role="status" class="flex items-start gap-2 font-medium text-warning-700 dark:text-warning-400">
                <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::work.outcome_needed') }}
            </p>
        @endif
        @php($outcomes = $state === 'open' ? $step->outcomes() : [])
        @php($review = ! $progress && $url && in_array($status, ['approval_needed', 'review_needed', 'match_needed', 'automation_held'], true))
        @php($alone = ! $review && ! $canSkip && ! in_array($state, ['waiting', 'open', 'paused']))
        <div class="flex flex-wrap items-center gap-2 not-first:mt-1" role="group" aria-label="{{ $step->title }}" x-bind:class="choice && 'hidden!'">
            @if ($review)
                <x-filament::button tag="a" size="sm" :href="$url" data-review-run>{{ __('sequences::enroll.review') }}</x-filament::button>
            @endif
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
        <div x-cloak x-bind:class="choice ? 'flex' : 'hidden'" x-ref="form" role="group" x-bind:aria-label="label"
            class="flex-wrap items-end justify-end gap-2 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
            <label class="min-w-0 flex-1 basis-56" x-bind:hidden="!['paused','stopped'].includes(choice)">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::work.reason') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input data-run-reason wire:model="reason" maxlength="255" x-bind:disabled="!['paused','stopped'].includes(choice)" x-on:keydown.enter.prevent.stop="$refs.confirm.click()" />
                </x-filament::input.wrapper>
            </label>
            <label class="min-w-0 flex-1 basis-56" x-bind:hidden="choice !== 'reassigned'">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::editor.assignee') }}</span>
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
                <label class="min-w-0 flex-1 basis-56" x-bind:hidden="['paused','stopped','reassigned','skipped','opted_out'].includes(choice)">
                    <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::work.'.($state === 'paused' ? 'new_date' : 'attempt')) }} · {{ str_replace('_', ' ', $zone) }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="datetime-local" data-attempt-date wire:model="date" x-bind:disabled="['paused','stopped','reassigned','skipped','opted_out'].includes(choice)" x-on:keydown.enter.prevent.stop="$refs.confirm.click()" />
                    </x-filament::input.wrapper>
                </label>
            @endunless
            <p class="basis-full text-warning-800 dark:text-warning-300" x-bind:hidden="choice !== 'opted_out'">{{ __('sequences::work.opted_out_hint') }}</p>
            <x-filament::button type="button" size="sm" color="gray" x-on:click="cancel()">{{ __('sequences::work.cancel') }}</x-filament::button>
            <x-filament::button type="button" size="sm" class="max-w-full whitespace-normal" data-confirm-step x-ref="confirm" wire:loading.attr="disabled"
                x-on:click="offline = false; $wire.apply(choice).catch(() => offline = true)">
                {{ __('sequences::work.confirm') }} · <span x-text="label"></span>
            </x-filament::button>
        </div>
    @endif
    <p x-show="offline" x-cloak role="alert" class="text-danger-600 dark:text-danger-400">{{ __('sequences::editor.failed') }}</p>
    <x-filament::loading-indicator wire:loading class="size-4" />
    @if ($errors->any())
        <p role="alert" class="text-danger-600 dark:text-danger-400">{{ $errors->first() }}</p>
    @elseif ($saved)
        <p role="status" class="text-gray-600 dark:text-gray-300">{{ __('sequences::progress.'.$saved) }}</p>
    @endif
</div>
