@props(['row', 'selectable' => false, 'current' => false, 'triage' => false])

@php
    use App\Enums\CrmEntity;
    use Relaticle\EmailIntegration\Support\EmailTimestamp;

    $opens = $selectable;
    $timestamp = EmailTimestamp::short($row->lastMessageAt);
    $decode = fn (?string $text): string => html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $subject = match (true) {
        ! $row->access->showsSubject() => __('filament/pages/email-inbox.subject.hidden'),
        filled($row->subject) => $decode($row->subject),
        default => __('filament/pages/email-inbox.subject.none'),
    };
    $snippet = trim($decode($row->snippet));
    $initials = fn (?string $name): string => collect(preg_split('/\s+/', trim((string) $name)))
        ->filter()
        ->take(2)
        ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('');
    $ownerInitials = $initials($row->ownerName);
    $company = collect($row->records)->firstWhere('type', CrmEntity::Company->value);
    $companyInitials = $company === null ? '' : $initials($company['name']);
@endphp

<div
    data-conversation="{{ $row->conversationKey }}" data-unread="{{ $row->isUnread ? 'true' : 'false' }}" data-message-count="{{ $row->messageCount }}" data-done="{{ $row->isDone ? 'true' : 'false' }}"
    @if ($current) aria-current="true" @endif
    @if ($triage)
        x-bind:hidden="isHidden(@js($row->conversationKey))"
        data-server-unread="{{ $row->isUnread ? 'true' : 'false' }}"
        data-server-done="{{ $row->isDone ? 'true' : 'false' }}"
        data-last-inbound="{{ $row->lastInboundAt?->utc()->format('Y-m-d\TH:i:s\Z') }}"
        x-bind:data-unread="flag(@js($row->conversationKey), 'unread')"
        x-bind:data-done="flag(@js($row->conversationKey), 'done')"
        x-bind:data-selected="isSelected(@js($row->conversationKey)) ? 'true' : null"
    @endif
    {{ $attributes->class([
        'group/row @container relative flex w-full items-start gap-2 px-4 py-2.5 transition-colors sm:px-6',
        'hover:bg-gray-50 dark:hover:bg-white/5' => $opens,
        'bg-gray-50 before:absolute before:inset-y-0 before:start-0 before:w-0.5 before:bg-primary-500 dark:bg-white/5' => $current,
        'data-[selected=true]:bg-primary-50 dark:data-[selected=true]:bg-primary-500/10' => $triage,
    ]) }}
>
    @if ($opens)
        <button
            type="button"
            x-on:click="
                const open = () => $wire.selectEmail('{{ $row->viewerCopyEmailId }}')
                window.dispatchEvent(new CustomEvent('email-reader-leave', { cancelable: true, detail: { then: open } })) && open()
            "
            wire:loading.attr="disabled"
            wire:target="selectEmail('{{ $row->viewerCopyEmailId }}')"
            aria-label="{{ $subject }}"
            @if ($triage)
                x-bind:tabindex="tabIndexFor(@js($row->conversationKey))"
                x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('open')"
            @endif
            class="absolute inset-0 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500 data-[loading]:cursor-wait"
        ></button>
    @endif

    <span class="flex h-8 w-2 shrink-0 items-center justify-center">
        <span role="img" aria-label="{{ __('filament/pages/email-inbox.conversation_row.unread') }}" class="hidden size-2 rounded-full bg-primary-500 group-data-[unread=true]/row:block"></span>
    </span>

    <span class="relative flex shrink-0 items-center gap-2 sm:gap-0">
        @if ($triage)
            <span class="flex h-8 shrink-0 items-center sm:absolute sm:inset-0 sm:z-10 sm:justify-center">
                <input
                    type="checkbox"
                    data-select-conversation
                    aria-label="{{ __('filament/pages/email-inbox.triage.selection.select', ['subject' => $subject]) }}"
                    x-bind:checked="isSelected(@js($row->conversationKey))"
                    x-bind:tabindex="tabIndexFor(@js($row->conversationKey))"
                    x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('select')"
                    x-bind:class="selected.length > 0 ? '' : 'sm:opacity-0 sm:group-focus-within/row:opacity-100 sm:group-hover/row:opacity-100'"
                    x-on:click.stop="toggleSelect(@js($row->conversationKey), $event)"
                    class="fi-checkbox-input transition-opacity"
                />
            </span>
        @endif
        <span @if ($triage) x-bind:class="selected.length > 0 ? 'sm:opacity-0' : 'sm:group-focus-within/row:opacity-0 sm:group-hover/row:opacity-0'" @endif class="flex transition-opacity">
            @if ($company !== null)
                <span
                    data-row-company-tile
                    @if (filled($row->companyLogo)) x-data="{ broken: false }" x-init="if ($refs.logo.complete && $refs.logo.naturalWidth === 0) broken = true" @endif
                    class="pointer-events-none relative flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-md bg-gray-100 text-gray-600 ring-1 ring-inset ring-gray-950/5 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10"
                >
                    @if (filled($row->companyLogo))
                        <img src="{{ $row->companyLogo }}" alt="" loading="lazy" x-ref="logo" x-show="! broken" x-on:error="broken = true" class="size-full object-cover" />
                    @endif
                    <span @if (filled($row->companyLogo)) x-show="broken" style="display: none" @endif class="text-xs font-semibold">
                        @if ($companyInitials !== '')
                            {{ $companyInitials }}
                        @else
                            <x-filament::icon :icon="CrmEntity::Company->icon()" class="size-4" />
                        @endif
                    </span>
                </span>
            @else
                <x-email-integration::person-avatar class="pointer-events-none" />
            @endif
        </span>
    </span>

    <div class="pointer-events-none relative min-w-0 flex-1">
        <div class="flex items-center gap-2">
            <span class="flex min-w-0 flex-1 items-baseline gap-1.5 text-sm leading-5">
                <span class="min-w-0 shrink truncate font-medium text-gray-800 group-data-[unread=true]/row:text-gray-950 dark:text-gray-200 dark:group-data-[unread=true]/row:text-white">
                    {{ implode(', ', $row->senderNames) }}
                </span>
                @if ($row->messageCount > 1)
                    <span class="shrink-0 text-xs tabular-nums text-gray-500 dark:text-gray-400">{{ $row->messageCount }}</span>
                @endif
                @if ($company !== null)
                    <span data-row-company class="min-w-0 flex-1 truncate text-xs text-gray-500 dark:text-gray-400">{{ $company['name'] }}</span>
                @endif
            </span>

            <span @class([
                'flex shrink-0 items-center justify-end gap-2',
                'min-w-14 group-focus-within/row:opacity-0 group-hover/row:opacity-0' => $triage,
            ])>
                @if ($row->ownerName !== null)
                    <span
                        title="{{ $row->ownerName }}"
                        @class([
                            'pointer-events-auto flex size-5 shrink-0 select-none items-center justify-center rounded-full bg-gray-100 text-pico font-semibold text-gray-600 ring-1 ring-inset ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10',
                            'group-hover/row:pointer-events-none' => $triage,
                        ])
                    >{{ $ownerInitials ?: '?' }}</span>
                @endif

                @if ($row->hasAttachments)
                    <x-lucide-paperclip class="size-3.5 shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" />
                @endif

                <time
                    datetime="{{ $row->lastMessageAt->toIso8601String() }}"
                    title="{{ EmailTimestamp::full($row->lastMessageAt) }}"
                    class="shrink-0 whitespace-nowrap text-xs tabular-nums text-gray-500 group-data-[unread=true]/row:font-medium group-data-[unread=true]/row:text-gray-800 dark:text-gray-400 dark:group-data-[unread=true]/row:text-gray-200"
                >{{ $timestamp }}</time>
            </span>
        </div>

        <div class="mt-0.5 flex items-center gap-3">
            <span class="min-w-0 flex-1 truncate text-sm leading-5">
                <span @class([
                    'text-gray-400 dark:text-gray-500' => ! $row->access->showsSubject(),
                    'text-gray-700 group-data-[unread=true]/row:font-semibold group-data-[unread=true]/row:text-gray-900 dark:text-gray-300 dark:group-data-[unread=true]/row:text-white' => $row->access->showsSubject(),
                ])>{{ $subject }}</span>
                @if ($snippet !== '')
                    <span class="hidden text-gray-500 sm:inline dark:text-gray-400">{{ $snippet }}</span>
                @endif
            </span>

            <span class="flex shrink-0 items-center gap-1">
                <span class="hidden items-center gap-0.5 rounded-md bg-gray-100 px-1.5 py-0.5 text-xs font-medium leading-4 text-gray-600 group-data-[done=true]/row:inline-flex dark:bg-white/10 dark:text-gray-300">
                    <x-filament::icon icon="lucide-check" class="size-3" aria-hidden="true" />
                    {{ __('filament/pages/email-inbox.triage.done_badge') }}
                </span>

                @if ($row->stage !== null)
                    <span data-row-stage class="inline-flex max-w-40 @lg:max-w-52 items-center gap-1.5 rounded-md px-1.5 py-0.5 text-xs font-medium leading-4 text-gray-600 ring-1 ring-inset ring-gray-200 dark:text-gray-300 dark:ring-white/10">
                        <span
                            aria-hidden="true"
                            @class(['size-1.5 shrink-0 rounded-full', 'bg-gray-400 dark:bg-gray-500' => $row->stage['color'] === null])
                            @if ($row->stage['color'] !== null) style="background-color: {{ $row->stage['color'] }}" @endif
                        ></span>
                        <span class="truncate">{{ $row->stage['name'] }}</span>
                    </span>
                @endif
            </span>
        </div>

        @unless ($row->access->showsBody())
            <span class="pointer-events-auto">
                <x-email-integration::request-access-list-pill
                    :email-id="$row->viewerCopyEmailId"
                    :owner-name="$row->ownerName ?? __('filament/pages/email-inbox.pending_access.unknown_user')"
                    :requested="$row->viewerHasPendingRequest"
                />
            </span>
        @endunless
    </div>
    @if ($triage)
        @php
            $buttonClass = 'items-center justify-center rounded-md p-1 text-gray-500 transition hover:bg-gray-200/70 hover:text-gray-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-100';
            $actions = [
                ['verb' => 'markDone', 'icon' => 'lucide-check', 'label' => 'done', 'shown' => 'inline-flex group-data-[done=true]/row:hidden', 'advance' => true, 'shortcut' => 'done'],
                ['verb' => 'reopen', 'icon' => 'lucide-archive-restore', 'label' => 'reopen', 'shown' => 'hidden group-data-[done=true]/row:inline-flex', 'advance' => false, 'shortcut' => 'done'],
                ['verb' => 'markRead', 'icon' => 'lucide-mail-open', 'label' => 'mark_read', 'shown' => 'hidden group-data-[unread=true]/row:inline-flex', 'advance' => false, 'shortcut' => null],
                ['verb' => 'markUnread', 'icon' => 'lucide-mail-dot', 'label' => 'mark_unread', 'shown' => 'inline-flex group-data-[unread=true]/row:hidden', 'advance' => false, 'shortcut' => 'markUnread'],
            ];
        @endphp

        <div
            data-triage-actions
            class="absolute end-4 top-2.5 z-10 hidden items-center gap-0.5 group-focus-within/row:flex group-hover/row:flex sm:end-6"
        >
            @foreach ($actions as $action)
                <button
                    type="button"
                    data-triage-action="{{ $action['verb'] }}"
                    x-on:click.stop="act(@js($action['verb']), [@js($row->conversationKey)], { advance: @js($action['advance']) })"
                    title="{{ __('filament/pages/email-inbox.triage.actions.'.$action['label']) }}"
                    aria-label="{{ __('filament/pages/email-inbox.triage.actions.'.$action['label']) }}"
                    @if ($action['shortcut'] !== null)
                        x-bind:title="$store.shortcuts?.hint(@js($action['shortcut']), @js(__('filament/pages/email-inbox.triage.actions.'.$action['label'])))"
                        x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor(@js($action['shortcut']))"
                    @endif
                    class="{{ $action['shown'] }} {{ $buttonClass }}"
                >
                    <x-filament::icon :icon="$action['icon']" class="size-4" />
                </button>
            @endforeach
        </div>
    @endif
</div>
