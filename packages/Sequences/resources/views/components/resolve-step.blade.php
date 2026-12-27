@use('Relaticle\Sequences\Livewire\StepControls')
@use('Relaticle\Sequences\Models\Enrollment')

<div data-step-controls tabindex="-1" class="flex min-w-0 flex-col gap-2 rounded-lg text-sm wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500" x-data="{
        choice: '', label: '', trigger: null, folded: [],
        undated: ['paused', 'stopped', 'reassigned', 'skipped', 'opted_out'],
        choose(event, value) {
            const button = event.currentTarget;
            const controls = button.closest('[data-step-controls]');
            this.trigger = button.closest('[role=menu]') ? controls.querySelector('[data-run-menu]') : button;
            this.label = button.textContent.trim();
            this.choice = value;
            @if ($state === 'paused')
                this.$wire.date = value === 'contacted' ? @js($now) : '';
            @endif
            this.$nextTick(() => this.$refs.form.querySelector('input:enabled, select:enabled, [data-confirm-step]')?.focus());
        },
        cancel() {
            this.choice = '';
            this.$nextTick(() => this.trigger?.focus());
        },
        fold(row) {
            if (! row.offsetWidth) return;
            const buttons = row.firstElementChild;
            const extras = [...buttons.querySelectorAll('[data-fold]')].reverse();
            extras.forEach((button) => button.hidden = false);
            this.folded = [];
            for (const button of extras) {
                if (! window.phoneScreen.matches || buttons.offsetHeight <= buttons.firstElementChild.offsetHeight) break;
                button.hidden = true;
                this.folded.push(button.dataset.fold);
            }
        },
    }" x-on:keydown.escape="if (choice) { $event.stopPropagation(); $event.preventDefault(); cancel() }"
    x-on:step-updated="choice = ''; $el.focus({ preventScroll: true })">
    @php($outcomes = $canAct && $state === 'open' ? $step->outcomes() : [])
    @php($hasMenu = $canStop || in_array('skipped', $outcomes, true))
    @php($canPause = $canManage && in_array($state, ['waiting', 'open'], true))
    @unless ($progress)
        <div class="flex items-start gap-1.5">
            <x-filament::icon icon="lucide-send-horizontal" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            <a data-run-link href="{{ $url }}" title="{{ $sequence->name }}" class="line-clamp-2 me-auto min-w-0 font-medium hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600">{{ $sequence->name }}</a>
            @includeWhen($hasMenu, 'sequences::components.run-menu')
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
        @if ($about || $address)
            <p class="text-xs text-gray-500 wrap-anywhere dark:text-gray-400">{{ implode(' · ', array_filter([$about, $address])) }}</p>
        @endif
    @endunless
    @if ($suppressed && ! ($progress && $automation === 'suppressed'))
        <p role="status" data-suppressed-notice class="flex items-start gap-2 rounded-lg bg-warning-50 px-3 py-2 text-warning-800 dark:bg-warning-400/10 dark:text-warning-300">
            <x-filament::icon icon="lucide-mail-x" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::work.suppressed_notice') }}
        </p>
    @endif
    @if ($canAct || $canStop)
        @php($review = ! $progress && $url && in_array($status, ['approval_needed', 'review_needed', 'match_needed', 'automation_held'], true))
        <div class="flex items-start gap-2 not-first:mt-1 not-has-[a,button]:hidden" role="group" aria-label="{{ $step->title }}" x-bind:class="choice && 'hidden!'" x-init="fold($el)" x-resize="requestAnimationFrame(() => fold($el))">
            <div class="flex min-w-0 flex-wrap items-center gap-2 not-has-[*]:hidden max-sm:[&_.fi-btn>svg]:hidden">
                @if ($review)
                    <x-filament::button tag="a" size="sm" :href="$url" data-review-run>{{ __('sequences::enroll.review') }}</x-filament::button>
                @endif
                @foreach (array_diff($outcomes, ['skipped']) as $result)
                    <x-filament::button type="button" size="sm" :color="$loop->first ? 'primary' : 'gray'" data-outcome="{{ $result }}"
                        x-on:click="choose($event, '{{ $result }}')">{{ __('sequences::work.'.$result) }}</x-filament::button>
                @endforeach
                @if ($canManage && $state === 'paused' && ! $matchNeeded)
                    <x-filament::button type="button" size="sm" icon="lucide-play" data-resume-run x-on:click="choose($event, 'resumed')">{{ __('sequences::work.resumed') }}</x-filament::button>
                @endif
                @if ($canSkip)
                    <x-filament::button type="button" size="sm" color="gray" icon="lucide-skip-forward" data-outcome="skipped" x-on:click="choose($event, 'skipped')">{{ __('sequences::work.skipped') }}</x-filament::button>
                @endif
                @if ($canContact)
                    <x-filament::button type="button" size="sm" color="gray" icon="lucide-handshake" data-contact-made :data-fold="$hasMenu ? 'contacted' : null" x-bind:hidden="folded.includes('contacted')" x-on:click="choose($event, 'contacted')">{{ __('sequences::work.contacted') }}</x-filament::button>
                @endif
                @if ($canPause)
                    <x-filament::button type="button" size="sm" color="gray" icon="lucide-pause" data-pause-run :data-fold="$hasMenu ? 'paused' : null" x-bind:hidden="folded.includes('paused')" x-on:click="choose($event, 'paused')">{{ __('sequences::work.paused') }}</x-filament::button>
                @endif
            </div>
            @includeWhen($progress && $hasMenu, 'sequences::components.run-menu')
        </div>
        <div x-cloak x-bind:class="choice ? 'flex' : 'hidden'" x-ref="form" role="group" x-bind:aria-label="label"
            class="flex-wrap items-end justify-end gap-2 rounded-lg bg-gray-50 p-3 dark:bg-white/5 pointer-coarse:[&_:is(.fi-input,.fi-select-input)]:min-h-11">
            <p class="basis-full font-medium text-gray-950 dark:text-white" x-text="label"></p>
            <label class="min-w-0 flex-1 basis-56 max-sm:basis-full" x-bind:hidden="!['paused','stopped'].includes(choice)">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::work.reason') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input data-run-reason wire:model="reason" maxlength="255" x-bind:disabled="!['paused','stopped'].includes(choice)" x-on:keydown.enter.prevent.stop="(choice === 'stopped' ? $refs.stop : $refs.confirm).click()" />
                </x-filament::input.wrapper>
            </label>
            <label class="min-w-0 flex-1 basis-56 max-sm:basis-full" x-bind:hidden="choice !== 'reassigned'">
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
            <label class="min-w-0 flex-1 basis-56 max-sm:basis-full" x-bind:hidden="undated.includes(choice)">
                <span class="sequence-hint mb-1 block font-medium"><span x-text="choice === 'resumed' ? @js(__('sequences::work.new_date')) : @js(__('sequences::work.attempt'))"></span> · {{ str_replace('_', ' ', $zone) }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="datetime-local" data-attempt-date wire:model="date" x-bind:disabled="undated.includes(choice)" x-on:keydown.enter.prevent.stop="$refs.confirm.click()" />
                </x-filament::input.wrapper>
            </label>
            <p class="basis-full text-warning-800 dark:text-warning-300" x-bind:hidden="choice !== 'opted_out'">{{ __('sequences::work.opted_out_hint') }}</p>
            <p class="basis-full" x-bind:hidden="choice !== 'skipped'">{{ __($status === 'approval_needed' ? 'sequences::work.skipped_email_hint' : 'sequences::work.skipped_hint') }}</p>
            <x-filament::button type="button" size="sm" color="gray" x-on:click="cancel()">{{ __('sequences::work.cancel') }}</x-filament::button>
            <x-filament::button type="button" size="sm" class="max-w-full whitespace-normal" data-confirm-step x-ref="confirm" x-bind:hidden="choice === 'stopped'" wire:loading.attr="disabled"
                x-on:click="$wire.apply(choice).catch(() => {})">
                {{ __('sequences::work.confirm') }}
            </x-filament::button>
            <x-filament::button type="button" size="sm" color="danger" data-confirm-stop x-ref="stop" x-bind:hidden="choice !== 'stopped'" wire:loading.attr="disabled"
                x-on:click="$wire.apply('stopped').catch(() => {})">{{ __('sequences::work.stopped') }}</x-filament::button>
        </div>
    @endif
    <x-filament::loading-indicator wire:loading class="size-4" />
    @foreach (StepControls::FIELDS as $field)
        @error($field)<p role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
    @endforeach
</div>
