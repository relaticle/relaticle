{{-- A plan step the user approves on its own (an email, an invitation): announced in the list, never counted by the plan's primary.

     Expects: $step. The line opens to the full message, read-only; the step gets its own card once nothing else is left to approve. --}}

<div class="group/line bg-[var(--surface-subtle-bg)]" wire:key="step-{{ $step['id'] }}" x-data="{ open: false }">
    <div class="relative flex items-start gap-2.5 px-4 py-2.5 transition-colors duration-150 hover:bg-[var(--surface-row-hover-bg)]">
        <button
            type="button"
            x-on:click="open = ! open; if (open) $nextTick(() => $refs.details?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))"
            x-bind:aria-expanded="open"
            aria-label="{{ __('Show details of :line', ['line' => $step['ownLine']['verb'].' '.$step['name']]) }}"
            class="chat-line-trigger"
        ></button>

        @if ($step['entityIcon'])
            <span class="chat-block-icon pointer-events-none relative mt-px" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $step['entityIcon'] }}" />
                </svg>
            </span>
        @endif

        <span class="pointer-events-none relative min-w-0 flex-1">
            <span class="block break-words text-sm leading-6 sm:truncate">
                <span class="text-gray-500 dark:text-gray-400">{{ $step['ownLine']['verb'] }}</span>
                <span class="font-semibold text-gray-900 dark:text-white">{{ $step['name'] }}</span>
            </span>
            <span class="flex flex-wrap items-center gap-x-1 text-xs leading-5 text-gray-500 dark:text-gray-400">
                @if ($step['ownLine']['recipient'])
                    <span class="truncate">{{ __('to :recipient', ['recipient' => $step['ownLine']['recipient']]) }}</span>
                    <span aria-hidden="true">&middot;</span>
                @endif
                <x-lucide-lock class="h-3 w-3 shrink-0" aria-hidden="true" />
                <span>{{ __('you approve it on its own, next') }}</span>
            </span>
        </span>

        <span class="pointer-events-none relative -mt-1 flex size-8 shrink-0 items-center justify-center text-gray-400 dark:text-gray-500" aria-hidden="true">
            <x-lucide-chevron-down
                class="size-3.5 transition-transform duration-150"
                x-bind:class="open && 'rotate-180'"
            />
        </span>
    </div>

    <div x-ref="details" x-show="open" x-cloak class="mx-4 mb-3 divide-y divide-[var(--border-subtle)] rounded-chat-control border border-[var(--border-subtle)] bg-[var(--surface-block-bg)] px-3 py-1">
        @foreach ($step['ownLine']['rows'] as $row)
            @include('chat::livewire.chat.partials._dock-field', [
                'row' => $row,
                'clamp' => false,
            ])
        @endforeach
    </div>
</div>
