@props(['email', 'ownerName', 'pendingRequest'])

@if ($pendingRequest)
    <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-600 dark:text-gray-400">
        <span class="inline-flex items-center gap-1 font-medium">
            <x-lucide-clock class="size-3.5 shrink-0" aria-hidden="true" />
            {{ __('filament/pages/email-inbox.list_row.requested_level', ['level' => $pendingRequest->accessLabel()]) }}
        </span>
        <span class="wrap-anywhere">{{ __('filament/pages/record-emails.actions.request_access.waiting', ['name' => $ownerName]) }}</span>
        <button
            type="button"
            wire:click="mountAction('cancelAccessRequest', { requestId: '{{ $pendingRequest->id }}' })"
            wire:target="mountAction"
            wire:loading.attr="disabled"
            class="min-h-6 rounded-md max-sm:min-h-11 font-medium text-primary-600 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 dark:text-primary-400"
        >
            {{ __('filament/pages/email-access-requests.actions.cancel.label') }}
        </button>
    </span>
@else
    <button
        type="button"
        wire:click="mountAction('requestAccess', { emailId: '{{ $email->id }}' })"
        wire:loading.attr="disabled"
        wire:target="mountAction"
        class="mt-1 inline-flex min-h-6 max-w-full items-center max-sm:min-h-11 max-sm:text-sm gap-1 rounded-md border border-gray-200 bg-white px-2 py-1 text-start text-xs font-medium text-gray-600 transition-colors hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800"
    >
        <x-lucide-lock class="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" />
        <span class="whitespace-normal wrap-anywhere">{{ __('filament/pages/email-inbox.list_row.request_access', ['name' => $ownerName]) }}</span>
    </button>
@endif
