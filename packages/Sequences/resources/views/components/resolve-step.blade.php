<div data-step-controls tabindex="-1" class="space-y-2 text-sm focus:outline-none" x-data="{
        choice: '', label: '', trigger: null, offline: false,
        choose(event, value) {
            this.trigger = event.currentTarget;
            this.label = this.trigger.textContent.trim();
            this.choice = value;
            this.$nextTick(() => this.$refs.panel.querySelector('input:enabled, select:enabled, [data-confirm-step]')?.focus());
        },
        cancel() {
            this.choice = '';
            this.trigger?.focus();
        },
    }" x-on:keydown.escape="if (choice) { $event.stopPropagation(); $event.preventDefault(); cancel() }"
    x-on:step-updated="choice = ''; $el.focus({ preventScroll: true })">
    @unless ($progress)
        @if ($url)
            <a data-run-link href="{{ $url }}" class="flex items-center gap-1 font-medium text-primary-600 hover:underline dark:text-primary-400">
                <x-filament::icon icon="lucide-list-ordered" class="size-4 shrink-0" />
                <span class="truncate">{{ $sequence->name }}</span>
                <x-filament::icon icon="lucide-arrow-up-right" class="size-4 shrink-0" />
            </a>
        @else
            <p class="truncate font-medium">{{ $sequence->name }}</p>
        @endif
        @if ($recipient || $address)
            <p class="wrap-anywhere font-medium">{{ implode(' · ', array_filter([$recipient, $address])) }}</p>
        @endif
        @if ($canAct)
            <p class="wrap-anywhere">{{ $step->title }} · {{ __('sequences::progress.'.match (true) { $hold !== null => 'blocked_'.$hold, $automation !== null => 'automation_held', $needsOutcome => 'completed', $matchNeeded => 'match_needed', $mail !== null => $mail, default => $state }) }}</p>
        @endif
    @endunless
    @foreach ($pending as $task)
        <p role="alert" class="wrap-anywhere text-warning-600 dark:text-warning-400">
            {{ __('sequences::work.pending') }}
            @if ($task['url'])
                <a href="{{ $task['url'] }}" class="font-medium underline">{{ $task['title'] }}</a>
            @else
                {{ $task['title'] }}
            @endif
        </p>
    @endforeach
    @if ($suppressed && ! ($progress && $automation === 'suppressed'))
        <p role="status" data-suppressed-notice class="flex items-start gap-2 text-warning-600 dark:text-warning-400">
            <x-filament::icon icon="lucide-mail-x" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::work.suppressed_notice') }}
        </p>
    @endif
    @if ($canAct)
        @if ($needsOutcome)
            <p role="status" class="font-medium text-warning-600 dark:text-warning-400">{{ __('sequences::work.outcome_needed') }}</p>
        @endif
        <div class="flex flex-wrap items-center gap-2">
            @if ($state === 'open')
                @foreach ($step->outcomes() as $result)
                    <x-filament::button type="button" size="sm" :color="$loop->first ? 'primary' : 'gray'" data-outcome="{{ $result }}"
                        x-on:click="choose($event, '{{ $result }}')">{{ __('sequences::work.'.$result) }}</x-filament::button>
                @endforeach
            @elseif ($canSkip)
                <x-filament::button type="button" size="sm" data-outcome="skipped" x-on:click="choose($event, 'skipped')">{{ __('sequences::work.skipped') }}</x-filament::button>
            @endif
            @if (in_array($state, ['waiting', 'open', 'paused']))
                @unless ($step->isUnattended())
                    <x-filament::button type="button" size="sm" color="gray" data-reassign-step x-on:click="choose($event, 'reassigned')">{{ __('sequences::work.reassigned') }}</x-filament::button>
                @endunless
                @if ($state === 'paused')
                    <x-filament::button type="button" size="sm" icon="lucide-play" data-resume-run x-on:click="choose($event, 'resumed')">{{ __('sequences::work.resumed') }}</x-filament::button>
                @else
                    <x-filament::button type="button" size="sm" color="gray" icon="lucide-pause" data-pause-run x-on:click="choose($event, 'paused')">{{ __('sequences::work.paused') }}</x-filament::button>
                @endif
            @endif
            @if ($address && ! $suppressed)
                <x-filament::button type="button" size="sm" color="gray" icon="lucide-mail-x" data-opt-out x-on:click="choose($event, 'opted_out')">{{ __('sequences::work.opted_out') }}</x-filament::button>
            @endif
            <x-filament::button type="button" size="sm" color="gray" icon="lucide-square" data-stop-run x-on:click="choose($event, 'stopped')">{{ __('sequences::work.stopped') }}</x-filament::button>
        </div>
        <div x-cloak x-bind:class="choice ? 'flex' : 'hidden'" x-ref="panel" class="flex-wrap items-end gap-2 rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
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
                    {{ __('sequences::work.'.($state === 'paused' ? 'new_date' : 'attempt')) }} · {{ $zone }}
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
