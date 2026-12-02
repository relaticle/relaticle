@props(['mailboxes', 'compact' => false])

@if ($mailboxes->isNotEmpty())
    <div {{ $attributes->class(['flex flex-col', 'gap-2 px-4 py-3 lg:px-6' => ! $compact]) }}>
        @foreach ($mailboxes as $mailbox)
            @php
                $remedyUrl = $mailbox->health->remedyUrl($mailbox->workspace);
                $lastSyncedAgo = $mailbox->last_synced_at?->diffForHumans();
                $copyKey = $mailbox->health === \Relaticle\EmailIntegration\Enums\MailboxHealth::Stale && $lastSyncedAgo === null
                    ? 'stale_never'
                    : $mailbox->health->value;
                $copy = __("filament/pages/email-accounts.health.banner.{$copyKey}", [
                    'mailbox' => $mailbox->email_address,
                    'ago' => $lastSyncedAgo,
                ]);
                $remedyLabel = $mailbox->health->needsReconnect()
                    ? __('filament/pages/email-accounts.actions.reconnect')
                    : __('filament/pages/email-accounts.health.banner.billing_action');
            @endphp

            @if ($compact)
                <div
                    role="status"
                    data-mailbox-health="{{ $mailbox->health->value }}"
                    wire:key="mailbox-health-{{ $mailbox->getKey() }}"
                    class="flex min-h-10 flex-wrap items-start gap-x-2 gap-y-1 border-b border-warning-600/15 bg-warning-50 px-4 py-1.5 text-sm text-warning-800 lg:px-6 dark:border-warning-400/15 dark:bg-warning-500/10 dark:text-warning-200"
                >
                    <x-lucide-circle-alert class="mt-0.5 size-4 shrink-0 text-warning-500 dark:text-warning-400" aria-hidden="true" />
                    <span class="min-w-0 flex-1 basis-60 break-words"><span class="font-semibold">{{ $mailbox->health->getLabel() }}.</span> {{ $copy }}</span>

                    @if ($remedyUrl !== null)
                        <x-filament::link :href="$remedyUrl" color="warning" size="sm" weight="semibold">
                            {{ $remedyLabel }}
                        </x-filament::link>
                    @endif
                </div>
            @else
                <div
                    role="status"
                    data-mailbox-health="{{ $mailbox->health->value }}"
                    wire:key="mailbox-health-{{ $mailbox->getKey() }}"
                    class="flex flex-col gap-3 rounded-lg bg-warning-50 px-4 py-3 text-warning-800 ring-1 ring-warning-600/20 sm:flex-row sm:items-center dark:bg-warning-500/10 dark:text-warning-200 dark:ring-warning-400/20"
                >
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <x-lucide-circle-alert class="mt-0.5 size-5 shrink-0 text-warning-500 dark:text-warning-400" aria-hidden="true" />

                        <div class="min-w-0">
                            <p class="text-sm font-semibold">{{ $mailbox->health->getLabel() }}</p>

                            <p class="text-sm break-words">{{ $copy }}</p>
                        </div>
                    </div>

                    @if ($remedyUrl !== null)
                        <x-filament::button
                            tag="a"
                            :href="$remedyUrl"
                            color="warning"
                            size="sm"
                            class="shrink-0 self-start sm:self-auto"
                        >
                            {{ $remedyLabel }}
                        </x-filament::button>
                    @endif
                </div>
            @endif
        @endforeach
    </div>
@endif
