@use('Relaticle\Sequences\Filament\Pages\EditSequence')
@use('App\Enums\CrmEntity')
@use('Illuminate\Support\Facades\Date')
@use('Relaticle\Sequences\Data\AutomationHold')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Models\Enrollment')
@use('Relaticle\Sequences\Models\SequenceMessage')

<div x-data="{
        showing: false, selecting: false, asked: null, filter: null, shown: 0,
        init() {
            this.showing = new URL(location.href).searchParams.has('enrollment');
            this.$wire.$interceptMessage(({ message, onSuccess }) => {
                onSuccess(({ onMorphed }) => onMorphed(() => {
                    if (document.activeElement === document.body && (this.filter || [...message.actions].some(action => action.name === 'clearFilters'))) {
                        (this.$refs.empty ?? this.$refs.list.querySelector(`[data-${this.filter}-filter]`) ?? this.selectedRow() ?? this.$refs.search).focus({ preventScroll: true });
                    }
                    if (document.activeElement === document.body && [...message.actions].some(action => action.name === 'more')) {
                        this.$refs.list.querySelectorAll('[data-target]')[this.shown]?.focus();
                    }
                    if (document.activeElement === document.body && this.selecting && !this.$wire.asking && [...message.actions].some(action => ['ask', 'change'].includes(action.name))) {
                        this.$nextTick(() => (this.$refs.list.querySelector(`[data-ask=${this.asked}]:enabled`) ?? this.$refs.list.querySelector('[data-tick-all]')).focus());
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
        showChosen(totals) {
            requestAnimationFrame(() => {
                const chosen = totals.querySelector('[aria-pressed=true]');
                if (chosen) totals.scrollLeft = chosen.offsetLeft - (totals.clientWidth - chosen.offsetWidth) / 2;
            });
        },
        select(on) {
            this.selecting = on;
            if (on) return;
            this.$wire.chosen = [];
            this.$wire.everyone = false;
            this.$wire.ask(null);
        },
        selectedRow() {
            return this.$refs.list.querySelector('[data-target][aria-current=true]');
        },
        back() {
            this.showing = false;
            this.$nextTick(() => (this.$refs.empty ?? this.selectedRow() ?? this.$refs.search).focus());
        },
    }" x-effect="syncLink(tab === 'recipients' ? $wire.selected : null)" x-on:show-recipients.window="showing = true"
    x-on:step-updated="$wire.refreshStep($event.detail.enrollment)" class="flex h-full flex-col">
    <span hidden wire:key="count-{{ $count }}" x-init="$dispatch('recipient-count', {{ $count }})"></span>
    @php($filtered = $status !== '' || array_filter($report['filters']))
    @php($blank = $report['runs'] === 0 && $report['proposals'] === 0 && ! $filtered)
    @includeWhen($batch, 'sequences::components.batch-strip')
    @if ($blank)
        <div wire:key="no-enrollments" data-no-enrollments x-ref="empty" tabindex="-1" class="grid flex-1 place-content-center focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-inset">
            <x-filament::empty-state :contained="false" icon="lucide-users-round" icon-color="gray"
                :heading="__('sequences::progress.empty_heading')" :description="__($versionId ? 'sequences::progress.empty' : 'sequences::editor.publish_first')" />
        </div>
    @endif
    @unless ($blank)
        @include('sequences::components.insights')
    @endunless
    <div wire:key="enrollments" class="flex min-h-0 flex-1" @if ($blank) hidden @endif>
        <aside x-ref="list" aria-label="{{ __('sequences::progress.recipients') }}" x-bind:class="showing && 'max-md:hidden'" class="flex w-full shrink-0 flex-col overflow-y-auto border-gray-200 md:w-80 md:border-e xl:w-96 dark:border-white/10">
            <div class="sequence-gutter flex h-14 shrink-0 items-center gap-2 border-b border-gray-200 has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-primary-500 has-[input:focus-visible]:ring-inset dark:border-white/10">
                <x-filament::icon icon="lucide-search" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                <input type="search" x-ref="search" data-search-recipients wire:model.live.debounce.250ms="search" maxlength="255"
                    placeholder="{{ __('sequences::progress.search') }}" aria-label="{{ __('sequences::progress.search') }}"
                    class="h-8 min-w-0 flex-1 border-0 bg-transparent p-0 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400" />
                <x-filament::loading-indicator wire:loading class="size-4 shrink-0" />
                @includeWhen(! $report['filters']['owner'] && count($report['owners']) > 1, 'sequences::components.owner-filter')
                @if ($canEnroll && $rows->isNotEmpty())
                    <button type="button" data-select-people class="sequence-tool relative -me-1.5 pointer-coarse:after:absolute pointer-coarse:after:-inset-1" x-bind:aria-pressed="selecting" x-on:click="select(!selecting)" title="{{ __('sequences::bulk.select') }}">
                        <x-filament::icon icon="lucide-list-checks" /><span class="sr-only">{{ __('sequences::bulk.select') }}</span>
                    </button>
                @endif
            </div>
            @php($summary = trans_choice('sequences::report.'.($opened === $report['runs'] ? 'total' : 'opened'), $report['runs'], ['count' => $report['runs'], 'opened' => $opened]))
            <span data-insights-runs role="status" class="sr-only">{{ $summary }}</span>
            @include('sequences::components.recipient-filters')
            @includeWhen($canEnroll, 'sequences::components.change-runs')
            <div class="min-h-24 flex-1 divide-y divide-gray-100 overflow-y-auto pb-6 dark:divide-white/10">
                @php($rowClass = 'sequence-gutter flex w-full cursor-pointer items-start gap-3 py-3 text-start hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-inset aria-[current=true]:bg-gray-100/70 dark:hover:bg-white/5 dark:aria-[current=true]:bg-white/10')
                @foreach ($proposals as $row)
                    @php($title = $row->target?->getAttribute(CrmEntity::from($row->target_type)->titleColumn()))
                    <button type="button" wire:key="proposal-{{ $row->id }}" wire:click="selectProposal('{{ $row->id }}')" data-proposal="{{ $row->id }}" data-target="{{ $row->target_id }}"
                        @if ($proposal === $row->id) aria-current="true" @endif
                        class="{{ $rowClass }}">
                        <span class="grid size-7 shrink-0 place-content-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                            <x-filament::icon :icon="CrmEntity::from($row->target_type)->icon()" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="me-auto truncate font-medium" title="{{ $title }}">{{ $title }}</span>
                                <time class="shrink-0 text-xs text-gray-500 dark:text-gray-400" datetime="{{ $row->matched_at->toIso8601String() }}">{{ $row->matched_at->diffForHumans(short: true) }}</time>
                            </span>
                            <span class="sequence-hint block truncate">{{ $entry->reason($row) }}</span>
                            <span class="mt-1 flex">
                                @include('sequences::components.row-state', ['state' => 'proposed'])
                            </span>
                        </span>
                    </button>
                @endforeach
                @forelse ($rows as $row)
                    <div wire:key="recipient-{{ $row->id }}" class="flex has-aria-[current=true]:bg-gray-100/70 dark:has-aria-[current=true]:bg-white/10">
                    @if ($canEnroll)
                        <label x-cloak x-show="selecting" class="sequence-gutter flex shrink-0 cursor-pointer items-center pe-3!">
                            <x-filament::input.checkbox data-tick="{{ $row->id }}" value="{{ $row->id }}" wire:model="chosen" x-show="!$wire.everyone" :aria-label="__('sequences::bulk.tick', ['name' => $labels[$row->id]])" />
                            <x-filament::input.checkbox checked disabled x-cloak x-show="$wire.everyone" :aria-label="__('sequences::bulk.tick', ['name' => $labels[$row->id]])" />
                        </label>
                    @endif
                    <button type="button" wire:click="select('{{ $row->id }}')" data-target="{{ $row->target_id }}"
                        @if ($selected === $row->id) aria-current="true" @endif
                        class="{{ $rowClass }} min-w-0 flex-1 aria-[current=true]:bg-transparent!" x-bind:class="selecting && 'ps-0!'">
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
                            @php($address = $row->address ?? ($row->target_id !== $row->recipient_id ? $row->protected_values['recipient'] : ''))
                            @if ($address)
                                <span class="sequence-hint block truncate" title="{{ $address }}">{{ $address }}</span>
                            @endif
                            <span class="mt-1 flex flex-wrap items-center gap-1.5">
                                @include('sequences::components.row-state', ['state' => $row->progressState()])
                                @if ($row->isOverdue(auth()->user()->effectiveTimezone()))
                                    <x-filament::badge size="sm" color="danger" data-overdue class="shrink-0">{{ __('sequences::progress.overdue') }}</x-filament::badge>
                                @endif
                            </span>
                        </span>
                    </button>
                    </div>
                @empty
                    @if ($proposals->isEmpty() && ! $blank)
                        <x-filament::empty-state :contained="false" icon="lucide-funnel-x" icon-color="gray" role="status"
                            :heading="__('filament/panel.tables.filters.empty_heading', ['records' => __('sequences::report.plural_label')])" />
                    @endif
                @endforelse
                @if ($more)
                    <button type="button" class="fi-filter-ghost fi-set mx-auto my-2" wire:click="more"
                        x-on:click="shown = $refs.list.querySelectorAll('[data-target]').length" data-more><x-filament::icon icon="lucide-chevron-down" /> {{ __('sequences::progress.more') }}</button>
                @endif
            </div>
        </aside>
        <section class="flex min-w-0 flex-1 flex-col" x-bind:class="!showing && 'max-md:hidden'" x-on:keydown.escape.stop.prevent="back()">
            <button type="button" data-back-recipients x-on:click="back()" class="sequence-tool mx-2 mt-2 self-start md:hidden!">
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
                    <div class="sequence-gutter min-h-0 flex-1 overflow-y-auto pt-6 pb-6">
                        <section class="sequence-card sequence-now max-w-3xl">
                            <div class="p-4">
                                <p class="sequence-hint flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span>{{ $entry->origin($row) }}</span>
                                    <time class="sm:ms-auto" datetime="{{ $row->matched_at->toIso8601String() }}">{{ $row->matched_at->setTimezone(auth()->user()->effectiveTimezone())->translatedFormat(__('formats.php.date_time')) }}</time>
                                </p>
                                <h3 data-proposal-reason class="mt-1 text-base font-semibold wrap-anywhere">{{ $entry->reason($row) }}</h3>
                                <p class="mt-1 text-gray-600 dark:text-gray-300">{{ __('sequences::trigger.proposal_hint') }}</p>
                            </div>
                            @if ($row->unclear)
                                <x-filament::callout color="warning" icon="lucide-circle-help" data-proposal-unclear="{{ $row->unclear }}"
                                    :heading="__('sequences::trigger.unclear')" :description="$entry->unclear($row)" />
                            @endif
                            @if ($canEnroll)
                                <div class="p-4">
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
                                </div>
                            @endif
                        </section>
                    </div>
                </div>
            @elseif ($active)
                @php($members = $progress['members'])
                @php($zone = $progress['zone'])
                @php($last = $progress['events']->whereNotIn('reason', ['opted_out', 'bounced'])->last()?->reason)
                <div data-timeline wire:key="timeline-{{ $active->id }}" class="flex min-h-0 flex-1 flex-col">
                    <header class="sequence-gutter flex min-h-14 shrink-0 items-start gap-3 border-b border-gray-200 py-2 dark:border-white/10">
                        @if ($active->recipient?->getFilamentAvatarUrl())
                            <x-filament::avatar :src="$active->recipient->getFilamentAvatarUrl()" alt="" />
                        @endif
                        <div class="min-w-0 flex-1">
                            <h2 tabindex="-1" x-ref="heading" class="truncate font-semibold focus:outline-none" title="{{ $labels[$active->id] }}">{{ $labels[$active->id] }}</h2>
                            <p class="sequence-hint wrap-anywhere">{{ implode(' · ', array_filter([
                                $active->recipient_id && $active->recipient_id !== $active->target_id ? $active->protected_values['recipient'] : null,
                                $active->address,
                            ])) }}</p>
                            <p class="sequence-hint wrap-anywhere">{{ __('sequences::report.owner') }}: {{ $members[$active->owner_id] ?? __('sequences::sequences.former_member') }}</p>
                        </div>
                        @php($look = Enrollment::stateLook($active->progressState()))
                        <x-filament::badge :color="$look['color']" :icon="$look['icon']" class="shrink-0"><span data-run-state>{{ Enrollment::stateLabel($active->progressState()) }}</span></x-filament::badge>
                    </header>
                    <div class="sequence-gutter min-h-0 flex-1 overflow-y-auto pt-4 pb-6 md:pt-6"><div class="flex max-w-3xl flex-col gap-6 md:gap-8">
                        @include('sequences::components.run-now')
                        @include('sequences::components.run-steps')
                        @if ($progress['messages'] || $progress['linkable'] !== null)
                            <section data-linked-emails x-data="{ linking: false }"
                                x-on:keydown.escape="if (linking) { $event.stopPropagation(); $event.preventDefault(); linking = false; $refs.link.querySelector('button').focus() }">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="me-auto font-medium">{{ __('sequences::progress.messages') }}</h3>
                                    @if ($progress['linkable'] !== null)
                                        <span x-ref="link">
                                            <button type="button" data-link-email class="sequence-tool" x-bind:aria-expanded="linking"
                                                x-on:click="linking = !linking; if (linking) $nextTick(() => $refs.choices.querySelector('button')?.focus())">
                                                <x-filament::icon icon="lucide-link" /> {{ __('sequences::progress.link') }}
                                            </button>
                                        </span>
                                        <p class="sequence-hint basis-full">{{ __('sequences::progress.link_hint') }}</p>
                                    @endif
                                </div>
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
                                        <p id="link-choices-{{ $active->id }}" class="sequence-hint mb-1 font-medium wrap-anywhere">{{ __('sequences::progress.link_choose', ['address' => $active->address]) }}</p>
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
                        <section data-run-activity>
                        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
                            <h3 id="history-{{ $active->id }}" class="font-medium">{{ __('sequences::progress.history') }}</h3>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ str_replace('_', ' ', $zone) }}</span>
                        </div>
                        <ol aria-labelledby="history-{{ $active->id }}" class="ms-2 border-s border-gray-200 ps-6 dark:border-white/15">
                            @foreach ($progress['events']->reverse() as $event)
                                @php([$mark, $tone] = match (true) {
                                    $event->reason === 'failed' => ['lucide-circle-x', 'text-danger-600 dark:text-danger-400'],
                                    in_array($event->reason, ['retrying', 'blocked', 'match', 'overlap', 'bounced', 'delivery_delayed', 'send_cancelled', 'departed', 'held'], true) => ['lucide-circle-alert', 'text-warning-600 dark:text-warning-400'],
                                    in_array($event->reason, ['sent', 'message_sent', 'marked_sent', 'message_approved', 'completed', 'contacted', 'replied', 'meeting_booked', 'stage_reached', 'record_changed', 'note_added', 'approved', 'finished'], true) => ['lucide-circle-check', 'text-success-600 dark:text-success-400'],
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
                                    <time class="sequence-hint tabular-nums max-sm:basis-full sm:ms-auto" datetime="{{ $event->occurred_at->toIso8601String() }}">{{ $event->occurred_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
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
