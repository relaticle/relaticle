{{-- A plan step the user approves on its own (an email, an invitation): announced in the list, never counted by the plan's primary.

     Expects: $step. The line opens to the full message, read-only; the step gets its own card once nothing else is left to approve. --}}
@php
    $entityIcon = \Relaticle\Chat\Enums\ProposalEntity::tryFrom($step['entity_type'])?->iconPath()
        ?? \Relaticle\Chat\Support\RecordChipRenderer::iconPath($step['entity_type']);
    $recipient = collect($step['fields'])->whereIn('label', [__('To'), 'To'])->first()['value'] ?? null;
    $lineName = $step['recordLabel'] !== '' ? $step['recordLabel'] : $step['summary'];
@endphp

<div class="group/line bg-[var(--surface-subtle-bg)]" wire:key="step-{{ $step['id'] }}" x-data="{ open: false }">
    <button
        type="button"
        x-on:click="open = ! open; if (open) $nextTick(() => $refs.details?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))"
        x-bind:aria-expanded="open"
        class="chat-line mx-0 flex w-full items-start gap-2.5 rounded-none px-4 py-2.5 text-start hover:bg-[var(--surface-row-hover-bg)]"
    >
        @if ($entityIcon)
            <span class="chat-block-icon mt-px" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $entityIcon }}" />
                </svg>
            </span>
        @endif

        <span class="min-w-0 flex-1">
            <span class="block truncate text-sm leading-6">
                <span class="text-gray-500 dark:text-gray-400">{{ $step['followUpLabel'] }}</span>
                <span class="font-semibold text-gray-900 dark:text-white">{{ $lineName }}</span>
            </span>
            <span class="flex flex-wrap items-center gap-x-1 text-xs leading-5 text-gray-500 dark:text-gray-400">
                @if ($recipient)
                    <span class="truncate">{{ __('to :recipient', ['recipient' => $recipient]) }}</span>
                    <span aria-hidden="true">&middot;</span>
                @endif
                <x-lucide-lock class="h-3 w-3 shrink-0" aria-hidden="true" />
                <span>{{ __('you approve it on its own, next') }}</span>
            </span>
        </span>

        <span class="-mt-1 flex size-8 shrink-0 items-center justify-center text-gray-400 dark:text-gray-500" aria-hidden="true">
            <x-lucide-chevron-down
                class="size-3.5 transition-transform duration-150"
                x-bind:class="open && 'rotate-180'"
            />
        </span>
    </button>

    <div x-ref="details" x-show="open" x-cloak class="mx-4 mb-3 divide-y divide-[var(--border-subtle)] rounded-lg border border-[var(--border-subtle)] bg-[var(--surface-block-bg)] px-3 py-1">
        @foreach ($step['fields'] as $row)
            @php
                $rowIcon = isset($row['attribute_icon']) && is_string($row['attribute_icon'])
                    ? \Relaticle\Chat\Support\AttributeIcon::path($row['attribute_icon'])
                    : null;
            @endphp
            <div class="chat-field">
                <span class="chat-field-label">
                    @if ($rowIcon)
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="chat-field-icon" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $rowIcon }}" />
                        </svg>
                    @endif
                    {{ $row['label'] ?? '' }}
                </span>
                <span class="chat-field-value min-w-0 break-words">
                    @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'clampable' => false])
                </span>
            </div>
        @endforeach
    </div>
</div>
