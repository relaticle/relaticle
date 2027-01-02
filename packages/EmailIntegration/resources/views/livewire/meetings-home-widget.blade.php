@php
    $mailboxConnected = $this->isMailboxConnected();
    $mailboxSyncing = $mailboxConnected && $this->isMailboxSyncing();
@endphp

<div id="meetings" class="mt-14 scroll-mt-20 rounded-xl max-sm:mt-3" data-testid="meetings-home">
    <div class="mb-3 flex items-center justify-between gap-3 max-sm:mb-1">
        <h2 class="fi-home-heading flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
            <x-filament::icon icon="lucide-calendar" class="size-4 shrink-0 text-gray-400 max-sm:hidden dark:text-gray-500" />
            <span>{{ __('filament/pages/dashboard.meetings.heading') }}</span>
            @if ($mailboxConnected && ! $mailboxSyncing)
                <span class="text-gray-400 dark:text-gray-500">{{ $this->meetings->count() }}</span>
            @endif
        </h2>
        @if (! $mailboxSyncing)
            <div class="flex shrink-0 items-center gap-1 max-sm:-me-3 max-sm:gap-0">
                {{-- The prefix is server-rendered and the date comes from the picker's
                     own state, so a click anywhere on "Today, Sep 10" opens the calendar. --}}
                <div class="fi-meetings-date flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                    <span
                        aria-hidden="true"
                        class="cursor-pointer max-sm:text-base max-[22.5rem]:hidden"
                        x-on:click="$el.parentElement.querySelector('.fi-meetings-date-trigger')?.click()"
                    >{{ $this->datePrefix() }}</span>
                    {{ $this->getSchema('datePickerSchema') }}
                </div>

                <x-filament::icon-button
                    color="gray"
                    size="xs"
                    class="max-sm:m-0 max-sm:size-11"
                    icon="lucide-chevron-left"
                    :label="__('filament/pages/dashboard.meetings.previous_day')"
                    wire:click="previousDay"
                />
                <x-filament::icon-button
                    color="gray"
                    size="xs"
                    class="max-sm:m-0 max-sm:size-11"
                    icon="lucide-chevron-right"
                    :label="__('filament/pages/dashboard.meetings.next_day')"
                    wire:click="nextDay"
                />

                <x-filament::dropdown placement="bottom-end" teleport>
                    <x-slot name="trigger">
                        <x-filament::icon-button
                            color="gray"
                            size="sm"
                            class="max-sm:m-0 max-sm:size-11"
                            icon="lucide-ellipsis-vertical"
                            :label="__('filament/pages/dashboard.meetings.more_actions')"
                        />
                    </x-slot>

                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item
                            icon="lucide-calendar-days"
                            wire:click="goToToday"
                        >
                            {{ __('filament/pages/dashboard.meetings.go_to_today') }}
                        </x-filament::dropdown.list.item>

                        <x-filament::dropdown.list.item
                            tag="a"
                            icon="lucide-settings"
                            :href="\Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage::getUrl()"
                        >
                            {{ __('filament/pages/dashboard.meetings.calendar_settings') }}
                        </x-filament::dropdown.list.item>
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            </div>
        @endif
    </div>

    @if ($mailboxSyncing)
        @include('email-integration::livewire.partials.mailbox-sync-status')
    @elseif (! $mailboxConnected)
        <div class="rounded-xl border border-dashed border-[var(--surface-block-border)] px-6 py-10 text-center max-sm:py-5" data-testid="meetings-disconnected">
            <p class="text-sm font-medium text-gray-900 dark:text-white">
                {{ __('filament/pages/dashboard.meetings.disconnected.title') }}
            </p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {{ __('filament/pages/dashboard.meetings.disconnected.description') }}
            </p>
            <div class="mt-4 flex flex-wrap justify-center gap-3 max-sm:[&_.fi-btn]:w-full">
                {{ $this->connectGmailAction }}

                @if ($this->connectAzureAction->isVisible())
                    {{ $this->connectAzureAction }}
                @endif
            </div>
        </div>
    @elseif ($this->meetings->isEmpty())
        @php
            $nextDayWithMeetings = $this->nextDayWithMeetings();
        @endphp
        <div class="rounded-xl border border-dashed border-[var(--surface-block-border)] px-6 py-10 text-center max-sm:py-5">
            <p class="text-sm font-medium text-gray-900 dark:text-white">
                {{ __('filament/pages/dashboard.meetings.empty.title') }}
            </p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {{ __('filament/pages/dashboard.meetings.empty.description') }}
            </p>
            @if ($nextDayWithMeetings !== null)
                <div class="mt-4 flex justify-center">
                    <x-filament::button
                        color="gray"
                        size="sm"
                        outlined
                        icon="lucide-calendar-days"
                        wire:click="goToNextDayWithMeetings"
                        wire:loading.attr="disabled"
                    >
                        {{ __('filament/pages/dashboard.meetings.empty.next_with_meetings') }}
                    </x-filament::button>
                </div>
            @endif
        </div>
    @else
        <ul class="divide-y divide-[var(--surface-block-border)] overflow-hidden rounded-xl border border-[var(--surface-block-border)] bg-[var(--surface-block-bg)]">
            @foreach (array_slice($this->meetingCards, 0, $this->visibleCount) as $card)
                @php
                    $responseStatus = $card['response_status'];
                    $dotColor = $responseStatus->getColor();
                    $time = $card['time'];
                    $happeningNow = $card['happening_now'];
                    $isPast = $card['is_past'];
                    $meetingKey = $card['id'];
                    $openTarget = "openMeeting('{$meetingKey}')";
                    $timeIcon = $card['all_day']
                        ? 'lucide-calendar-days'
                        : 'lucide-clock';
                @endphp
                <li
                    wire:key="meeting-home-{{ $meetingKey }}"
                    data-testid="meeting-card"
                >
                    <div class="flex items-center gap-3 overflow-hidden pl-4 transition max-sm:min-h-13 hover:bg-gray-50 dark:hover:bg-white/5">
                        <button
                            type="button"
                            data-testid="meeting-card-row"
                            class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 py-3 pr-4 max-sm:flex-wrap max-sm:gap-y-0 max-sm:py-2 text-left focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-default"
                            wire:click="{{ $openTarget }}"
                            wire:loading.attr="disabled"
                            wire:loading.class="pointer-events-none opacity-60"
                            wire:target="{{ $openTarget }}"
                            aria-label="{{ __('filament/pages/dashboard.meetings.open_named', ['title' => $card['title']]) }}"
                        >
                            <span class="inline-flex size-4 shrink-0 items-center justify-center">
                                <span
                                    wire:loading.remove
                                    wire:target="{{ $openTarget }}"
                                    @class([
                                        'size-1.5 rounded-full',
                                        'bg-success-500' => $dotColor === 'success',
                                        'bg-danger-500' => $dotColor === 'danger',
                                        'bg-warning-500' => $dotColor === 'warning',
                                        'bg-gray-400' => $dotColor === 'gray',
                                    ])
                                    aria-hidden="true"
                                ></span>
                                <x-filament::loading-indicator
                                    wire:loading
                                    wire:target="{{ $openTarget }}"
                                    @class([
                                        'size-4',
                                        'text-success-500' => $dotColor === 'success',
                                        'text-danger-500' => $dotColor === 'danger',
                                        'text-warning-500' => $dotColor === 'warning',
                                        'text-gray-400' => $dotColor === 'gray',
                                    ])
                                    role="status"
                                    aria-label="{{ __('filament/pages/dashboard.meetings.open_named', ['title' => $card['title']]) }}"
                                />
                            </span>

                            <span
                                data-testid="meeting-card-title"
                                @class([
                                    'min-w-0 flex-1 truncate text-sm max-sm:text-base',
                                    'text-gray-400 line-through dark:text-gray-500' => $isPast,
                                    'text-gray-900 dark:text-white' => ! $isPast,
                                ])
                            >
                                {{ $card['title'] }}
                            </span>

                            <time
                                class="inline-flex shrink-0 items-center gap-1.5 text-xs text-gray-500 max-sm:basis-full max-sm:ps-7 max-sm:text-sm dark:text-gray-400"
                                datetime="{{ $time['datetime'] }}"
                            >
                                <x-filament::icon
                                    :icon="$timeIcon"
                                    class="size-3.5 shrink-0 text-gray-400 max-sm:hidden dark:text-gray-500"
                                />
                                <span class="whitespace-nowrap tabular-nums">{{ $time['range'] }}</span>
                                @if ($happeningNow)
                                    <x-filament::badge color="primary" size="sm">
                                        {{ __('filament/pages/dashboard.meetings.happening_now') }}
                                    </x-filament::badge>
                                @endif
                            </time>
                        </button>
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($this->hasMoreMeetings())
            <button
                type="button"
                data-testid="meetings-load-more"
                wire:click="loadMore"
                wire:loading.attr="disabled"
                class="mt-1 w-full rounded-sm py-2 max-sm:min-h-11 max-sm:text-sm text-center text-xs text-gray-500 transition hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-wait dark:text-gray-400 dark:hover:text-white"
            >
                {{ __('filament/pages/dashboard.meetings.load_more') }}
            </button>
        @endif
    @endif

    <x-filament-actions::modals />
</div>
