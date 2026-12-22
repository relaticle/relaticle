@use('Relaticle\Sequences\Filament\Pages\EditSequence')
@use('App\Enums\CrmEntity')
@use('Illuminate\Support\Facades\Date')
@use('Relaticle\Sequences\Data\AutomationHold')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Models\SequenceMessage')

<div x-data="{
        showing: false, offline: false, filter: null,
        init() {
            this.showing = new URL(location.href).searchParams.has('enrollment');
            this.$wire.$interceptMessage(({ message, onFailure, onError, onSuccess }) => {
                onFailure(() => this.offline = true);
                onError(() => this.offline = true);
                onSuccess(({ onMorphed }) => onMorphed(() => {
                    this.offline = false;
                    if (document.activeElement === document.body && (this.filter || [...message.actions].some(action => action.name === 'clearFilters'))) {
                        (this.$refs.empty ?? this.$refs.list.querySelector(`[data-${this.filter}-filter]`) ?? this.selectedRow() ?? this.$refs.search).focus({ preventScroll: true });
                    }
                    this.filter = null;
                    if ([...message.actions].some(action => ['show', 'select', 'selectProposal', 'accept', 'dismiss', 'resolve', 'retry', 'refreshStep', 'confirmMatch', 'confirmChange', 'link', 'approve', 'settle'].includes(action.name))) {
                        this.showing = true;
                        this.$nextTick(() => {
                            if (this.$refs.heading?.isConnected) return this.$refs.heading.focus({ preventScroll: true });
                            this.back();
                        });
                    }
                }));
            });
        },
        syncLink(enrollment) {
            const url = new URL(window.location.href);
            if (url.searchParams.get('enrollment') === enrollment) return;
            if (enrollment) url.searchParams.set('enrollment', enrollment);
            else url.searchParams.delete('enrollment');
            history.replaceState(history.state, '', url);
        },
        selectedRow() {
            return this.$refs.list.querySelector('[data-target][aria-current=true]');
        },
        back() {
            this.showing = false;
            this.$nextTick(() => (this.$refs.empty ?? this.selectedRow() ?? this.$refs.search).focus());
        },
    }" x-effect="syncLink(tab === 'recipients' ? $wire.selected : null)" x-on:show-recipients.window="showing = true"
    x-on:step-updated="$wire.refreshStep($event.detail.enrollment, $event.detail.stale)" class="flex h-full flex-col">
    <span hidden wire:key="count-{{ $count }}" x-init="$dispatch('recipient-count', {{ $count }})"></span>
    <div x-cloak x-show="offline" class="shrink-0 border-b border-gray-200 p-3 dark:border-white/10" role="alert">
        <x-filament::callout color="danger" icon="lucide-wifi-off" :description="__('sequences::editor.failed')">
            <x-slot name="footer">
                <x-filament::button size="sm" color="gray" wire:click="$refresh">{{ __('sequences::progress.refresh') }}</x-filament::button>
            </x-slot>
        </x-filament::callout>
    </div>
    @php($filtered = $status !== '' || array_filter($report['filters']))
    @php($blank = $report['runs'] === 0 && $report['proposals'] === 0 && ! $filtered)
    @if ($blank)
        <div wire:key="no-enrollments" data-no-enrollments x-ref="empty" tabindex="-1" class="grid flex-1 place-content-center focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-inset">
            <x-filament::empty-state :contained="false" icon="lucide-users-round" icon-color="gray"
                :heading="__('sequences::progress.empty_heading')" :description="__($versionId ? 'sequences::progress.empty' : 'sequences::editor.publish_first')" />
        </div>
    @endif
    <div wire:key="enrollments" class="flex min-h-0 flex-1" @if ($blank) hidden @endif>
        <aside x-ref="list" x-bind:class="showing && 'max-md:hidden'" class="flex w-full shrink-0 flex-col overflow-y-auto border-e border-gray-200 md:w-80 xl:w-96 dark:border-white/10">
            <div class="sequence-gutter flex h-14 shrink-0 items-center gap-2 border-b border-gray-200 has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-primary-500 has-[input:focus-visible]:ring-inset dark:border-white/10">
                <x-filament::icon icon="lucide-search" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                <input type="search" x-ref="search" data-search-recipients wire:model.live.debounce.250ms="search" maxlength="255"
                    placeholder="{{ __('sequences::progress.search') }}" aria-label="{{ __('sequences::progress.search') }}"
                    class="h-8 min-w-0 flex-1 border-0 bg-transparent p-0 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400" />
                <x-filament::loading-indicator wire:loading class="size-4 shrink-0" />
                @php($statusChoices = [['key' => '', 'label' => __('sequences::progress.all')], ['key' => Enrollment::DECISION, 'label' => __('sequences::progress.decision')], ...$report['statuses']])
                @if ($filtered)
                    <button type="button" data-clear-filter wire:click="clearFilters" class="sequence-tool -me-1.5">{{ __('sequences::report.clear') }}</button>
                @else
                    <x-sequences::filter-chip property="status" icon="lucide-circle-check-big" :label="__('sequences::sequences.status')" :choices="$statusChoices" />
                @endif
            </div>
            @include('sequences::components.insights', ['part' => 'filters'])
            <div class="min-h-24 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-white/10">
                @foreach ($proposals as $row)
                    @php($title = $row->target?->getAttribute(CrmEntity::from($row->target_type)->titleColumn()))
                    <button type="button" wire:key="proposal-{{ $row->id }}" wire:click="selectProposal('{{ $row->id }}')" data-proposal="{{ $row->id }}" data-target="{{ $row->target_id }}"
                        @if ($proposal === $row->id) aria-current="true" @endif
                        class="sequence-gutter flex w-full items-center gap-3 py-3 text-start hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-inset aria-[current=true]:bg-gray-100/70 dark:hover:bg-white/5 dark:aria-[current=true]:bg-white/10">
                        <span class="grid size-7 shrink-0 place-content-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                            <x-filament::icon :icon="CrmEntity::from($row->target_type)->icon()" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="me-auto truncate font-medium" title="{{ $title }}">{{ $title }}</span>
                                <time class="shrink-0 text-xs text-gray-500 dark:text-gray-400" datetime="{{ $row->matched_at->toIso8601String() }}">{{ $row->matched_at->diffForHumans(short: true) }}</time>
                            </span>
                            <span class="sequence-hint mt-1 flex items-center gap-2">
                                @include('sequences::components.row-state', ['state' => 'proposed'])
                                <span class="truncate">{{ $entry->reason($row) }}</span>
                            </span>
                        </span>
                    </button>
                @endforeach
                @forelse ($rows as $row)
                    <button type="button" wire:key="recipient-{{ $row->id }}" wire:click="select('{{ $row->id }}')" data-target="{{ $row->target_id }}"
                        @if ($selected === $row->id) aria-current="true" @endif
                        class="sequence-gutter flex w-full items-center gap-3 py-3 text-start hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-inset aria-[current=true]:bg-gray-100/70 dark:hover:bg-white/5 dark:aria-[current=true]:bg-white/10">
                        @if ($row->recipient?->getFilamentAvatarUrl())
                            <x-filament::avatar :src="$row->recipient->getFilamentAvatarUrl()" alt="" size="size-7" />
                        @else
                            <span class="grid size-7 shrink-0 place-content-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                <x-filament::icon :icon="CrmEntity::from($row->target_type)->icon()" class="size-4" />
                            </span>
                        @endif
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="me-auto truncate font-medium" title="{{ $labels[$row->id] }}">{{ $labels[$row->id] }}</span>
                                <time class="shrink-0 text-xs text-gray-500 dark:text-gray-400" datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->diffForHumans(short: true) }}</time>
                            </span>
                            <span class="sequence-hint mt-1 flex items-center gap-2">
                                @include('sequences::components.row-state', ['state' => $row->progressState()])
                                @if ($row->isOverdue(auth()->user()->effectiveTimezone()))
                                    <x-filament::badge size="sm" color="danger" data-overdue class="shrink-0">{{ __('sequences::progress.overdue') }}</x-filament::badge>
                                @endif
                                <span class="truncate">{{ $row->address ?? ($row->target_id !== $row->recipient_id ? $row->protected_values['recipient'] : '') }}</span>
                            </span>
                        </span>
                    </button>
                @empty
                    @if ($proposals->isEmpty() && ! $blank)
                        <x-filament::empty-state :contained="false" icon="lucide-funnel-x" icon-color="gray" role="status"
                            :heading="__('filament/panel.tables.filters.empty_heading', ['records' => __('sequences::report.plural_label')])" />
                    @endif
                @endforelse
                @if ($more)
                    <button type="button" class="fi-filter-ghost fi-set mx-auto my-2" wire:click="more">{{ __('sequences::progress.more') }}</button>
                @endif
            </div>
            @unless ($blank)
                @include('sequences::components.insights', ['part' => 'totals'])
            @endunless
        </aside>
        <section class="flex min-w-0 flex-1 flex-col" x-bind:class="!showing && 'max-md:hidden'" x-on:keydown.escape.stop.prevent="back()">
            <button type="button" data-back-recipients x-on:click="back()" class="fi-filter-ghost fi-set mx-4 mt-2 self-start md:hidden!">
                <x-filament::icon icon="lucide-arrow-left" /> {{ __('sequences::progress.recipients') }}
            </button>
            @if ($proposal)
                @php($row = $proposals->find($proposal))
                @php($title = $row->target?->getAttribute(CrmEntity::from($row->target_type)->titleColumn()))
                <div data-proposal-detail="{{ $row->id }}" wire:key="proposal-detail-{{ $row->id }}" class="flex min-h-0 flex-1 flex-col">
                    <header class="sequence-gutter flex min-h-14 shrink-0 items-center gap-3 border-b border-gray-200 py-2 dark:border-white/10">
                        <div class="min-w-0 flex-1">
                            <h2 tabindex="-1" x-ref="heading" class="truncate font-semibold focus:outline-none" title="{{ $title }}">{{ $title }}</h2>
                            @if ($row->recipient && $row->recipient_id !== $row->target_id)
                                <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $row->recipient->name }}</p>
                            @endif
                        </div>
                        @php($look = Enrollment::stateLook('proposed'))
                        <x-filament::badge :color="$look['color']" :icon="$look['icon']" class="shrink-0"><span data-run-state>{{ Enrollment::stateLabel('proposed') }}</span></x-filament::badge>
                    </header>
                    <div class="sequence-gutter min-h-0 flex-1 overflow-y-auto py-6">
                        <x-filament::callout color="warning" icon="lucide-log-in" class="max-w-3xl">
                            <x-slot name="heading"><span data-proposal-reason>{{ $entry->reason($row) }}</span></x-slot>
                            <x-slot name="description">
                                {{ $entry->origin($row) }} ·
                                <time datetime="{{ $row->matched_at->toIso8601String() }}">{{ $row->matched_at->setTimezone(auth()->user()->effectiveTimezone())->translatedFormat(__('formats.php.date_time')) }}</time>
                            </x-slot>
                            <x-slot name="footer">
                                <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                                    @if ($row->unclear)
                                        <p data-proposal-unclear="{{ $row->unclear }}" class="flex items-start gap-2">
                                            <x-filament::icon icon="lucide-circle-help" class="mt-0.5 size-4 shrink-0 text-warning-600 dark:text-warning-400" />
                                            <span><span class="font-medium">{{ __('sequences::trigger.unclear') }}.</span> {{ $entry->unclear($row) }}</span>
                                        </p>
                                    @endif
                                    <p>{{ __('sequences::trigger.proposal_hint') }}</p>
                                    @error('proposal')<p role="alert" data-proposal-refused class="font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                    @if ($canEnroll)
                                        <div class="flex flex-wrap gap-2">
                                            @unless (in_array($row->unclear, ['recipient', 'preview'], true))
                                                <x-filament::button size="sm" data-accept-proposal wire:click="accept('{{ $row->id }}')" wire:loading.attr="disabled">{{ __('sequences::trigger.accept') }}</x-filament::button>
                                            @endunless
                                            @if ($row->unclear && $versionId)
                                                <x-filament::button size="sm" :color="in_array($row->unclear, ['recipient', 'preview'], true) ? 'primary' : 'gray'" data-enroll-proposal
                                                    x-on:click="$dispatch('preview-sequence', { sources: { '{{ $row->target_id }}': '{{ $row->target_type }}' }, versionId: '{{ $versionId }}' })">
                                                    {{ __('sequences::trigger.enroll') }}
                                                </x-filament::button>
                                            @endif
                                            <x-filament::button size="sm" color="gray" data-dismiss-proposal wire:click="dismiss('{{ $row->id }}')" wire:loading.attr="disabled">{{ __('sequences::trigger.dismiss') }}</x-filament::button>
                                        </div>
                                    @endif
                                </div>
                            </x-slot>
                        </x-filament::callout>
                    </div>
                </div>
            @elseif ($active)
                @php($members = $progress['members'])
                @php($zone = $progress['zone'])
                @php($last = $progress['events']->whereNotIn('reason', ['opted_out', 'bounced'])->last()?->reason)
                <div data-timeline wire:key="timeline-{{ $active->id }}" class="flex min-h-0 flex-1 flex-col">
                    <header class="sequence-gutter flex min-h-14 shrink-0 items-center gap-3 border-b border-gray-200 py-2 dark:border-white/10">
                        @if ($active->recipient?->getFilamentAvatarUrl())
                            <x-filament::avatar :src="$active->recipient->getFilamentAvatarUrl()" alt="" />
                        @endif
                        <div class="min-w-0 flex-1">
                            <h2 tabindex="-1" x-ref="heading" class="truncate font-semibold focus:outline-none" title="{{ $labels[$active->id] }}">{{ $labels[$active->id] }}</h2>
                            <p class="text-xs text-gray-500 wrap-anywhere md:truncate dark:text-gray-400">
                                {{ implode(' · ', array_filter([
                                    $active->recipient_id && $active->recipient_id !== $active->target_id ? $active->protected_values['recipient'] : null,
                                    $active->address,
                                    __('sequences::report.owner').': '.($members[$active->owner_id] ?? __('sequences::sequences.former_member')),
                                ])) }}
                            </p>
                        </div>
                        @php($look = Enrollment::stateLook($active->progressState()))
                        <x-filament::badge :color="$look['color']" :icon="$look['icon']" class="shrink-0"><span data-run-state>{{ Enrollment::stateLabel($active->progressState()) }}</span></x-filament::badge>
                    </header>
                    <div class="sequence-gutter min-h-0 flex-1 overflow-y-auto py-6"><div class="flex max-w-3xl flex-col gap-8">
                        <div class="flex flex-col gap-4">
                        @if ($progress['state'] === 'pending')
                            <x-filament::callout color="warning" icon="lucide-circle-alert" :description="$progress['overlaps'] ? __('sequences::progress.overlap_with') : __('sequences::progress.overlap')">
                                <x-slot name="footer">
                                    <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                                        @if ($progress['overlaps'])
                                            <ul data-overlaps class="space-y-1">
                                                @foreach ($progress['overlaps'] as $overlap)
                                                    <li><a wire:navigate href="{{ EditSequence::getUrl(['sequenceId' => $overlap['sequence_id'], 'tab' => 'recipients', 'enrollment' => $overlap['id']]) }}" class="font-medium text-gray-950 underline underline-offset-2 wrap-anywhere dark:text-white">{{ $overlap['name'] }}</a></li>
                                                @endforeach
                                            </ul>
                                        @endif
                                        @error('review')<p role="alert" class="font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                        @if ($progress['canResolve'])
                                            <div class="flex gap-2">
                                                <x-filament::button size="sm" wire:click="resolve('{{ $active->id }}', true)" wire:loading.attr="disabled" :disabled="$errors->has('review')">{{ __('sequences::progress.approve') }}</x-filament::button>
                                                <x-filament::button size="sm" color="gray" wire:click="resolve('{{ $active->id }}', false)" wire:loading.attr="disabled">{{ __('sequences::progress.dismiss') }}</x-filament::button>
                                            </div>
                                        @else
                                            <p>{{ $progress['next'] }}</p>
                                        @endif
                                    </div>
                                </x-slot>
                            </x-filament::callout>
                        @elseif ($progress['match'])
                            @php($match = $progress['match'])
                            <x-filament::callout color="warning" icon="lucide-circle-help" role="alert" data-match="{{ $match['id'] }}"
                                :heading="__('sequences::progress.match_'.$match['kind'])" :description="__('sequences::progress.match_'.$match['kind'].'_'.$match['doubt'])">
                                <x-slot name="footer">
                                    <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                                        @if ($match['detail'])
                                            <p class="font-medium wrap-anywhere text-gray-950 dark:text-white" data-match-detail>{{ $match['detail'] }}</p>
                                        @endif
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if ($progress['canResolve'])
                                                <x-filament::button size="sm" data-confirm-match wire:loading.attr="disabled" wire:click="confirmMatch('{{ $active->id }}', '{{ $match['id'] }}')">
                                                    {{ __('sequences::progress.match_confirm_'.$match['kind']) }}
                                                </x-filament::button>
                                            @else
                                                <p>{{ __('sequences::progress.match_owner') }}</p>
                                            @endif
                                            <p>{{ __('sequences::progress.match_resume') }}</p>
                                        </div>
                                    </div>
                                </x-slot>
                            </x-filament::callout>
                        @elseif ($progress['hold'])
                            @php($hold = $progress['hold'])
                            <x-filament::callout color="warning" icon="lucide-shield-alert" role="alert" data-held-step="{{ $hold->stepId }}"
                                :heading="__('sequences::variables.held')" :description="__('sequences::variables.'.($hold->changes ? 'held_changes' : 'held_values'))">
                                <x-slot name="footer">
                                    <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                                        @if ($hold->changes)
                                            <dl class="divide-y divide-warning-600/20 dark:divide-warning-400/30">
                                                @foreach ($hold->changeTexts() as $path => $change)
                                                    <div class="chat-field" data-change="{{ $path }}">
                                                        <dt class="chat-field-label whitespace-normal" title="{{ $change['label'] }}">{{ $change['label'] }}</dt>
                                                        <dd class="chat-field-value flex flex-wrap items-center gap-x-2 gap-y-1">
                                                            <span><span class="text-xs">{{ __('sequences::variables.approved') }}</span> <span data-approved class="font-medium">{{ $change['approved'] ?? __('sequences::variables.empty') }}</span></span>
                                                            <x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0" />
                                                            <span><span class="text-xs">{{ __('sequences::variables.now') }}</span> <span data-current class="font-semibold">{{ $change['current'] ?? __('sequences::variables.empty') }}</span></span>
                                                        </dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        @endif
                                        @foreach ($hold->reasonTexts() as $reason)
                                            <p class="flex items-start gap-2"><x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0 text-warning-600 dark:text-warning-400" />{{ $reason }}</p>
                                        @endforeach
                                        @foreach (['review', 'hold'] as $key)
                                            @error($key)<p role="alert" class="font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                        @endforeach
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if (! $progress['canResolve'])
                                                <p>{{ __('sequences::variables.review_owner') }}</p>
                                            @elseif ($hold->changes)
                                                <x-filament::button size="sm" data-accept-values wire:loading.attr="disabled"
                                                    wire:click="review('{{ $active->id }}', '{{ $hold->stepId }}', '{{ $hold->hold() }}')">
                                                    {{ __('sequences::variables.accept') }}
                                                </x-filament::button>
                                            @else
                                                <x-filament::button size="sm" data-retry-reminder wire:loading.attr="disabled"
                                                    wire:click="retry('{{ $active->id }}', '{{ $progress['currentStep'] }}', '{{ $progress['expectedEvent'] }}')">
                                                    {{ __('sequences::variables.check_again') }}
                                                </x-filament::button>
                                            @endif
                                        </div>
                                    </div>
                                </x-slot>
                            </x-filament::callout>
                        @elseif ($progress['change'])
                            @include('sequences::components.record-change', ['change' => $progress['change'], 'enrollment' => $active])
                        @elseif ($progress['automation'])
                            <x-filament::callout color="warning" icon="lucide-shield-alert" role="alert" data-automation-hold="{{ $progress['automation'] }}" data-recovery="{{ $progress['recovery'] }}"
                                :heading="__('sequences::authority.held')" :description="$progress['automationText']">
                                <x-slot name="footer">
                                    @if ($progress['automation'] !== AutomationHold::UNCERTAIN)
                                        @if ($progress['canResolve'])
                                            <x-filament::button size="sm" data-retry-reminder wire:loading.attr="disabled"
                                                wire:click="retry('{{ $active->id }}', '{{ $progress['currentStep'] }}', '{{ $progress['expectedEvent'] }}')">
                                                {{ __('sequences::variables.check_again') }}
                                            </x-filament::button>
                                        @else
                                            <p class="text-gray-700 dark:text-gray-300">{{ __('sequences::authority.retry_owner') }}</p>
                                        @endif
                                    @endif
                                    @unless (in_array($progress['automation'], [...AutomationHold::CONNECTION, ...AutomationHold::SETTLED_ON_RUN, AutomationHold::STEP], true))
                                        <x-filament::button size="sm" color="gray" data-open-settings x-on:click="tab = 'settings'; preview = false">{{ __('sequences::authority.open_settings') }}</x-filament::button>
                                    @endunless
                                </x-slot>
                            </x-filament::callout>
                        @elseif ($progress['wait'] && ! in_array($progress['wait'], [SequenceMessage::APPROVAL, SequenceMessage::OUTBOX], true))
                            <x-filament::callout icon="lucide-refresh-cw" role="status" data-delivery-wait="{{ $progress['wait'] }}" :description="__('sequences::authority.wait_'.$progress['wait'])">
                                <x-slot name="footer">
                                    <x-filament::button size="sm" color="gray" wire:click="$refresh">{{ __('sequences::progress.refresh') }}</x-filament::button>
                                </x-slot>
                            </x-filament::callout>
                        @elseif ($progress['state'] === 'failed')
                            <x-filament::callout color="warning" icon="lucide-circle-alert" role="alert" :description="$recovery">
                                <x-slot name="footer">
                                    @if ($progress['canResolve'])
                                        <x-filament::button size="sm" data-retry-reminder wire:loading.attr="disabled"
                                            wire:click="retry('{{ $active->id }}', '{{ $progress['currentStep'] }}', '{{ $progress['expectedEvent'] }}')">
                                            {{ __('sequences::progress.retry_task') }}
                                        </x-filament::button>
                                    @else
                                        <p class="text-gray-700 dark:text-gray-300">{{ __('sequences::progress.retry_owner') }}</p>
                                    @endif
                                </x-slot>
                            </x-filament::callout>
                        @elseif ($progress['state'] === 'waiting' && $progress['wait'] === null && $progress['wakeAt'] && in_array($last, ['retrying', 'retried']))
                            <x-filament::callout icon="lucide-clock-3" role="status"
                                :description="__('sequences::progress.retry_at', ['time' => $progress['wakeAt']->setTimezone($zone)->translatedFormat(__('formats.php.date_time')).' · '.str_replace('_', ' ', $zone)])">
                                <x-slot name="footer">
                                    <x-filament::button size="sm" color="gray" wire:click="$refresh">{{ __('sequences::progress.refresh') }}</x-filament::button>
                                </x-slot>
                            </x-filament::callout>
                        @endif
                        @if ($progress['state'] !== 'pending')
                        <section class="sequence-card space-y-3 p-4">
                            @if ($progress['exit'])
                                <p data-run-exit="{{ $progress['exit'] }}" class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-gray-500 dark:text-gray-400">{{ __('sequences::report.exit_label') }}</span>
                                    <span class="font-medium">{{ __('sequences::report.exit.'.$progress['exit']) }}</span>
                                    @if ($active->ended_at)
                                        <time class="ms-auto text-xs text-gray-500 dark:text-gray-400" datetime="{{ $active->ended_at->toIso8601String() }}">{{ __('sequences::report.ended_at', ['time' => $active->ended_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time'))]) }}</time>
                                    @endif
                                </p>
                            @elseif ($progress['next'])
                                <p data-run-next class="flex items-start gap-2">
                                    <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ __('sequences::report.next_label') }}</span>
                                    <span class="min-w-0 font-medium wrap-anywhere">{{ $progress['next'] }}</span>
                                </p>
                            @endif
                            @if ($progress['state'] !== 'dismissed')
                                @error('stale')<p role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                <livewire:sequences.step-controls :enrollment-id="$active->id" :progress="true" :key="'progress-'.$active->id.'-'.$progress['events']->count()" />
                            @endif
                        </section>
                        @endif
                        @if ($progress['message'])
                            @include('sequences::components.message-review', ['mail' => $progress['message'], 'enrollment' => $active])
                        @else
                            @error('message')<p role="alert" data-message-refused class="font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                        @endif
                        </div>
                        @if ($progress['messages'] || $progress['linkable'] !== null)
                            <section data-linked-emails x-data="{ linking: false }"
                                x-on:keydown.escape="if (linking) { $event.stopPropagation(); $event.preventDefault(); linking = false; $refs.link.querySelector('button').focus() }">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="sequence-heading">{{ __('sequences::progress.messages') }}</h3>
                                    @if ($progress['linkable'] !== null)
                                        <p class="me-auto min-w-0 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::progress.link_hint') }}</p>
                                    @endif
                                    @if ($progress['linkable'] !== null)
                                        <span x-ref="link">
                                            <button type="button" data-link-email class="sequence-tool" x-bind:aria-expanded="linking"
                                                x-on:click="linking = !linking; if (linking) $nextTick(() => $refs.choices.querySelector('button')?.focus())">
                                                <x-filament::icon icon="lucide-link" /> {{ __('sequences::progress.link') }}
                                            </button>
                                        </span>
                                    @endif
                                </div>
                                @error('link')<p role="alert" class="mt-1 text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                @if ($progress['messages'])
                                    <ul class="mt-2 divide-y divide-gray-100 dark:divide-white/10">
                                        @foreach ($progress['messages'] as $message)
                                            <li wire:key="linked-{{ $loop->index }}" @if ($message['id']) data-linked="{{ $message['id'] }}" @else data-linked @endif class="flex flex-wrap items-center gap-x-2 py-1.5">
                                                <span class="min-w-0 flex-1 basis-48 truncate font-medium">{{ $message['subject'] ?? __('sequences::progress.linked') }}</span>
                                                @if ($message['mailbox'])
                                                    <span class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $message['mailbox'] }}</span>
                                                @endif
                                                @if ($message['sent_at'])
                                                    <time class="text-xs text-gray-500 dark:text-gray-400" datetime="{{ $message['sent_at']->toIso8601String() }}">{{ $message['sent_at']->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($progress['linkable'] !== null)
                                    <div hidden x-bind:hidden="!linking" x-ref="choices" role="group" aria-labelledby="link-choices-{{ $active->id }}" class="mt-3">
                                        <p id="link-choices-{{ $active->id }}" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('sequences::progress.link_choose', ['address' => $active->address]) }}</p>
                                        <div class="max-h-64 divide-y divide-gray-100 overflow-y-auto rounded-menu border border-gray-200 dark:divide-white/10 dark:border-white/10">
                                            @forelse ($progress['linkable'] as $choice)
                                                <button type="button" wire:key="choice-{{ $choice['id'] }}" data-link-choice="{{ $choice['id'] }}" wire:loading.attr="disabled"
                                                    wire:click="link('{{ $active->id }}', '{{ $choice['id'] }}')" x-on:click="linking = false"
                                                    class="flex min-h-menu-row w-full flex-wrap items-center gap-x-2 px-3 py-1.5 text-start hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-inset dark:hover:bg-white/5">
                                                    <span class="min-w-0 flex-1 basis-48 truncate font-medium">{{ $choice['subject'] }}</span>
                                                    <span class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $choice['mailbox'] }}</span>
                                                    <time class="text-xs text-gray-500 dark:text-gray-400" datetime="{{ $choice['sent_at']->toIso8601String() }}">{{ $choice['sent_at']->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                                                </button>
                                            @empty
                                                <p class="p-3 text-gray-500 dark:text-gray-400">{{ __('sequences::progress.link_empty') }}</p>
                                            @endforelse
                                        </div>
                                    </div>
                                @endif
                            </section>
                        @endif
                        <section>
                        <div class="mb-3 flex items-baseline justify-between gap-2">
                            <h3 id="history-{{ $active->id }}" class="sequence-heading">{{ __('sequences::progress.history') }}</h3>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ str_replace('_', ' ', $zone) }}</span>
                        </div>
                        <ol aria-labelledby="history-{{ $active->id }}" class="ms-2 border-s border-gray-200 ps-6 dark:border-white/15">
                            @foreach ($progress['events'] as $event)
                                @php([$mark, $tone] = match (true) {
                                    $event->reason === 'failed' => ['lucide-circle-x', 'text-danger-600 dark:text-danger-400'],
                                    in_array($event->reason, ['retrying', 'blocked', 'match', 'overlap', 'bounced', 'delivery_delayed', 'send_cancelled', 'departed', 'held', 'outcome_needed'], true) => ['lucide-circle-alert', 'text-warning-600 dark:text-warning-400'],
                                    in_array($event->reason, ['sent', 'message_sent', 'marked_sent', 'message_approved', 'completed', 'reached', 'replied', 'meeting_booked', 'stage_reached', 'record_changed', 'note_added', 'approved', 'finished'], true) => ['lucide-circle-check', 'text-success-600 dark:text-success-400'],
                                    $event->reason === 'paused' => ['lucide-circle-pause', 'text-gray-500 dark:text-gray-400'],
                                    in_array($event->reason, ['stopped', 'dismissed'], true) => ['lucide-circle-stop', 'text-gray-500 dark:text-gray-400'],
                                    in_array($event->reason, ['skipped', 'expired'], true) => ['lucide-circle-slash', 'text-gray-500 dark:text-gray-400'],
                                    default => ['lucide-circle-dot', 'text-gray-400 dark:text-gray-500'],
                                })
                                <li wire:key="event-{{ $event->id }}" class="relative flex flex-wrap items-center gap-x-2 gap-y-0.5 py-2">
                                    <x-filament::icon :icon="$mark" class="absolute -start-8 top-2.5 size-4 rounded-full bg-white dark:bg-gray-900 {{ $tone }}" />
                                    <span>{{ __('sequences::progress.'.match (true) {
                                        in_array($event->blockReason(), Enrollment::HOLDS, true) => 'blocked_'.$event->blockReason(),
                                        AutomationHold::reason($event) !== null => 'automation_held',
                                        $event->reason === 'overlap' => 'pending',
                                        $event->reason === 'match' => 'match_'.($progress['kinds'][$event->id] ?? 'reply'),
                                        default => $event->reason,
                                    }) }}</span>
                                    @if ($progress['details'][$event->id] ?? null)
                                        <span class="text-gray-500 wrap-anywhere dark:text-gray-400" data-event-detail>{{ $progress['details'][$event->id] }}</span>
                                    @endif
                                    @if (in_array($event->reason, ['paused', 'stopped']))
                                        <span class="text-gray-500 wrap-anywhere dark:text-gray-400">{{ $event->detail }}</span>
                                    @endif
                                    @if ($event->actor_id)
                                        <span class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $members[$event->actor_id] ?? __('sequences::sequences.former_member') }} · {{ __('sequences::editor.version', ['number' => $progress['version']]) }}</span>
                                    @endif
                                    <time class="ms-auto text-xs text-gray-500 dark:text-gray-400" datetime="{{ $event->occurred_at->toIso8601String() }}">{{ $event->occurred_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                                </li>
                            @endforeach
                            @foreach ($progress['steps'] as $step)
                                @php($date = $progress['dates'][$step->id])
                                @php($outcome = $progress['events']->where('step_id', $step->id)->whereIn('reason', [...$step->outcomes(), 'expired', 'message_sent', 'marked_sent', 'note_added', 'record_changed', 'record_unchanged', 'skipped'])->first())
                                @php($current = ! $outcome && ! $active->ended_at && $step->id === $progress['currentStep'] && in_array($progress['state'], ['open', 'failed', 'waiting', 'paused']))
                                @php($missed = $outcome && in_array($outcome->reason, ['skipped', 'expired'], true))
                                <li class="relative py-2">
                                    @if ($step->gap)
                                        <div class="relative mb-3 text-xs text-gray-500 dark:text-gray-400">
                                            <x-filament::icon icon="lucide-clock-3" class="absolute -start-7.5 top-0.5 size-3 rounded-full bg-white dark:bg-gray-900" />
                                            {{ Step::describeWait($step->gap, $step->unit) }}
                                        </div>
                                    @endif
                                    <x-filament::icon :icon="match (true) { $missed => 'lucide-circle-slash', $outcome !== null => 'lucide-circle-check', $current => 'lucide-circle-dot', default => 'lucide-circle-dashed' }"
                                        @class(['absolute -start-8 mt-3.5 size-4 rounded-full bg-white dark:bg-gray-900', match (true) {
                                            $missed => 'text-gray-500 dark:text-gray-400',
                                            $outcome !== null => 'text-success-600 dark:text-success-400',
                                            $current => 'text-primary-600 dark:text-primary-400',
                                            default => 'text-gray-400 dark:text-gray-500',
                                        }]) />
                                    <article data-timeline-step @class(['rounded-xl border px-4 py-3', 'border-primary-500 bg-white dark:bg-gray-900' => $current, 'border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900' => $outcome && ! $current, 'border-gray-200 dark:border-white/10' => ! $outcome && ! $current])>
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <x-filament::icon :icon="Step::ICONS[$step->kind]" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                                            <h4 class="min-w-0 font-medium wrap-anywhere">{{ $step->title }}</h4>
                                            @if ($current)
                                                <x-filament::badge size="sm" color="primary" aria-current="step">{{ __('sequences::progress.current') }}</x-filament::badge>
                                                @if ($active->isOverdue(auth()->user()->effectiveTimezone()))
                                                    <x-filament::badge size="sm" color="danger">{{ __('sequences::progress.overdue') }}</x-filament::badge>
                                                @endif
                                            @endif
                                            <span class="text-xs text-gray-500 max-sm:basis-full sm:ms-auto dark:text-gray-400">
                                                @if ($outcome)
                                                    {{ __('sequences::progress.'.$outcome->reason) }} · {{ $outcome->occurred_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}@if ($outcome->actor_id) · <span data-step-actor>{{ $members[$outcome->actor_id] ?? __('sequences::sequences.former_member') }}</span>@endif
                                                @else
                                                    <time datetime="{{ $date->planned_at->toIso8601String() }}">{{ __('sequences::progress.'.($current || $active->ended_at ? 'planned' : 'forecast')) }} · {{ $date->planned_at->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')) }}</time>
                                                @endif
                                            </span>
                                        </div>
                                        <p class="sequence-hint mt-1 flex flex-wrap gap-x-1">
                                            <span>{{ $step->label() }} · {{ $members[$active->assignee($step)] ?? __('sequences::sequences.former_member') }}</span>
                                            @if ($outcome)
                                                <time class="max-sm:basis-full sm:ms-auto" datetime="{{ $date->planned_at->toIso8601String() }}">{{ __('sequences::progress.planned') }} · {{ $date->planned_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                                            @endif
                                            @if (! $date->original_at->equalTo($date->planned_at))
                                                <span @class(['max-sm:basis-full', 'sm:ms-auto' => ! $outcome, 'sm:ms-2' => $outcome])>{{ __('sequences::progress.original') }} · {{ $date->original_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</span>
                                            @endif
                                        </p>
                                        <div class="space-y-3 wrap-anywhere has-[>*]:mt-3">
                                            @if ($step->notes)<p class="whitespace-pre-wrap text-gray-600 dark:text-gray-300">{{ $step->notes }}</p>@endif
                                            @if ($step->kind === 'update')
                                                <ul data-step-changes class="text-gray-600 dark:text-gray-300">
                                                    @foreach ($progress['writes'][$step->id] ?? [] as $write)
                                                        <li class="flex flex-wrap items-baseline gap-x-2">
                                                            <span>{{ $write['label'] }}</span>
                                                            <x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0 self-center text-gray-400" />
                                                            <span class="font-medium text-gray-950 dark:text-white">{{ $write['text'] ?? __('sequences::record.cleared') }}</span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                            @php($frozen = $progress['prepared'][$step->id] ?? null)
                                            @php($shown = $frozen ?? $progress['previews'][$step->id] ?? null)
                                            @if ($shown)
                                                <div data-step-text="{{ $frozen ? 'frozen' : 'preview' }}" class="border-t border-gray-200 pt-3 dark:border-white/10 {{ $frozen ? '' : 'border-dashed' }}">
                                                    <p class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                                                        <x-filament::icon :icon="$frozen ? 'lucide-lock' : 'lucide-eye'" class="size-3.5 shrink-0" />
                                                        {{ $frozen
                                                            ? __('sequences::variables.prepared', ['time' => Date::parse($frozen->preparedAt)->setTimezone($zone)->translatedFormat(__('formats.php.date_time'))])
                                                            : __('sequences::variables.live') }}
                                                    </p>
                                                    @if ($step->subject !== '')
                                                        <p class="sequence-text mt-1 font-medium"><span class="sr-only">{{ __('sequences::variables.subject') }}:</span> {!! $frozen ? e($frozen->subject) : $shown->subjectPreview !!}</p>
                                                    @endif
                                                    <div class="sequence-text mt-1">{!! $frozen ? $frozen->bodyForMember() : $shown->bodyPreview !!}</div>
                                                    @if (! $frozen && $shown->pending)
                                                        <p class="mt-2 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-circle-dashed" class="size-3.5 shrink-0" />{{ __('sequences::variables.future') }}</p>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </article>
                                </li>
                            @endforeach
                        </ol>
                        </section>
                    </div></div>
                </div>
            @endif
        </section>
    </div>
</div>
