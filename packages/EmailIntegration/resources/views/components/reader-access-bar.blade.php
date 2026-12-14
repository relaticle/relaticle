@props([
    'email',
    'pendingAccessRequests',
])

@if ($pendingAccessRequests->isNotEmpty())
    @php($restriction = $email->sharingRestriction())
    <div class="shrink-0 border-b border-amber-200 bg-amber-50 px-4 py-3 dark:border-amber-800 dark:bg-amber-900/20">
        @if ($restriction)
            <p class="mb-2 text-sm font-medium text-amber-950 dark:text-amber-100">{{ $restriction }}</p>
        @endif
        @if ($pendingAccessRequests->count() > 1)
            <div class="mb-2 flex items-center gap-2 text-xs font-semibold text-amber-800 dark:text-amber-300">
                <x-lucide-key class="size-4 shrink-0" />
                {{ trans_choice('filament/pages/email-inbox.pending_access.heading', $pendingAccessRequests->count(), ['count' => $pendingAccessRequests->count()]) }}
            </div>
        @endif
        <div class="max-h-40 space-y-3 overflow-y-auto">
            @foreach ($pendingAccessRequests as $accessRequest)
                @php($name = $accessRequest->requester?->name ?? __('filament/pages/email-inbox.pending_access.unknown_user'))
                <div wire:key="access-{{ $accessRequest->id }}" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 wrap-anywhere">
                        <p class="text-sm font-semibold text-amber-950 dark:text-amber-100">{{ $name }}</p>
                        <p class="text-xs text-amber-800 dark:text-amber-300">{{ $accessRequest->accessLabel() }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 sm:shrink-0">
                        @if ($accessRequest->requester && ! $restriction)
                            <button
                                wire:click="mountAction('approveAccessRequest', { requestId: '{{ $accessRequest->id }}' })"
                                wire:loading.attr="disabled"
                                type="button"
                                aria-label="{{ __('filament/notifications/email-access-requested.share_'.$accessRequest->tier_requested, ['name' => $name]) }}"
                                class="inline-flex max-w-full items-center gap-1 rounded-md bg-primary-600 px-3 py-2 text-start text-xs font-medium wrap-anywhere text-white hover:bg-primary-700"
                            >
                                <x-lucide-check class="size-4 shrink-0" />
                                {{ $accessRequest->requiresReview() ? __('filament/notifications/email-access-requested.share_email') : __('filament/notifications/email-access-requested.share') }}
                            </button>
                        @endif
                        <button
                            wire:click="mountAction('denyAccessRequest', { requestId: '{{ $accessRequest->id }}' })"
                            wire:loading.attr="disabled"
                            type="button"
                            aria-label="{{ __('filament/notifications/email-access-requested.deny_request', ['name' => $name]) }}"
                            class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                        >
                            <x-lucide-x class="size-4 shrink-0" />
                            {{ __('filament/pages/email-inbox.pending_access.deny') }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
