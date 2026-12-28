@props(['email'])

{{-- Record mailbox row: subject, participants, snippet, via the connected
     mailbox that imported the email, and an AI category pill. When the viewer
     lacks body access, the snippet is replaced by a request-access pill. --}}
@php
    use Relaticle\EmailIntegration\Services\EmailPresenter;

    $row = resolve(EmailPresenter::class)->row(auth()->user(), $email);
    $canViewBody = $row['canRead'];
    $rowTag = $canViewBody ? 'button' : 'div';
@endphp
<{{ $rowTag }}
    @if ($canViewBody)
        type="button"
        wire:click="selectEmail('{{ $email->id }}')"
        wire:loading.attr="disabled"
        wire:target="selectEmail('{{ $email->id }}')"
    @endif
    {{ $attributes->class([
        'ei-email-list-row relative flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-gray-50 dark:hover:bg-white/5 sm:px-6',
        'cursor-pointer data-[loading]:cursor-wait data-[loading]:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500 dark:data-[loading]:bg-white/5' => $canViewBody,
        'cursor-default' => ! $canViewBody,
    ]) }}
>
    @if ($canViewBody)
        <span
            wire:loading.flex
            wire:target="selectEmail('{{ $email->id }}')"
            class="pointer-events-none absolute inset-0 z-10 items-center justify-center bg-white/70 dark:bg-gray-900/70"
            role="status"
            aria-label="{{ __('filament/pages/email-inbox.list_row.opening') }}"
        >
            <x-filament::loading-indicator class="h-5 w-5 text-primary-500" />
        </span>
    @endif

    <x-email-integration::person-avatar :src="$row['sender']['image']" :alt="$row['sender']['name']" />

    <span class="min-w-0 flex-1">
        <span class="flex items-center justify-between gap-3">
            <span class="min-w-0 flex-1 truncate text-sm font-medium leading-5 text-gray-800 max-sm:text-base/6 dark:text-gray-200">
                <span class="max-sm:hidden">{{ $row['subject'] }}</span>
                <span class="sm:hidden">{{ $row['sender']['name'] }}</span>
            </span>

            <span class="flex shrink-0 items-center gap-2 text-xs text-gray-400 max-sm:text-sm dark:text-gray-500">
                @if ($row['mailboxes'] !== [])
                    <span
                        x-data="{ open: false }"
                        x-on:mouseenter="open = true"
                        x-on:mouseleave="open = false"
                        x-on:click.stop
                        class="relative flex min-w-0 items-center gap-1 text-gray-500 max-sm:hidden dark:text-gray-400"
                    >
                        <x-lucide-mail class="h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                        <span class="whitespace-nowrap">{{ $row['via'] }}</span>
                        <span
                            x-cloak
                            x-show="open"
                            x-transition
                            class="absolute right-0 top-full z-30 mt-1 w-64 rounded-lg bg-gray-900 p-3 text-left text-white shadow-lg"
                            role="tooltip"
                        >
                            <span class="mb-2 block text-[11px] font-medium text-gray-300">{{ __('filament/pages/email-inbox.list_row.access_granted_via') }}</span>
                            @foreach ($row['mailboxes'] as $mailbox)
                                <span class="flex items-center gap-2 py-1">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-700 text-[10px] font-semibold">
                                        {{ mb_strtoupper(mb_substr($mailbox['name'], 0, 1)) }}
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-xs font-medium">{{ $mailbox['name'] }}</span>
                                        <span class="block truncate text-[11px] text-gray-400">{{ $mailbox['mailbox_email'] }}</span>
                                    </span>
                                </span>
                            @endforeach
                        </span>
                    </span>
                @elseif ($row['via'] !== null)
                    <span class="flex min-w-0 items-center gap-1 text-gray-500 max-sm:hidden dark:text-gray-400">
                        <x-lucide-mail class="h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                        <span class="max-w-[7rem] truncate" title="{{ $row['via'] }}">{{ $row['via'] }}</span>
                    </span>
                @endif

                <span class="flex items-center gap-1.5 whitespace-nowrap">
                    @if ($row['hasFiles'])
                        <x-lucide-paperclip class="h-3.5 w-3.5" aria-hidden="true" />
                    @endif
                    <time
                        class="tabular-nums"
                        title="{{ $row['fullTime'] }}"
                    >{{ $row['time'] }}</time>
                </span>
            </span>
        </span>

        <span class="mt-0.5 block truncate text-xs text-gray-500 max-sm:mt-0 max-sm:text-sm/5 max-sm:text-gray-950 dark:text-gray-400 max-sm:dark:text-white">
            <span class="max-sm:hidden">{{ $row['people'] }}</span>
            <span class="sm:hidden">{{ $row['subject'] }}</span>
        </span>

        @if ($row['snippet'] !== '' || $row['category'] !== null)
            <span class="mt-0.5 flex items-center justify-between gap-3">
                @if ($row['snippet'] !== '')
                    <span class="flex min-w-0 items-center gap-1 truncate text-xs leading-5 text-gray-500 max-sm:text-sm/5 dark:text-gray-400">
                        @if ($row['isReply'])
                            <x-lucide-reply class="h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                        @else
                            <x-lucide-file-text class="h-3.5 w-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                        @endif
                        <span class="truncate">{{ $row['snippet'] }}</span>
                    </span>
                @else
                    <span class="min-w-0 flex-1"></span>
                @endif

                @if ($row['category'] !== null)
                    <x-email-integration::category-badge :label="$row['category']" class="ml-auto" />
                @endif
            </span>
        @endif

        @if ($row['canAsk'])
            <x-email-integration::request-access-list-pill
                :email="$email"
                :owner-name="resolve(EmailPresenter::class)->owner($email)"
                :pending-request="$row['request']"
            />
        @endif
    </span>
</{{ $rowTag }}>
