{{-- The receipt lines of one proposal step. Expects the Alpine scope vars
     `action` and `group`.

     A DECIDED proposal collapses to check lines. The pending dock shows every
     field because you may not approve what you were not shown; once you have
     decided, the fields are an audit trail, so each line keeps what a reader
     scans for (what happened and a link to the record) and the whole line
     opens the values it wrote. receiptLines() in transcript.js builds the
     lines as data, with every word and icon from ProposalOutcome and
     ProposalEntity::receipts(), so this template never branches on an outcome. --}}
@php
    $summaryExpression = "action.display?.summary ?? ((".\Illuminate\Support\Js::from(['create' => __('Create'), 'update' => __('Update'), 'delete' => __('Delete')]).")[action.operation] ?? action.operation)";
@endphp
{{-- COMPACT progress view while the batch is still docked. Gated on there being
     partial progress to show: a pending step nobody has touched has no items and
     no results, and would render "0 of 0 resolved. Review the rest below." above
     the still-open dock. The receipt renders as soon as ANY step is decided, so
     its undecided siblings come through here. --}}
<template x-if="action.status === 'pending' && hasItemResults(action)">
    <div class="px-2 py-1.5">
        <div class="space-y-1.5">
            <template x-for="(item, itemIdx) in (action.display?.items || [])" :key="itemIdx">
                <template x-if="itemResult(action, itemIdx)">
                    <div class="flex items-center gap-2 text-xs">
                        <span class="text-gray-600 dark:text-gray-300" x-text="item.summary"></span>
                        @include('chat::livewire.chat.partials._proposal-item-chips')
                        <template x-if="itemResult(action, itemIdx).record && itemResult(action, itemIdx).record.url">
                            @include('chat::livewire.chat.partials._proposal-record-link', ['record' => 'itemResult(action, itemIdx).record'])
                        </template>
                    </div>
                </template>
            </template>
        </div>

        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400"
           x-text="@js(__(':resolved of :total resolved. Review the rest below.'))
               .replace(':resolved', String(Object.keys(action.itemResults || {}).length))
               .replace(':total', String(action.display?.items?.length ?? 0))"></p>
    </div>
</template>

{{-- An undecided step of a part-decided plan: the same line as a decided one,
     drawn quieter, because its decision is still open in the dock below. The
     receipt says once, after its lines, that these steps are waiting. --}}
<template x-if="action.status === 'pending' && ! hasItemResults(action)">
    <div class="chat-line text-gray-500 dark:text-gray-400" data-proposal-waiting>
        <span class="flex min-w-0 items-center gap-1.5">
            <x-lucide-circle-dashed class="size-4 shrink-0 text-gray-300 dark:text-gray-600" aria-hidden="true" />

            <template x-if="window.ChatModules.recordChipIcon(recordType(action)) && proposalRecordLabel(action)">
                <span class="chat-chip -my-px min-w-0 opacity-75" data-proposal-record-chip :data-record-type="recordType(action)">
                    @include('chat::livewire.chat.partials._record-glyph', ['class' => 'h-3 w-3'])
                    <span class="chat-chip-label" x-text="proposalRecordLabel(action)"></span>
                </span>
            </template>

            <template x-if="!window.ChatModules.recordChipIcon(recordType(action)) || !proposalRecordLabel(action)">
                <span class="min-w-0 truncate" x-text="{{ $summaryExpression }}"></span>
            </template>
        </span>
    </div>
</template>

<template x-for="line in receiptLines(action, group)" :key="line.key">
    <div x-data="{ open: false }" x-id="['receipt-details']" :data-outcome="line.outcome" data-proposal-line>
        {{-- The whole line is the disclosure when it has values to open, because
             expanding is the safe, reversible read and it deserves the row-sized
             target. The toggle is a real <button> stretched over the row; the
             row's contents ignore the pointer, so only the record chip and
             "Propose again" take it back. --}}
        <div
            class="chat-line group relative transition-colors"
            :class="[
                line.expandable ? 'hover:bg-[var(--surface-row-hover-bg)]' : '',
                line.muted ? 'text-gray-500 dark:text-gray-400' : 'text-gray-700 dark:text-gray-300',
            ]"
        >
            <template x-if="line.expandable">
                <button
                    type="button"
                    data-proposal-row
                    x-on:click="open = !open"
                    :aria-expanded="open ? 'true' : 'false'"
                    :aria-controls="$id('receipt-details')"
                    :aria-label="(open ? @js(__('Hide details of :line')) : @js(__('Show details of :line'))).replace(':line', () => [line.verb, line.chip?.label ?? line.label, line.meta].filter(Boolean).join(' '))"
                    class="chat-line-trigger"
                ></button>
            </template>

            {{-- On a phone the first row never wraps, so a long record truncates in place; only the values drop below it. --}}
            <span class="pointer-events-none relative flex min-w-0 items-center gap-1.5 max-sm:flex-wrap max-sm:gap-y-0.5">
                <span class="flex min-w-0 items-center gap-1.5 sm:contents">
                <span class="shrink-0" aria-hidden="true" x-html="outcomeIcon(line.outcome)"></span>

                <template x-if="line.verb">
                    <span class="shrink-0 whitespace-nowrap" data-proposal-verb x-text="line.verb"></span>
                </template>

                {{-- A record that exists is the same chip a table cell or a
                     citation renders, and the chip is the link. A record that
                     never existed or is gone is a plain label, because a chip
                     that opens nothing is a false affordance. --}}
                <template x-if="line.chip && line.chip.url">
                    <a
                        class="chat-chip pointer-events-auto -my-px min-w-0"
                        data-proposal-record-chip
                        data-proposal-record-link
                        :data-record-type="line.chip.type"
                        :href="line.chip.url"
                        wire:navigate
                        :title="@js(__('View :label')).replace(':label', () => line.chip.label)"
                    >
                        @include('chat::livewire.chat.partials._record-glyph', ['class' => 'h-3 w-3', 'type' => 'line.chip.type'])
                        <span class="chat-chip-label" x-text="line.chip.label"></span>
                    </a>
                </template>

                {{-- A record that was never written keeps its chip's shape and icon, muted and unlinked. --}}
                <template x-if="line.chip && !line.chip.url">
                    <span class="chat-chip -my-px min-w-0 opacity-75" data-proposal-record-chip :data-record-type="line.chip.type">
                        @include('chat::livewire.chat.partials._record-glyph', ['class' => 'h-3 w-3', 'type' => 'line.chip.type'])
                        <span class="chat-chip-label" x-text="line.chip.label"></span>
                    </span>
                </template>

                <template x-if="!line.chip && line.label">
                    <span :class="line.fixed ? 'shrink-0 whitespace-nowrap' : 'min-w-0 truncate'" data-proposal-label x-text="line.label"></span>
                </template>

                <template x-if="line.expandable">
                    <span
                        data-proposal-toggle-icon
                        class="inline-flex size-5 shrink-0 sm:order-1 items-center justify-center rounded-chat-control transition-colors group-hover:bg-[var(--surface-control-hover-bg)]"
                        :class="open ? 'text-gray-600 dark:text-gray-300' : 'text-gray-400 group-hover:text-gray-600 dark:group-hover:text-gray-300'"
                        aria-hidden="true"
                    >
                        <x-lucide-chevron-down class="h-3.5 w-3.5 transition-transform duration-200" ::class="open ? 'rotate-180' : ''" />
                    </span>
                </template>


                <template x-if="group.actions.length === 1 && canProposeAgain(group)">
                    <span class="contents sm:[&>*]:order-2">@include('chat::livewire.chat.partials._propose-again')</span>
                </template>
                </span>

                <template x-if="line.meta || lineWhen(group, action)">
                    <span class="flex min-w-0 shrink-[4] items-center gap-1.5 text-gray-500 max-sm:w-full max-sm:ps-[1.375rem] sm:contents dark:text-gray-400">
                        <template x-if="line.meta">
                            <span class="min-w-0 truncate max-sm:hidden sm:before:me-1.5 sm:before:content-['·']" data-proposal-meta x-text="line.meta"></span>
                        </template>

                        <template x-if="line.meta">
                            <span class="min-w-0 truncate sm:hidden" x-text="line.metaCompact ?? line.meta"></span>
                        </template>

                        <template x-if="lineWhen(group, action)">
                            <span class="flex shrink-0 items-center gap-1.5 whitespace-nowrap text-xs text-gray-400 sm:hidden dark:text-gray-500" data-proposal-when-inline>
                                <template x-if="line.meta"><span aria-hidden="true">·</span></template>
                                <span x-text="lineWhen(group, action)"></span>
                            </span>
                        </template>
                    </span>
                </template>
            </span>

            <template x-if="lineWhen(group, action)">
                <span class="pointer-events-none relative ms-auto hidden shrink-0 whitespace-nowrap ps-3 text-xs text-gray-400 sm:inline dark:text-gray-500" data-proposal-when x-text="lineWhen(group, action)"></span>
            </template>
        </div>

        <template x-if="line.expandable">
            <div x-show="open" x-cloak x-collapse.duration.200ms :id="$id('receipt-details')" data-proposal-details class="overflow-hidden pb-1.5 pe-2 ps-[1.375rem]">
                <template x-if="batchItems(action).length === 0">
                    @include('chat::livewire.chat.partials._receipt-values', ['fields' => 'detailFields(action.display?.fields, action)', 'excluded' => 'action.excluded'])
                </template>

                <template x-if="batchItems(action).length > 0">
                    <div class="space-y-1.5">
                        <template x-if="shownSharedFields(action).length > 0">
                            <div class="border-b border-gray-100 pb-1.5 dark:border-white/5" data-proposal-shared-values>
                                @include('chat::livewire.chat.partials._receipt-values', ['fields' => 'shownSharedFields(action)', 'excluded' => 'null'])
                            </div>
                        </template>

                        {{-- One block per record of a batch, like the pending card's rows: its name, a link once it exists, over its own values. --}}
                        <template x-for="(item, itemIdx) in batchItems(action)" :key="itemIdx">
                            <div
                                class="flex min-w-0 flex-col gap-0.5"
                                data-proposal-item
                                :data-left-out="isSkipped(action, itemIdx) ? 'true' : 'false'"
                            >
                                <div class="flex min-w-0 items-baseline gap-2 text-sm font-medium text-gray-900 dark:text-white">
                                    <template x-if="itemResult(action, itemIdx)?.record?.url && !hasSharedRecordLink(action, itemIdx)">
                                        <a
                                            class="min-w-0 truncate hover:underline"
                                            data-proposal-record-link
                                            :href="itemResult(action, itemIdx).record.url"
                                            wire:navigate
                                            :title="@js(__('View :label')).replace(':label', () => proposalItemLabel(item, action) || item.summary)"
                                            x-text="proposalItemLabel(item, action) || item.summary"
                                        ></a>
                                    </template>

                                    <template x-if="!(itemResult(action, itemIdx)?.record?.url && !hasSharedRecordLink(action, itemIdx))">
                                        <span class="min-w-0 truncate" :class="isSkipped(action, itemIdx) ? 'font-normal text-gray-500 dark:text-gray-400' : ''" x-text="proposalItemLabel(item, action) || item.summary"></span>
                                    </template>

                                    <template x-if="isSkipped(action, itemIdx)">
                                        <span class="shrink-0 text-xs font-normal text-gray-600 dark:text-gray-300" x-text="outcomeLabel(itemResult(action, itemIdx).outcome)"></span>
                                    </template>
                                </div>

                                <template x-if="itemDetailFields(item, action).length > 0">
                                    <div :class="isSkipped(action, itemIdx) ? 'opacity-60' : ''">
                                        @include('chat::livewire.chat.partials._receipt-values', ['fields' => 'itemDetailFields(item, action)', 'excluded' => 'itemResult(action, itemIdx)?.excluded', 'item' => 'item', 'muted' => true])
                                    </div>
                                </template>
                            </div>
                        </template>

                        <template x-for="link in sharedRecordLinks(action)" :key="link.url">
                            <div class="text-xs" data-proposal-shared-link>
                                <a :href="link.url" wire:navigate class="chat-link inline-flex items-center gap-1 text-primary-600 dark:text-primary-400">
                                    <span x-text="link.label"></span>
                                    <x-lucide-external-link class="h-3 w-3" aria-hidden="true" />
                                </a>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </div>
</template>

{{-- A step cancelled by a rejection above it explains itself, rather than
     reading as an unexplained line. --}}
<template x-if="action.cancelled_by && !receiptSettled(group)">
    <p class="px-2 pb-1 ps-8 text-[length:var(--text-micro)] text-gray-500 dark:text-gray-400">
        {{ __('Cancelled with the step it depended on.') }}
    </p>
</template>
