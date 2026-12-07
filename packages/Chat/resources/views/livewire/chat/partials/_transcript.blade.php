{{-- Messages --}}
@php
    // Keep streamed and persisted Markdown styling identical.
    $proseClasses = \Relaticle\Chat\Support\ChatProse::MESSAGE;
@endphp
<div
    x-ref="messages"
    role="log"
    {{-- Streaming mutates the DOM per token; announcing only once the turn
         settles spares screen-reader users hundreds of partial readouts. --}}
    :aria-live="isStreaming ? 'off' : 'polite'"
    aria-relevant="additions text"
    aria-atomic="false"
    x-on:scroll.passive="trackScrollPosition()"
    {{-- Keep sr-only descendants inside the transcript scroll container.
         Otherwise, their static positions can inflate the page height. --}}
    class="relative flex-1 overflow-y-auto px-4 py-6"
>
    <template x-if="messages.length === 0 && !isStreaming">
        <div class="flex h-full items-center justify-center px-6">
            <div class="mx-auto max-w-md text-center">
                <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-primary-50 text-primary-600 dark:bg-primary-900/20 dark:text-primary-400">
                    <x-lucide-sparkles class="h-6 w-6" />
                </div>
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                    {{ __('What do you need to know?') }}
                </h3>
                {{-- The side panel names the record only while one is open, and the page can change under it. --}}
                @php
                    $recordGreeting = __('Ask about this record, or anything else in your CRM.');
                    $generalGreeting = __("Ask about a deal, a person, or what's overdue.");
                    $isSidePanel = ($context ?? 'conversation') === 'side-panel';
                @endphp
                <p
                    class="mt-1 text-sm text-gray-500 dark:text-gray-400"
                    data-chat-empty-greeting
                    @if ($isSidePanel) x-text="pageContext ? @js($recordGreeting) : @js($generalGreeting)" @endif
                >{{ $isSidePanel && filled($pageContextType) && filled($pageContextId) ? $recordGreeting : $generalGreeting }}</p>
            </div>
        </div>
    </template>

    {{-- Sticky date pill: shows the calendar day the user has scrolled past
         (updated via IntersectionObserver over the inline separators below).
         The wrapper is `sticky` + zero-height so toggling the pill never
         shifts scroll content; the pill hangs below that 0px box. `items-start`
         is load-bearing: a flex child of a zero-height row stretches to 0 and
         the label spills out of its own capsule. Purely a supplementary visual
         aid: the inline separators already carry the same information in
         reading order, so it stays out of the accessibility tree. --}}
    <div class="sticky top-2 z-20 flex h-0 items-start justify-center" aria-hidden="true">
        <span
            x-show="stickyDateLabel"
            x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-150"
            x-transition:enter-start="motion-safe:opacity-0"
            x-transition:enter-end="motion-safe:opacity-100"
            x-transition:leave="motion-safe:transition motion-safe:ease-in motion-safe:duration-100"
            x-transition:leave-start="motion-safe:opacity-100"
            x-transition:leave-end="motion-safe:opacity-0"
            x-text="stickyDateLabel"
            style="display: none;"
            class="inline-flex h-7 items-center rounded-full border border-[var(--surface-block-border)] bg-[var(--surface-block-bg)] px-3 text-xs font-medium text-gray-700 shadow-md dark:text-gray-200"
        ></span>
    </div>

    {{-- Top sentinel: intersecting drives loadEarlier() automatically (see
         initLoadEarlierObserver() in transcript.js). Kept outside the
         max-w-3xl/space-y-6 list below so it is a single persistent node,
         never recreated by the x-for over messages, and never disturbs that
         list's own spacing. --}}
    <div x-ref="topSentinel" aria-hidden="true" class="h-px"></div>

    {{-- Fills the scroll viewport so the next-step strip below can be pushed to
         its floor: on a short conversation the offer belongs just above the
         composer, not orphaned under the last bubble with dead space beneath it.
         Dropped while the empty state is up, since that sibling is already
         h-full and the two together would scroll an empty conversation, and
         while a turn is anchored, since the anchor reserve below fills instead. --}}
    <div
        x-ref="messageColumn"
        class="mx-auto flex max-w-3xl flex-col space-y-5"
        :class="(anchorKey || (messages.length === 0 && !isStreaming)) ? '' : 'min-h-full'"
    >
        <template x-if="hasMoreMessages">
            <div class="flex justify-center py-2">
                <button
                    type="button"
                    x-on:click="loadEarlier()"
                    :disabled="loadingEarlier"
                    class="inline-flex h-8 items-center gap-1.5 rounded-full border border-[var(--surface-card-border)] bg-[var(--surface-card-bg)] px-3 text-xs font-medium max-sm:h-10 text-gray-700 transition hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-wait dark:text-gray-300 dark:hover:bg-white/5"
                >
                    <x-lucide-refresh-cw x-show="loadingEarlier" x-cloak class="h-3 w-3 motion-safe:animate-spin" aria-hidden="true" />
                    <span x-text="loadingEarlier ? @js(__('Loading earlier messages…')) : @js(__('Load earlier messages'))"></span>
                </button>
            </div>
        </template>

        {{-- Keyed by stable clientKey, NOT index: splices (regenerate/edit),
             prepends (load earlier) and pops (continuation revert) must not
             re-bind DOM nodes across different logical messages. --}}
        <template x-for="(msg, index) in messages" :key="msg.clientKey || ('i-' + index)">
            {{-- The negative inline margin cancels the padding, so the search
                 highlight below gets breathing room around the bubble without
                 the row shifting when it comes and goes. --}}
            <div
                class="group/message -mx-3 rounded-xl px-3 motion-safe:transition-colors"
                {{-- Jump target for the in-conversation search overlay (see
                     revealMessage() in transcript.js). Absent on an optimistic
                     bubble, which has no server id to search by yet. --}}
                :data-message-id="msg.id || null"
                :data-client-key="msg.clientKey"
                {{-- Tightens the gap AFTER this message when the NEXT one groups
                     with it (space-y-6 on the parent sets each item's own
                     trailing margin, so the message being pulled closer to its
                     successor is the one whose margin must shrink). --}}
                :class="[
                    (index + 1 < messages.length && decorations(index + 1).grouped) ? 'mb-1' : '',
                    (msg.id && msg.id === highlightedMessageId) ? 'bg-primary-50 dark:bg-primary-500/10' : '',
                ]"
            >
                {{-- Day separator: rendered above this message when its calendar
                     day differs from the previous message's. --}}
                <template x-if="decorations(index).daySeparator">
                    <div data-day-separator class="mb-4 flex justify-center">
                        <span
                            x-text="decorations(index).daySeparator"
                            class="rounded-full border border-[var(--surface-card-border)] bg-[var(--surface-card-bg)] px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300"
                        ></span>
                    </div>
                </template>

                {{-- User message --}}
                <template x-if="msg.role === 'user'">
                    <div class="flex justify-end" data-user-bubble :data-grouped="decorations(index).grouped" :data-send-state="msg.sendState ?? 'sent'">
                        {{-- Reading width is the bubble's shrink-to-fit 85%; editing
                             width is the whole message column. Rewriting a long
                             message inside a bubble-sized box is the thing this
                             widening fixes. --}}
                        <div
                            class="flex flex-col items-end gap-1"
                            :class="msg.editing ? 'w-full max-w-full' : 'max-w-[85%]'"
                        >
                            {{-- The card leads the turn, as the chip does in the
                                 composer: the typed words comment on the file. --}}
                            <template x-if="msg.attachment && !msg.editing">
                                <div
                                    data-user-attachment
                                    :title="msg.created_at ? new Date(msg.created_at).toLocaleString(document.documentElement.lang || undefined) : ''"
                                    class="flex max-w-full items-center gap-2.5 rounded-2xl bg-gray-100 px-3 py-2 dark:bg-white/10"
                                    :class="showsTextBubble(msg) ? '' : 'rounded-br-md'"
                                >
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white text-gray-500 ring-1 ring-gray-900/5 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10">
                                        <x-lucide-table x-show="msg.attachment.kind !== 'text'" class="h-4 w-4" aria-hidden="true" />
                                        <x-lucide-file-text x-show="msg.attachment.kind === 'text'" class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <span class="flex min-w-0 flex-col text-start">
                                        <span class="truncate text-sm font-medium text-gray-900 dark:text-gray-100" x-text="msg.attachment.name"></span>
                                        <span x-show="msg.attachment.kind !== 'text'" class="text-xs text-gray-500 dark:text-gray-400" x-text="attachmentRowLabel(msg.attachment.row_count)"></span>
                                    </span>
                                </div>
                            </template>

                            <template x-if="!msg.editing && showsTextBubble(msg)">
                                {{-- Neutral gray pill, matching the Attio reference
                                     (user-directed, 2026-08): the flat assistant
                                     column opposite keeps who-said-what scanning
                                     without a brand tint. --}}
                                <div
                                    data-user-text
                                    :title="msg.created_at ? new Date(msg.created_at).toLocaleString(document.documentElement.lang || undefined) : ''"
                                    class="[overflow-wrap:anywhere] break-words rounded-2xl rounded-br-md bg-gray-100 px-4 py-2.5 text-sm text-gray-900 dark:bg-white/10 dark:text-gray-100"
                                >
                                    <span x-html="renderMessageContent(msg)" class="whitespace-pre-wrap"></span>
                                </div>
                            </template>

                            {{-- Grounding trace: the record this message was bound to. --}}
                            <template x-if="msg.page_context && !msg.editing">
                                <a
                                    :href="msg.page_context.url || '#'"
                                    :class="msg.page_context.url ? '' : 'pointer-events-none'"
                                    class="inline-flex max-w-full items-center gap-1 rounded-full bg-primary-50 px-2 py-0.5 text-[length:var(--text-micro)] font-medium text-primary-700 ring-1 ring-primary-600/20 transition hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-400/30 dark:hover:bg-primary-500/20"
                                >
                                    <x-lucide-at-sign class="h-3 w-3 shrink-0" aria-hidden="true" />
                                    <span class="truncate" x-text="msg.page_context.label"></span>
                                </a>
                            </template>

                            {{-- Failure notice only. There is no delivery receipt on a
                                 sent message: the assistant's reply is the confirmation,
                                 so a clock or checkmark under every bubble was noise.
                                 A send that did NOT land still has to say so, and carry
                                 the retry. --}}
                            <template x-if="msg.sendState === 'failed' && !msg.editing">
                                <div class="flex items-center gap-1 px-1 text-[length:var(--text-micro)] text-red-500 dark:text-red-400">
                                    <span class="inline-flex items-center gap-1" role="alert">
                                        <x-lucide-triangle-exclamation-point class="h-3 w-3 shrink-0" aria-hidden="true" />
                                        <span>{{ __('Not sent') }}</span>
                                        <button
                                            type="button"
                                            data-resend-button
                                            x-on:click="resendMessage(msg)"
                                            :disabled="isStreaming"
                                            class="font-medium text-red-600 underline decoration-red-300 underline-offset-2 hover:text-red-700 disabled:cursor-not-allowed disabled:opacity-60 dark:text-red-400 dark:hover:text-red-300"
                                        >
                                            {{ __('Resend') }}
                                        </button>
                                    </span>
                                </div>
                            </template>

                            <template x-if="msg.editing">
                                <div class="w-full">
                                    {{-- Same frame as the composer bar below: editing a
                                         message and writing a new one are the same act,
                                         so they get the same control, not a tinted
                                         read-mode bubble with an input dropped in it. --}}
                                    <div class="ms-auto grid w-fit min-w-[12rem] max-w-full rounded-2xl border border-[var(--surface-input-border)] bg-white transition focus-within:border-primary-400 dark:bg-gray-900 dark:focus-within:border-primary-500/60">
                                        <textarea
                                            :id="'chat-edit-' + index"
                                            {{-- Focus on mount, not from startEdit(): the click
                                                 that opens the editor destroys the hover action
                                                 row it came from, and that teardown lands after
                                                 startEdit()'s $nextTick and blew the focus away. --}}
                                            x-init="$nextTick(() => { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length); autosize($el) })"
                                            x-model="msg.editText"
                                            {{-- Deferred: the mirror below has to repaint the new
                                                 width first, or autosize() measures the wrapped
                                                 height of the box as it was one keystroke ago. --}}
                                            @input="$nextTick(() => autosize($event.target))"
                                            @keydown.escape.prevent="cancelEdit(msg)"
                                            @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); saveEdit(msg, index) }"
                                            rows="1"
                                            cols="1"
                                            maxlength="5000"
                                            aria-label="{{ __('Edit message') }}"
                                            class="col-start-1 row-start-1 block min-h-[28px] w-full resize-none rounded-2xl border-0 bg-transparent px-4 py-3 text-sm leading-6 text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-gray-100"
                                            style="max-height: 200px;"
                                        ></textarea>
                                        {{-- Width mirror. A textarea has no intrinsic width of
                                             its own beyond `cols`, so an invisible copy of the
                                             text shares the grid cell and lends the box its
                                             max-content width: the frame tracks what is typed
                                             up to the column edge, then wraps. Zero height, so
                                             only the width is borrowed; autosize() still owns
                                             the height. Padding/type must stay in sync with the
                                             textarea above or the two measure differently. --}}
                                        <span
                                            aria-hidden="true"
                                            x-text="(msg.editText || '') + ' '"
                                            class="invisible col-start-1 row-start-1 max-h-0 overflow-hidden whitespace-pre-wrap px-4 py-3 text-sm leading-6 [overflow-wrap:anywhere]"
                                        ></span>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between gap-2">
                                        <span
                                            class="text-[length:var(--text-micro)]"
                                            :class="{
                                                'text-gray-500 dark:text-gray-400': (msg.editText || '').length <= 4900,
                                                'text-amber-600 dark:text-amber-400': (msg.editText || '').length > 4900 && (msg.editText || '').length <= 5000,
                                                'text-red-600 dark:text-red-400': (msg.editText || '').length > 5000,
                                            }"
                                            x-text="(msg.editText || '').length > 4000 ? `${(msg.editText || '').length.toLocaleString()} / 5,000` : ''"
                                        ></span>
                                        <div class="flex gap-2">
                                            <button
                                                type="button"
                                                x-on:click="cancelEdit(msg)"
                                                class="rounded-lg px-2.5 py-1 text-xs font-medium text-gray-600 transition hover:bg-primary-600/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500 dark:text-gray-300 dark:hover:bg-white/10"
                                            >
                                                {{ __('Cancel') }}
                                            </button>
                                            <button
                                                type="button"
                                                x-on:click="saveEdit(msg, index)"
                                                :disabled="!(msg.editText || '').trim() || (msg.editText || '').length > 5000 || isStreaming || rateLimit !== null"
                                                class="rounded-lg bg-primary-600 px-2.5 py-1 text-xs font-medium text-white transition hover:bg-primary-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:bg-primary-600/50"
                                            >
                                                {{ __('Save & resend') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            {{-- Hidden rather than unmounted while a reply streams, so no
                                 bubble changes height mid-turn. --}}
                            <template x-if="!msg.editing">
                                <div
                                    class="flex items-center gap-1 px-1 opacity-0 transition group-hover/message:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100"
                                    :class="{ 'invisible': isStreaming }"
                                >
                                    <button
                                        type="button"
                                        data-copy-button
                                        x-on:click="copyMessage(msg)"
                                        :aria-label="copiedKey === msg.clientKey ? @js(__('Copied')) : @js(__('Copy message'))"
                                        :title="copiedKey === msg.clientKey ? @js(__('Copied')) : @js(__('Copy message'))"
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                                    >
                                        <template x-if="copiedKey === msg.clientKey">
                                            <x-lucide-check class="h-3.5 w-3.5 text-green-600 dark:text-green-400" aria-hidden="true" />
                                        </template>
                                        <template x-if="copiedKey !== msg.clientKey">
                                            <x-lucide-copy class="h-3.5 w-3.5" aria-hidden="true" />
                                        </template>
                                    </button>
                                    <button
                                        type="button"
                                        data-edit-button
                                        x-show="!msg.attachment"
                                        x-on:click="(canEdit(index) && rateLimit === null) && startEdit(msg, index)"
                                        :disabled="!canEdit(index) || rateLimit !== null"
                                        :title="editButtonLabel(index)"
                                        :aria-label="editButtonLabel(index)"
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:bg-transparent disabled:hover:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                                    >
                                        <x-lucide-square-pen class="h-3.5 w-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                {{-- Assistant message: flat on the canvas, no bubble. Long-form
                     markdown (headings, tables, code) reads better unconstrained,
                     which is the layout ChatGPT/Claude/Attio converged on; the
                     user bubble opposite keeps who-said-what scanning. --}}
                <template x-if="msg.role === 'assistant' && (msg.rendered || msg.content || msg.streamError || (index === messages.length - 1 && isStreaming && currentToolStatus))">
                    <div class="flex flex-col items-start" data-assistant-bubble :data-grouped="decorations(index).grouped">
                        <div class="flex w-full justify-start" x-show="msg.content || !msg.rendered || displayBlocks(msg).length > 0 || (index === messages.length - 1 && isStreaming && currentToolStatus)">
                            <div
                                :title="msg.created_at ? @js(__('Completed :time')).replace(':time', new Date(msg.created_at).toLocaleString(document.documentElement.lang || undefined)) : ''"
                                class="w-full min-w-0"
                            >
                                {{-- Rendered reply: text and display blocks interleaved in
                                     reading order. messageSegments() honors {{ '{{block:N}}' }}
                                     placement markers and appends unplaced blocks below,
                                     which is also the no-marker default. --}}
                                <template x-if="msg.rendered">
                                    <div>
                                        <template x-for="(seg, segIdx) in messageSegments(msg)" :key="segIdx">
                                            <div class="w-full">
                                                <template x-if="seg.type === 'html'">
                                                    <div
                                                        x-html="seg.html"
                                                        x-effect="seg.html; $nextTick(() => decorateReply($el))"
                                                        class="{{ $proseClasses }}"
                                                    ></div>
                                                </template>
                                                {{-- Single-element x-for: binds the loop var name
                                                     `block`, which the included partials expect. --}}
                                                <template x-if="seg.type === 'block' && seg.block.block === 'records_table'">
                                                    <template x-for="block in [seg.block]" :key="segIdx + '-table'">
                                                        <div class="my-3 w-full">
                                                            @include('chat::livewire.chat.partials._block-records-table')
                                                        </div>
                                                    </template>
                                                </template>
                                                <template x-if="seg.type === 'block' && seg.block.block === 'record_card'">
                                                    <template x-for="block in [seg.block]" :key="segIdx + '-card'">
                                                        <div class="my-3 w-full">
                                                            @include('chat::livewire.chat.partials._block-record-card')
                                                        </div>
                                                    </template>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="!msg.rendered">
                                    <div class="w-full">
                                        {{-- Hide incomplete Markdown while tokens arrive.
                                             Match the persisted reply styling to prevent reflow. --}}
                                        <template x-if="msg.content">
                                            <div x-html="streamingHtml(msg)" class="{{ $proseClasses }}"></div>
                                        </template>
                                        <template x-if="index === messages.length - 1 && isStreaming && currentToolStatus">
                                            <div data-chat-loading-indicator class="flex items-center gap-2 px-1 py-1 text-xs" role="status" :class="{ 'mt-2': msg.content }">
                                                <span class="h-1.5 w-1.5 rounded-full bg-gray-400 motion-safe:animate-pulse dark:bg-gray-500" aria-hidden="true"></span>
                                                <span data-chat-loading-label x-text="pendingLabel"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <template x-if="(msg.sources || []).length > 0">
                            <div data-web-sources class="mt-2 flex w-full flex-wrap items-center gap-1.5 px-1" role="group" aria-label="{{ __('Sources') }}">
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Sources') }}</span>
                                <template x-for="source in msg.sources" :key="source.url">
                                    <a
                                        data-web-source
                                        :href="source.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :title="source.title || source.url"
                                        :aria-label="sourceLabel(msg.sources, source)"
                                        class="inline-flex max-w-[14rem] items-center gap-1 rounded-md border border-gray-200 bg-[var(--surface-card-bg)] px-1.5 py-0.5 text-xs text-gray-600 transition hover:border-gray-300 hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/20 dark:hover:text-white"
                                    >
                                        <x-lucide-globe class="h-3 w-3 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                                        <span class="truncate" x-text="sourceLabel(msg.sources, source)"></span>
                                    </a>
                                </template>
                            </div>
                        </template>

                        <template x-if="msg.streamError">
                            <div class="mt-2 flex max-w-[85%] items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 dark:border-amber-700 dark:bg-amber-900/20" role="alert">
                                <x-lucide-triangle-exclamation-point class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                                <span class="flex-1 text-xs text-amber-800 [overflow-wrap:anywhere] dark:text-amber-200" x-text="msg.streamError"></span>
                                <button
                                    type="button"
                                    data-retry-button
                                    x-show="msg.retryable && !isStreaming && !rateLimit && canRetryTurn(index)"
                                    x-on:click="retryTurn(msg)"
                                    class="inline-flex h-8 shrink-0 items-center rounded-md bg-amber-600 px-2.5 text-xs font-medium text-white max-sm:h-10 transition hover:bg-amber-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400"
                                >
                                    {{ __('Retry') }}
                                </button>
                                <button
                                    type="button"
                                    data-retry-on-auto-button
                                    x-show="msg.retryOnAuto && msg.retryable && !isStreaming && !rateLimit && canRetryTurn(index)"
                                    x-on:click="selectModel('auto'); retryTurn(msg)"
                                    class="inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-md border border-amber-600 px-2.5 text-xs font-medium max-sm:h-10 text-amber-800 transition hover:bg-amber-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 dark:border-amber-400 dark:text-amber-200 dark:hover:bg-amber-900/40"
                                >
                                    {{ __('Retry on Auto') }}
                                </button>
                            </div>
                        </template>

                        <template x-if="msg.content">
                            <div
                                class="mt-1 flex items-center gap-1 px-1 opacity-0 transition group-hover/message:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100"
                                :class="{ 'invisible': !msg.rendered }"
                            >
                                <button
                                    type="button"
                                    data-copy-button
                                    x-on:click="copyMessage(msg)"
                                    :aria-label="copiedKey === msg.clientKey ? @js(__('Copied')) : @js(__('Copy message'))"
                                    :title="copiedKey === msg.clientKey ? @js(__('Copied')) : @js(__('Copy message'))"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                                >
                                    <template x-if="copiedKey === msg.clientKey">
                                        <x-lucide-check class="h-3.5 w-3.5 text-green-600 dark:text-green-400" aria-hidden="true" />
                                    </template>
                                    <template x-if="copiedKey !== msg.clientKey">
                                        <x-lucide-copy class="h-3.5 w-3.5" aria-hidden="true" />
                                    </template>
                                </button>
                                {{-- Icon-only like its copy/thumbs siblings (ChatGPT's action-row
                                     density); the tooltip carries the label. --}}
                                <button
                                    type="button"
                                    data-regenerate-button
                                    x-show="!isStreaming && hasUserPrompt(index) && !precedingPromptHasAttachment(index)"
                                    x-on:click="regenerateMessage(index)"
                                    :disabled="!canRegenerate(index) || rateLimit !== null"
                                    :aria-label="regenerateButtonLabel(index)"
                                    :title="regenerateButtonLabel(index)"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-200 dark:disabled:hover:bg-transparent dark:disabled:hover:text-gray-400"
                                >
                                    <x-lucide-refresh-cw class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                                <template x-if="msg.id">
                                    <span class="flex items-center gap-0.5">
                                        <button
                                            type="button"
                                            x-on:click="rateMessage(msg, 'up')"
                                            :aria-pressed="msg.feedback?.rating === 'up'"
                                            aria-label="{{ __('Good response') }}"
                                            title="{{ __('Good response') }}"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-md transition hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:hover:bg-gray-800"
                                            :class="msg.feedback?.rating === 'up' ? 'text-green-600 dark:text-green-400' : 'text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                                        >
                                            <template x-if="msg.feedback?.rating === 'up'">
                                                <x-lucide-thumbs-up class="h-3.5 w-3.5" aria-hidden="true" />
                                            </template>
                                            <template x-if="msg.feedback?.rating !== 'up'">
                                                <x-lucide-thumbs-up class="h-3.5 w-3.5" aria-hidden="true" />
                                            </template>
                                        </button>
                                        <button
                                            type="button"
                                            x-on:click="rateMessage(msg, 'down')"
                                            :aria-pressed="msg.feedback?.rating === 'down'"
                                            aria-label="{{ __('Bad response') }}"
                                            title="{{ __('Bad response') }}"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-md transition hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:hover:bg-gray-800"
                                            :class="msg.feedback?.rating === 'down' ? 'text-red-600 dark:text-red-400' : 'text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                                        >
                                            <template x-if="msg.feedback?.rating === 'down'">
                                                <x-lucide-thumbs-down class="h-3.5 w-3.5" aria-hidden="true" />
                                            </template>
                                            <template x-if="msg.feedback?.rating !== 'down'">
                                                <x-lucide-thumbs-down class="h-3.5 w-3.5" aria-hidden="true" />
                                            </template>
                                        </button>
                                    </span>
                                </template>
                            </div>
                        </template>

                        {{-- Thumbs-down detail funnel: category chips + optional comment --}}
                        <template x-if="msg.feedbackPanelOpen">
                            <div class="mt-2 w-full max-w-[85%] rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
                                <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('What went wrong?') }}</p>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <template x-for="cat in feedbackCategories" :key="cat.value">
                                        <button
                                            type="button"
                                            x-on:click="msg.feedbackCategory = (msg.feedbackCategory === cat.value ? null : cat.value)"
                                            x-text="cat.label"
                                            :aria-pressed="msg.feedbackCategory === cat.value"
                                            class="rounded-full border px-3 py-1.5 text-xs font-medium transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
                                            :class="msg.feedbackCategory === cat.value
                                                ? 'border-primary-500 bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300'
                                                : 'border-[var(--surface-card-border)] bg-[var(--surface-card-bg)] text-gray-600 hover:border-gray-300 dark:text-gray-300'"
                                        ></button>
                                    </template>
                                </div>
                                <textarea
                                    x-model="msg.feedbackComment"
                                    rows="2"
                                    maxlength="1000"
                                    placeholder="{{ __('Tell us more (optional)') }}"
                                    aria-label="{{ __('Feedback details') }}"
                                    class="mt-2 block w-full resize-none rounded-md border-[var(--surface-input-border)] bg-[var(--surface-input-bg)] px-2.5 py-1.5 text-xs text-gray-900 placeholder:text-gray-400 focus:border-primary-500 focus:ring-primary-500 dark:text-gray-100"
                                ></textarea>
                                <div class="mt-2 flex justify-end gap-2">
                                    <button
                                        type="button"
                                        x-on:click="msg.feedbackPanelOpen = false"
                                        class="rounded-md px-2.5 py-1 text-xs font-medium text-gray-500 transition hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-gray-400 dark:hover:bg-gray-700"
                                    >
                                        {{ __('Skip') }}
                                    </button>
                                    <button
                                        type="button"
                                        x-on:click="submitFeedbackDetail(msg)"
                                        class="rounded-md bg-primary-600 px-2.5 py-1 text-xs font-medium text-white transition hover:bg-primary-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
                                    >
                                        {{ __('Submit') }}
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Paywall card for credits_exhausted state --}}
                <template x-if="msg.paywall">
                    <div class="flex justify-start">
                        <div class="flex max-w-[85%] flex-col gap-3 rounded-2xl rounded-bl-md border border-amber-200 bg-amber-50 px-4 py-4 dark:border-amber-900/50 dark:bg-amber-900/10">
                            <div class="flex items-center gap-2">
                                <x-lucide-sparkles class="h-5 w-5 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                                <h4 class="text-sm font-semibold text-amber-900 dark:text-amber-100" x-text="msg.paywall.heading"></h4>
                            </div>
                            <p class="text-sm text-amber-800 dark:text-amber-200" x-text="msg.paywall.body"></p>
                            <div class="flex gap-2">
                                <a :href="msg.paywall.upgrade_url" class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-amber-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400">
                                    {{ __('Add credits') }}
                                </a>
                            </div>
                        </div>
                    </div>
                </template>

                {{-- Receipts: a decided proposal stays inline as its receipt lines.
                     A still-pending batch that already has some resolved items
                     ALSO renders inline as a compact progress line (the editor
                     for the unresolved items lives docked at the composer; see
                     input area). A fully-unresolved proposal is dock-only. --}}
                <template x-if="msg.pending_actions && msg.pending_actions.length > 0">
                    <div class="mt-3 space-y-3">
                        <template x-for="group in proposalGroups(msg)" :key="group.key">
                            <div>
                                <template x-if="group.actions.some((a) => a.status !== 'pending' || hasItemResults(a))">
                                    @include('chat::livewire.chat.partials._proposal-receipt')
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </template>

        {{-- Pre-token streaming indicator: flat shimmer label where the
             assistant's text will land --}}
        <template x-if="showThinkingIndicator()">
            <div class="flex justify-start" aria-label="{{ __('Assistant is thinking') }}" role="status">
                <div data-chat-loading-indicator class="flex items-center gap-2 px-1 py-2 text-sm text-gray-600 dark:text-gray-300">
                    <span class="h-1.5 w-1.5 rounded-full bg-gray-400 motion-safe:animate-pulse dark:bg-gray-500" aria-hidden="true"></span>
                    <span data-chat-loading-label x-text="pendingLabel"></span>
                </div>
            </div>
        </template>

        {{-- Next steps for the turn that just ended, drafted by NextStepSuggester
             and cleared the moment the user sends anything. On a reopened
             conversation they sit at the floor of the transcript, where the eye
             already is; in an anchored turn they land directly under the reply,
             inside the reserve, so their late arrival moves nothing on screen.
             `margin-top: auto` is inline because the column's own `space-y-5`
             out-specifies a margin utility on one of its children; x-show only
             ever writes `display`, so it leaves this alone. --}}
        <div
            x-show="!hasPendingProposal && !isStreaming && nextSteps.length > 0"
            {{-- The panel ships no `[x-cloak]` rule (see the jump-to-latest
                 button below), so the pre-Alpine hidden state is an inline
                 style; x-show clears it when it flips true. --}}
            style="display: none"
            :style="{ marginTop: showsSetupButtons() ? '' : 'auto' }"
            x-transition:enter="motion-safe:transition motion-safe:duration-[var(--duration-base)] motion-safe:ease-[var(--ease-out-expo)]"
            x-transition:enter-start="motion-safe:translate-y-1 motion-safe:opacity-0"
            x-transition:enter-end="motion-safe:translate-y-0 motion-safe:opacity-100"
            class="flex flex-col items-start gap-0.5"
            :class="showsSetupButtons() ? 'pt-0' : 'pt-5'"
            role="group"
            aria-label="{{ __('Suggested next steps') }}"
        >
            <template x-for="step in nextSteps" :key="step.id ?? step.prompt ?? step.url">
                <div class="contents">
                    <template x-if="!showsSetupButtons()">
                        <button
                            type="button"
                            data-next-step
                            x-on:click="sendNextStep(step)"
                            class="group/step flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm text-gray-500 transition hover:bg-[var(--surface-card-bg)] hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-gray-400 dark:hover:text-gray-100"
                        >
                            <x-lucide-corner-down-right class="h-4 w-4 shrink-0 text-gray-400 transition group-hover/step:text-primary-500 dark:text-gray-500" aria-hidden="true" />

                            <span class="truncate" x-text="step.label"></span>
                        </button>
                    </template>

                    <template x-if="showsSetupButtons() && step.kind !== 'link'">
                        <button
                            type="button"
                            data-next-step
                            x-on:click="sendNextStep(step)"
                            class="group/step flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm text-gray-500 transition hover:bg-[var(--surface-card-bg)] hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-gray-400 dark:hover:text-gray-100"
                        >
                            <span class="contents text-gray-400 transition group-hover/step:text-primary-500 dark:text-gray-500" aria-hidden="true" x-html="setupButtonIcons[step.icon] ?? ''"></span>

                            <span class="truncate" x-text="step.label"></span>
                        </button>
                    </template>

                    <template x-if="showsSetupButtons() && nextStepLink(step)">
                        <a
                            data-next-step
                            :href="nextStepLink(step).href"
                            :target="nextStepLink(step).external ? '_blank' : null"
                            :rel="nextStepLink(step).external ? 'noopener noreferrer' : null"
                            class="group/step flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm text-gray-500 transition hover:bg-[var(--surface-card-bg)] hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-gray-400 dark:hover:text-gray-100 no-underline"
                        >
                            <span class="contents text-gray-400 transition group-hover/step:text-primary-500 dark:text-gray-500" aria-hidden="true" x-html="setupButtonIcons[step.icon] ?? ''"></span>

                            <span class="truncate" x-text="step.label"></span>

                            <template x-if="nextStepLink(step).external">
                                <span class="sr-only">{{ __('onboarding/setup.opens_in_new_tab') }}</span>
                            </template>
                        </a>
                    </template>
                </div>
            </template>
        </div>
    </div>

    {{-- Anchor reserve, sized by syncAnchorReserve() in transcript.js. Outside the
         message column so writing its height never re-triggers the observer. --}}
    <div x-ref="anchorReserve" aria-hidden="true" class="[overflow-anchor:none]"></div>

    {{-- Scroll-to-bottom button: sticky to the bottom of THIS scrollable transcript
         viewport, mirroring the sticky date pill above it (same zero-height-wrapper
         trick). Anchoring here rather than to the page means it can never land on
         top of the docked proposal card: the composer/dock sit entirely outside
         this scrolling box, whatever height they take, so there is nothing in this
         container for the button to overlap.

         Shown for the whole time the user is away from the bottom, not just when
         new content lands (the old "New messages" pill): scrolling back down is
         the same intent whether or not the assistant has replied since, and an
         affordance that appears only on someone else's timing is one the user
         cannot find when they want it. At the bottom there is nowhere to go, so
         it hides rather than sitting there dead. x-show, not x-if, so it fades
         both ways instead of popping in and out of the DOM on every scroll. --}}
    <div class="sticky bottom-2 z-20 flex h-0 items-end justify-center">
        <button
            type="button"
            {{-- The panel ships no `[x-cloak]` rule, so the pre-Alpine hidden
                 state is an inline style; x-show clears it when it flips true. --}}
            style="display: none"
            x-show="!pinnedToBottom"
            x-on:click="jumpToLatest()"
            aria-label="{{ __('Scroll to latest messages') }}"
            title="{{ __('Scroll to latest messages') }}"
            {{-- Icon-only circle, matching the Attio reference (user-directed,
                 2026-08). Solid block tier, not the translucent card tier:
                 this floats OVER the transcript, and at gray-50/80 the
                 message bubble underneath read straight through it.
                 `items-end` on the wrapper keeps the zero-height row from
                 squashing the circle. --}}
            class="inline-flex h-8 w-8 items-center justify-center rounded-full border border-[var(--surface-block-border)] bg-[var(--surface-block-bg)] text-gray-600 shadow-md transition hover:bg-gray-50 hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 motion-safe:active:scale-[0.98] dark:text-gray-300 dark:hover:bg-white/5 dark:hover:text-white"
            x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-150"
            x-transition:enter-start="motion-safe:opacity-0 motion-safe:translate-y-1"
            x-transition:enter-end="motion-safe:opacity-100 motion-safe:translate-y-0"
            x-transition:leave="motion-safe:transition motion-safe:ease-in motion-safe:duration-100"
            x-transition:leave-start="motion-safe:opacity-100 motion-safe:translate-y-0"
            x-transition:leave-end="motion-safe:opacity-0 motion-safe:translate-y-1"
        >
            <x-lucide-arrow-down class="h-4 w-4" aria-hidden="true" />
        </button>
    </div>
</div>
