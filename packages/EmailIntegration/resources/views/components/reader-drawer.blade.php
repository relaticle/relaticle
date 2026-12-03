@props([
    'email',
    'pendingAccessRequests',
    'thread',
    'bodies',
    'expanded' => [],
    'row' => null,
    'canUnlink' => false,
    'adjacent' => null,
    'unavailable' => false,
    'triage' => false,
])

@php
    $storedWidth = "(() => { try { return Math.min(70, Math.max(40, Number(localStorage.getItem('relaticle.emailReader.width')) || 55)) } catch { return 55 } })()";
@endphp

@if ($email === null && $unavailable)
    <aside
        wire:key="email-reader-unavailable"
        x-data="{ width: {{ $storedWidth }} }"
        style="--ei-reader-width: 55vw"
        x-bind:style="{ '--ei-reader-width': width + 'vw' }"
        x-init="$nextTick(() => document.getElementById('email-reader-heading')?.focus())"
        role="dialog"
        aria-modal="false"
        data-email-reader
        aria-labelledby="email-reader-heading"
        x-on:keydown.escape.window="$event.defaultPrevented || document.querySelector('.fi-modal-open, .fi-dropdown-panel[style*=\'display: block\']') || $wire.deselectEmail()"
        class="fi-email-reader-drawer fixed inset-0 z-40 flex flex-col bg-white shadow-xl ring-1 ring-gray-950/10 sm:inset-y-0 sm:left-auto sm:right-0 sm:w-[var(--ei-reader-width)] lg:max-w-[calc(100vw-var(--sidebar-width,0px))] dark:bg-gray-900 dark:ring-white/10"
    >
        <div class="flex justify-end px-4 py-3 sm:px-6">
            <button
                wire:click="deselectEmail"
                data-reader-action="close"
                type="button"
                aria-label="{{ __('filament/emails/composer.actions.close') }}"
                class="-me-1.5 rounded-lg p-1.5 text-gray-400 outline-none transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-gray-800 dark:hover:text-gray-200"
            >
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <div class="flex flex-1 flex-col items-center justify-center gap-3 px-6 pb-24 text-center">
            <div class="flex size-10 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                <x-lucide-lock class="size-5" aria-hidden="true" />
            </div>
            <div class="max-w-xs space-y-1">
                <h2 id="email-reader-heading" tabindex="-1" class="text-sm font-semibold text-gray-950 outline-none dark:text-white">
                    {{ __('filament/pages/email-inbox.drawer.not_available') }}
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('filament/pages/email-inbox.drawer.not_available_hint') }}
                </p>
            </div>
        </div>
    </aside>
@elseif ($email !== null)
    @php
        $authUser = auth()->user();
        $newest = $thread->last() ?? $email;
        $replyTarget = $thread->last(fn (\Relaticle\EmailIntegration\Models\Email $message): bool => $authUser->can('viewBody', $message));
        $subject = html_entity_decode((string) $newest->subject, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $iconButton = 'rounded-lg p-1.5 text-gray-400 outline-none transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-500 disabled:pointer-events-none disabled:opacity-40 dark:hover:bg-gray-800 dark:hover:text-gray-200';
    @endphp

    {{-- Mounted per email with no x-show, like the overlay: Alpine visibility state does
         not survive Livewire morphing this element. --}}
    <aside
        x-data="{
            leaving: null,

            closing: false,

            width: {{ $storedWidth }},

            resizing: false,

            resizeTo(vw, persist = true) {
                this.width = Math.round(Math.min(70, Math.max(40, vw)))

                if (persist) {
                    try {
                        localStorage.setItem('relaticle.emailReader.width', this.width)
                    } catch {}
                }
            },

            leaveReader(then) {
                this.leaving ??= (async () => {
                    try {
                        const dock = $el.querySelector('[data-inline-composer][wire\\:id]')

                        if (dock) {
                            await window.Livewire.find(dock.getAttribute('wire:id')).call('close')
                        }

                        await then()
                    } finally {
                        this.leaving = null
                    }
                })()

                return this.leaving
            },

            async closeReader() {
                if (this.closing) {
                    return
                }

                this.closing = true
                let conversationKey = $el.dataset.conversationKey

                if (this.leaving) {
                    await this.leaving
                    conversationKey = document.querySelector('[data-conversation-key]')?.dataset.conversationKey
                    await $wire.deselectEmail()
                } else {
                    await this.leaveReader(() => $wire.deselectEmail())
                }

                const row = (conversationKey && document.querySelector(`[data-conversation='${CSS.escape(conversationKey)}'] > button`))
                    || document.querySelector('[data-conversation] > button')

                row?.focus()
            },
        }"
        x-init="$nextTick(() => document.getElementById('email-reader-heading')?.focus())"
        wire:key="email-reader-{{ $email->getKey() }}"
        data-conversation-key="{{ $email->conversation_key }}"
        data-last-inbound="{{ $row?->lastInboundAt?->utc()->format('Y-m-d\TH:i:s\Z') }}"
        @if ($replyTarget !== null) data-reply-target="{{ $replyTarget->getKey() }}" @endif
        style="--ei-reader-width: 55vw"
        x-bind:style="{ '--ei-reader-width': width + 'vw', ...(closing ? { display: 'none' } : {}) }"
        x-bind:class="resizing && 'select-none'"
        x-on:keydown.escape.window="$event.defaultPrevented || document.querySelector('.fi-modal-open, .fi-dropdown-panel[style*=\'display: block\']') || closeReader()"
        x-on:email-reader-leave.window="$event.preventDefault(); leaveReader($event.detail.then)"
        role="dialog"
        aria-modal="false"
        data-email-reader
        aria-labelledby="email-reader-heading"
        {{ $attributes->class(['fi-email-reader-drawer group/reader fixed inset-0 z-40 flex flex-col bg-white shadow-xl ring-1 ring-gray-950/10 sm:inset-y-0 sm:left-auto sm:right-0 sm:w-[var(--ei-reader-width)] lg:max-w-[calc(100vw-var(--sidebar-width,0px))] dark:bg-gray-900 dark:ring-white/10']) }}
    >
        <div
            role="separator"
            aria-orientation="vertical"
            aria-label="{{ __('filament/pages/email-inbox.drawer.resize') }}"
            aria-valuemin="40"
            aria-valuemax="70"
            x-bind:aria-valuenow="width"
            x-bind:aria-valuetext="@js(__('filament/pages/email-inbox.drawer.resize_value')).replace(':width', width)"
            tabindex="0"
            x-on:pointerdown="resizing = true; $el.setPointerCapture($event.pointerId)"
            x-on:pointermove="resizing && resizeTo((window.innerWidth - $event.clientX) / window.innerWidth * 100, false)"
            x-on:pointerup="resizing = false; resizeTo(width)"
            x-on:pointercancel="resizing = false; resizeTo(width)"
            x-on:keydown.left.prevent="resizeTo(width + 5)"
            x-on:keydown.right.prevent="resizeTo(width - 5)"
            class="absolute inset-y-0 left-0 z-10 hidden w-1.5 -translate-x-1/2 cursor-col-resize touch-none outline-none transition-colors hover:bg-primary-500/40 focus-visible:bg-primary-500 sm:block"
        ></div>

        @php
            $followUpTarget = $thread->last(fn (\Relaticle\EmailIntegration\Models\Email $message): bool => $message->user_id === $authUser->getKey() && $message->direction === \Relaticle\EmailIntegration\Enums\EmailDirection::OUTBOUND);
            $canMarkUnread = $triage && filled($email->conversation_key);
            $canForward = $replyTarget !== null;
            $canRequestAccess = $authUser->cannot('viewBody', $email) && $authUser->can('requestAccess', $email) && ! $email->hasPendingAccessRequestFrom($authUser);
        @endphp

        <header class="shrink-0 border-b border-gray-200 px-4 py-3 sm:px-6 dark:border-gray-700">
            <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                <h2 id="email-reader-heading" tabindex="-1" class="min-w-0 basis-full break-words py-1 text-base font-semibold leading-snug text-gray-900 outline-none sm:basis-0 sm:flex-1 dark:text-white">
                    @if ($authUser->can('viewSubject', $newest))
                        {{ $subject ?: __('filament/pages/email-inbox.subject.none') }}
                    @else
                        <span class="text-sm font-normal italic text-gray-400 dark:text-gray-500">{{ __('filament/pages/email-inbox.subject.hidden') }}</span>
                    @endif
                    @if ($thread->count() > 1)
                        <span class="ms-1 whitespace-nowrap font-normal text-gray-500 dark:text-gray-400">{{ trans_choice('filament/pages/email-inbox.drawer.message_count', $thread->count(), ['count' => $thread->count()]) }}</span>
                    @endif
                </h2>

                <div class="-me-1.5 ms-auto flex shrink-0 items-center gap-1" data-reader-actions>
                    @if ($adjacent !== null)
                        <div class="flex items-center">
                            @foreach (['previous' => 'lucide-chevron-up', 'next' => 'lucide-chevron-down'] as $direction => $icon)
                                <button
                                    type="button"
                                    data-reader-action="{{ $direction }}"
                                    x-on:click="leaveReader(() => $wire.openAdjacentConversation('{{ $direction }}'))"
                                    @disabled($adjacent[$direction] === null)
                                    aria-label="{{ __("filament/pages/email-inbox.drawer.{$direction}") }}"
                                    x-bind:title="$store.shortcuts?.hint('{{ $direction }}', @js(__("filament/pages/email-inbox.drawer.{$direction}")))"
                                    x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('{{ $direction }}')"
                                    class="{{ $iconButton }}"
                                >
                                    <x-filament::icon :icon="$icon" class="h-4 w-4" />
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($triage && filled($email->conversation_key))
                        @php
                            $triageKeys = [$email->conversation_key];
                            $triageSeen = [$email->conversation_key => $row?->lastInboundAt?->utc()->format('Y-m-d\TH:i:s\Z')];
                            $nextEmailId = ($adjacent['next'] ?? null)?->viewerCopyEmailId;
                        @endphp

                        @if ($row?->isDone)
                            <x-filament::button
                                size="sm"
                                color="gray"
                                icon="lucide-archive-restore"
                                data-reader-action="reopen"
                                aria-label="{{ __('filament/pages/email-inbox.triage.actions.reopen') }}"
                                x-bind:title="$store.shortcuts?.hint('done', {{ Js::from(__('filament/pages/email-inbox.triage.actions.reopen')) }})"
                                x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('done')"
                                x-on:click="window.dispatchEvent(new CustomEvent('email-triage', { detail: { verb: 'reopen', keys: {{ Js::from($triageKeys) }}, seen: {{ Js::from($triageSeen) }} } }))"
                            >
                                <span class="hidden sm:inline">{{ __('filament/pages/email-inbox.triage.actions.reopen') }}</span>
                            </x-filament::button>
                        @else
                            <x-filament::button
                                size="sm"
                                color="gray"
                                icon="lucide-check"
                                data-reader-action="done"
                                aria-label="{{ __('filament/pages/email-inbox.triage.actions.done') }}"
                                x-bind:title="$store.shortcuts?.hint('done', {{ Js::from(__('filament/pages/email-inbox.triage.actions.done')) }})"
                                x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('done')"
                                x-on:click="window.dispatchEvent(new CustomEvent('email-triage', { detail: {
                                    verb: 'markDone',
                                    keys: {{ Js::from($triageKeys) }},
                                    seen: {{ Js::from($triageSeen) }},
                                    then: () => {{ Js::from($nextEmailId) }} ? leaveReader(() => $wire.selectEmail({{ Js::from($nextEmailId) }})) : closeReader(),
                                } }))"
                            >
                                <span class="hidden sm:inline">{{ __('filament/pages/email-inbox.triage.actions.done') }}</span>
                            </x-filament::button>
                        @endif
                    @endif

                    @if ($canRequestAccess)
                        {{ ($this->requestAccessAction)(['emailId' => $email->id]) }}
                    @endif

                    @if ($followUpTarget !== null)
                        <button
                            type="button"
                            data-reader-action="follow-up"
                            wire:click="createEmailFollowUp('{{ $followUpTarget->getKey() }}')"
                            title="{{ __('filament/emails/composer.follow_up.action') }}"
                            aria-label="{{ __('filament/emails/composer.follow_up.action') }}"
                            class="{{ $iconButton }}"
                        >
                            <x-filament::icon icon="lucide-alarm-clock" class="h-4 w-4" />
                        </button>
                    @endif

                    @if ($canMarkUnread || $canForward)
                        <x-filament::dropdown placement="bottom-end" size="sm">
                            <x-slot name="trigger">
                                <button type="button" aria-label="{{ __('filament/pages/email-inbox.drawer.more_actions') }}" title="{{ __('filament/pages/email-inbox.drawer.more_actions') }}" class="{{ $iconButton }}">
                                    <x-filament::icon icon="lucide-ellipsis" class="h-4 w-4" />
                                </button>
                            </x-slot>

                            <x-filament::dropdown.list>
                                @if ($canForward)
                                    <x-filament::dropdown.list.item
                                        icon="lucide-forward"
                                        data-reader-action="forward"
                                        x-on:click="close(); $dispatch('composer:reply', { emailId: '{{ $replyTarget->getKey() }}', mode: 'forward' })"
                                    >
                                        {{ __('filament/pages/email-inbox.reply_forward.modal_headings.forward') }}
                                    </x-filament::dropdown.list.item>
                                @endif

                                @if ($canMarkUnread)
                                    <x-filament::dropdown.list.item
                                        icon="lucide-mail-dot"
                                        data-reader-action="mark-unread"
                                        x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('markUnread')"
                                        x-on:click="close(); window.dispatchEvent(new CustomEvent('email-triage', { detail: { verb: 'markUnread', keys: {{ Js::from([$email->conversation_key]) }}, then: () => closeReader() } }))"
                                    >
                                        {{ __('filament/pages/email-inbox.triage.actions.mark_unread') }}
                                    </x-filament::dropdown.list.item>
                                @endif
                            </x-filament::dropdown.list>
                        </x-filament::dropdown>
                    @endif

                    <button
                        x-on:click="closeReader()"
                        data-reader-action="close"
                        x-bind:title="$store.shortcuts?.hint('close', @js(__('filament/emails/composer.actions.close')))"
                        x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('close')"
                        type="button"
                        aria-label="{{ __('filament/emails/composer.actions.close') }}"
                        class="{{ $iconButton }}"
                    >
                        <x-lucide-x class="h-4 w-4" />
                    </button>
                </div>
            </div>

            @if ($email->user_id !== $authUser->getKey())
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('filament/pages/email-inbox.drawer.source', ['name' => $email->mailboxViaName() ?? __('filament/pages/email-inbox.pending_access.unknown_user')]) }}
                </p>
            @endif

            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if ($row !== null)
                    <div class="flex min-w-0 flex-wrap items-center gap-1" data-reader-links>
                        @foreach ($row->records as $index => $record)
                            <x-email-integration::record-chip
                                :record="$record"
                                :unlink-email-id="$email->getKey()"
                                :can-unlink="$canUnlink"
                                :class="$index === 0 ? 'inline-flex' : 'hidden sm:inline-flex'"
                                wire:key="reader-link-{{ $email->getKey() }}-{{ $record['type'] }}-{{ $record['id'] }}"
                            />
                        @endforeach

                        @if (count($row->records) > 1)
                            <x-filament::dropdown placement="bottom-start" class="sm:hidden" data-reader-links-overflow>
                                <x-slot name="trigger">
                                    <button
                                        type="button"
                                        aria-label="{{ trans_choice('filament/pages/email-inbox.drawer.links.more', count($row->records) - 1, ['count' => count($row->records) - 1]) }}"
                                        class="inline-flex items-center rounded-md px-1.5 py-1 text-xs font-medium leading-4 text-gray-500 ring-1 ring-inset ring-gray-200 outline-none hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-400 dark:ring-white/10 dark:hover:bg-white/5"
                                    >
                                        {{ __('filament/pages/email-inbox.conversation_row.more_records', ['count' => count($row->records) - 1]) }}
                                    </button>
                                </x-slot>

                                @foreach (array_slice($row->records, 1) as $record)
                                    <x-filament::dropdown.list wire:key="reader-link-more-{{ $email->getKey() }}-{{ $record['type'] }}-{{ $record['id'] }}">
                                        <x-email-integration::record-chip :record="$record" :unlink-email-id="$email->getKey()" :can-unlink="$canUnlink" menu-items />
                                    </x-filament::dropdown.list>
                                @endforeach
                            </x-filament::dropdown>
                        @endif

                        <button
                            type="button"
                            data-reader-action="link"
                            wire:click="mountAction('linkRecord', {{ Js::from(['emailId' => $email->getKey()]) }})"
                            aria-label="{{ __('filament/pages/email-inbox.drawer.links.add') }}"
                            x-bind:title="$store.shortcuts?.hint('link', @js(__('filament/pages/email-inbox.drawer.links.add')))"
                            x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('link')"
                            class="inline-flex size-6 items-center justify-center rounded-md text-gray-400 outline-none hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/5 dark:hover:text-gray-200"
                        >
                            <x-filament::icon icon="lucide-plus" class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>
                @endif

                @if ($email->user_id === $authUser->getKey() && $email->privacy_tier !== null)
                    <button
                        type="button"
                        data-reader-action="sharing"
                        wire:click="mountAction('manageSharing', {{ Js::from(['emailId' => $email->getKey()]) }})"
                        class="ms-auto inline-flex items-center gap-1 rounded-md px-1 py-0.5 text-xs text-gray-500 outline-none hover:text-gray-800 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-400 dark:hover:text-gray-200"
                    >
                        <x-filament::icon icon="lucide-users" class="size-3.5 shrink-0" aria-hidden="true" />
                        {{ __('filament/pages/email-inbox.drawer.sharing.'.$email->privacy_tier->value) }}
                    </button>
                @endif
            </div>
        </header>

        <x-email-integration::reader-access-bar :pending-access-requests="$pendingAccessRequests" />

        <div class="min-h-0 flex-1 overflow-y-auto motion-safe:scroll-smooth" data-email-scroll-region>
            @if (filled($email->conversation_key))
                <livewire:chat.email-rela-slot :conversation-key="$email->conversation_key" :auto-summary="$triage" :key="'email-rela-'.$email->conversation_key" />
            @endif
            <x-email-integration::reader-thread :thread="$thread" :bodies="$bodies" :expanded="$expanded" :reply-target="$replyTarget" :email="$email" />
        </div>

        @if ($replyTarget !== null)
            @php
                $counterpart = $replyTarget->direction === \Relaticle\EmailIntegration\Enums\EmailDirection::OUTBOUND
                    ? $replyTarget->participants->firstWhere('role', \Relaticle\EmailIntegration\Enums\EmailParticipantRole::TO)
                    : $replyTarget->fromParticipant();
                $replyName = \Illuminate\Support\Str::before(trim((string) ($counterpart?->name ?: $counterpart?->email_address)), ' ');
            @endphp

            <div data-reply-bar class="shrink-0 border-t border-gray-200 px-4 py-3 group-has-[[data-composer-open]]/reader:hidden sm:px-6 dark:border-gray-700">
                <button
                    type="button"
                    data-reader-action="reply"
                    x-on:click="$dispatch('composer:reply', { emailId: '{{ $replyTarget->getKey() }}', mode: 'reply_all' })"
                    x-bind:title="$store.shortcuts?.hint('reply', {{ Js::from(__('filament/pages/email-inbox.drawer.reply')) }})"
                    x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('reply')"
                    class="flex h-10 w-full items-center gap-2 rounded-lg px-3 text-start text-sm text-gray-500 ring-1 ring-gray-950/10 outline-none transition hover:bg-gray-50 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-400 dark:ring-white/10 dark:hover:bg-white/5 dark:hover:text-gray-200"
                >
                    <x-filament::icon icon="lucide-reply" class="size-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ filled($replyName) ? __('filament/pages/email-inbox.drawer.reply_to', ['name' => $replyName]) : __('filament/pages/email-inbox.drawer.reply') }}</span>
                </button>
            </div>
        @endif
    </aside>
@endif
