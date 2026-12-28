// Message array manipulation, scroll pinning, jump pill, copy, and inline
// editing for the chat transcript. Spread into the `chatInterface` Alpine
// component alongside sendModule() and streamModule(): see
// chat-interface.blade.php for the composition and the two accessors
// (`hasPendingProposal`, `pendingLabel`) that stay inline there because a
// `get` property cannot survive an object spread.

import { MENTION_CHIP_CLASS } from './mention-chip';
import { htmlToText } from './copy';

const CONVERSATION_CACHE_MAX_MESSAGES = 200;
const CONVERSATION_CACHE_LIMIT = 5;

// In-conversation search (Cmd+F). The endpoint enforces min:2, so anything
// shorter is not worth a round trip.
const SEARCH_MIN_QUERY = 2;
const SEARCH_DEBOUNCE_MS = 250;
// Safety net on the load-until-found loop. The normal exits are "found" and
// "no more history"; this only catches a server that keeps handing back full
// pages forever. 40 pages is 2000 messages at the component's PAGE_SIZE.
const MAX_SEARCH_JUMP_PAGES = 40;
const LOAD_EARLIER_POLL_MS = 40;
const LOAD_EARLIER_TIMEOUT_MS = 10000;
const SEARCH_HIGHLIGHT_MS = 2600;
const CONVERSATION_ID_PLACEHOLDER = '__CONVERSATION_ID__';

// Consecutive same-role messages closer together than this render as one
// visual group (no repeated timestamp/avatar chrome, tighter spacing).
const GROUPING_GAP_MINUTES = 3;

// A plan row names a record an earlier step creates as ":name (step :step)", by locale template.
let planLabelPattern = null;

function planLabelMatch(template, text) {
    planLabelPattern ??= new RegExp(`^${template.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(':name', '(?<name>.+)').replace(':step', '(?<step>\\d+)')}$`);

    return text.match(planLabelPattern);
}

// Two custom attributes may share a label, so a display row is known by its code.
const fieldKey = (field) => field.code ?? field.label;

// Alpine reads a batch's shared rows once per row it draws, so they are worked out once per display and decision.
const sharedFieldsCache = new WeakMap();

// Send anchor: an anchored row stops this far below the transcript's top edge. The
// previous turn's action row and spacing take 56px, leaving three 24px lines of its text.
const ANCHOR_GAP_PX = 128;
// A row taller than this anchors on its tail instead (assistant-ui's 10em/6em).
const ANCHOR_TALL_ROW_PX = 160;
const ANCHOR_TALL_ROW_TAIL_PX = 96;

// A records_table block carries the WHOLE page the model read (see
// BaseReadListTool: it stopped slicing server-side so the model and the
// table never disagree about what was shown). But a chat bubble that scrolls
// past ten rows stops reading as a summary and starts reading as a dump, so
// the client still caps the PAINT at this many rows until the user asks for
// the rest via the collapse toggle.
const RECORDS_TABLE_COLLAPSE_ROWS = 10;

// Cache-first conversation switching (window-scoped Map, LRU-capped at 5).
//
// Confirmed empirically before writing this: clicking a `wire:navigate`
// sidebar link destroys the whole Alpine tree, not just the swapped content
// region (a marker written onto `this` before switching was gone on the new
// instance after the transition; a marker written onto `window` survived;
// the SAME main-page click also wiped a marker on the side panel's own
// nested chatInterface instance, even though the side panel itself was
// never clicked). The side panel's OWN `openConversation()` was not driven
// directly, but it changes the `@livewire(...)` component key, and a keyed
// Livewire remount is a destroy-then-mount by definition, so it is expected
// to behave the same way. Either way, an in-memory `this.conversationCache`
// property would be destroyed on every switch and buy nothing: only
// `window` outlives the switch, hence the cache lives there instead.
//
// Scoped to the authenticated user via an "owner" tag: whenever the tag does
// not match the current user, the whole cache is discarded before use. This
// is a defense-in-depth measure (in normal operation login/logout are hard
// navigations that already wipe `window`), not the only thing keeping
// conversations apart: conversation ids are unique per row regardless of
// workspace, so there is no id collision vector between two different workspaces'
// conversations to begin with.
function conversationCacheEntries(userId) {
    const existing = window.__chatConversationCache;
    if (existing && existing.owner === userId) {
        return existing.entries;
    }
    const entries = new Map();
    window.__chatConversationCache = { owner: userId, entries };
    return entries;
}

function cacheConversationMessages(userId, conversationId, messages) {
    if (!conversationId) return;

    // Capped by size as well as count. A transcript walked back through
    // MAX_SEARCH_JUMP_PAGES carries rendered HTML, display blocks and pending
    // actions for hundreds of messages, and five of those live on `window` across
    // every wire:navigate. Skipping the outsized ones costs one cache miss; keeping
    // them costs the tab.
    if (Array.isArray(messages) && messages.length > CONVERSATION_CACHE_MAX_MESSAGES) return;

    const entries = conversationCacheEntries(userId);
    entries.delete(conversationId);
    entries.set(conversationId, messages);
    while (entries.size > CONVERSATION_CACHE_LIMIT) {
        const oldestKey = entries.keys().next().value;
        entries.delete(oldestKey);
    }
}

// Bumps recency (moves the entry to the end of Map's insertion order) so the
// cap above evicts the conversation that was viewed longest ago, not merely
// the one cached first.
function readCachedConversationMessages(userId, conversationId) {
    const entries = conversationCacheEntries(userId);
    if (!entries.has(conversationId)) return null;
    const messages = entries.get(conversationId);
    entries.delete(conversationId);
    entries.set(conversationId, messages);
    return messages;
}

// Alpine's navigate plugin hands the destination as a real URL object (see
// vendor/livewire/livewire's forwarded `alpine:navigate` -> `livewire:navigate`
// event), but this also accepts a bare string defensively.
function conversationIdFromNavigateUrl(url) {
    if (!url) return null;
    try {
        const href = typeof url === 'string' ? url : url.href;
        const { pathname } = new URL(href, window.location.origin);
        const match = pathname.match(/\/chats\/([^/?#]+)\/?$/);
        return match ? match[1] : null;
    } catch (_) {
        return null;
    }
}

// Alpine's `messages` array is reactive (Proxy-wrapped); JSON round-tripping
// it before it goes into the cache both strips the Proxy (structuredClone
// throws on one, see plainDocument() in send.js for the same trap) and
// deep-clones so a later edit to the live array can never silently mutate
// what is sitting in the cache.
function snapshotMessages(messages) {
    try {
        return JSON.parse(JSON.stringify(messages));
    } catch (_) {
        return null;
    }
}

export const transcriptModule = ({ messagesUrl, messageSearchUrlTemplate, messageSearchUnreachableText, messageSearchStalledText, todayLabel, yesterdayLabel, feedbackDeleteConfirmText, blockTitles, blockColumnLabels, blockFooterTemplate, blockSortTexts, blockShowAllTemplate, blockShowFewerText, blockOpenUrlTemplate, attachmentRowText, attachmentRowsTemplate, feedbackCategories, proposalTexts }) => ({
    messageSearchUrlTemplate,
    messageSearchUnreachableText,
    messageSearchStalledText,
    prependScrollAnchor: null,
    // Guards loadEarlier() against re-entry: the top-sentinel observer
    // (see initLoadEarlierObserver) re-checks on every qualifying layout
    // change, so without this a single scroll-to-top would fire the Livewire
    // call repeatedly before the first request even lands.
    loadingEarlier: false,
    _loadEarlierObserver: null,
    // clientKey of the message whose "Copied" indicator is showing.
    copiedKey: null,
    _copiedTimer: null,

    // Floating sticky-date pill (see initDaySeparatorObserver): the label of
    // the last inline day separator the user has scrolled past, or null when
    // none has (single-day transcript, or still at the very top).
    stickyDateLabel: null,
    _daySeparatorObserver: null,
    _daySeparatorEls: null,
    _unwatchDaySeparatorCount: null,

    // Bridge state for the docked livewire proposal-card. The signature of the
    // whole pending set dedupes proposal:set-active dispatches, so a plan that
    // gains a step mid-stream still re-docks (see syncActiveProposal).
    _lastActiveProposalId: null,
    _lastActiveProposalSignature: null,

    // Conversation switcher overlay (Cmd+O / Ctrl+O, see onChatRootKeydown()).
    // Full-page chat only (see the guard in onChatRootKeydown); the side panel
    // has its own history dropdown. The item list is fetched fresh on every
    // open, matching the side panel's own loadHistory()/filteredHistory()
    // fetch-and-substring-filter pattern rather than something new.
    switcherOpen: false,
    switcherQuery: '',
    switcherLoading: false,
    switcherError: false,
    switcherItems: [],
    switcherActiveIndex: 0,

    // In-conversation search overlay (Cmd+F / Ctrl+F, see onChatRootKeydown()).
    // Same interaction model as the switcher above: type to filter, arrows to
    // move, Enter to act, Esc to dismiss. Unlike the switcher it does not
    // filter a preloaded list client-side, because the transcript the user is
    // looking at is only the newest page: the hits it needs may not be in the
    // DOM at all, which is the whole reason the server endpoint exists.
    searchOpen: false,
    searchQuery: '',
    searchLoading: false,
    searchError: false,
    searchResults: [],
    searchActiveIndex: 0,
    // True while the load-until-found loop is pulling earlier pages;
    // searchUnreachable when it finished without ever seeing the id (the
    // message was superseded between the search and the jump); searchStalled
    // when a history load never came back at all.
    searchJumping: false,
    searchUnreachable: false,
    searchStalled: false,
    // Set by Escape (see onChatRootKeydown) while searchJumping is true; the
    // loop below checks it once per page and bails, a user-left exit rather
    // than a failure, so it must not set searchStalled/searchUnreachable.
    searchJumpCancelled: false,
    highlightedMessageId: null,
    _searchDebounceTimer: null,
    _searchRequestToken: 0,
    _highlightTimer: null,

    // Scroll ownership (see scrollToBottom): streaming only autoscrolls while
    // the user is pinned near the bottom. The jump-to-latest button keys off
    // this alone, so it is there the whole time the user is reading back, not
    // only in the moment new content happens to land.
    pinnedToBottom: true,
    // Held while animateScrollTo()'s animation is in flight; see the comment there.
    scrollAnimating: false,
    _scrollAnimationTimer: null,
    anchorKey: null,
    _anchorScrollPending: false,
    // An in-flight anchor scroll's target, then where the reader came to rest on
    // it. Layout changes above the anchor move both, until the reader scrolls away.
    _anchorScrollTarget: null,
    _anchorRestTop: null,
    // Whether the anchor rests on a tall sent row's tail, decided when the row first lands.
    _anchorOnTail: null,
    _anchorObserver: null,

    // Stable identity for the x-for key: server id when persisted, otherwise a
    // minted client uuid that survives reconciliation (never reassigned).
    ensureClientKey(m) {
        if (!m.clientKey) {
            m.clientKey = m.id || ('c-' + (window.crypto?.randomUUID?.() ?? (Date.now() + '-' + Math.random())));
        }
        return m;
    },

    // The strip belongs to the last answer in the transcript, so a reload (or a
    // paint from the conversation cache) restores it from that row's persisted
    // next_steps. Anything older is stale by definition: its turn has already
    // been followed by another one.
    nextStepsFromTranscript() {
        const last = this.messages.findLast((m) => m.role === 'assistant');
        return Array.isArray(last?.next_steps) ? last.next_steps : [];
    },

    // Fills the composer and sends in one go. The prompt is what the model
    // wrote for this step, never the label: the label is shorthand for the
    // reader, the prompt is the sentence the assistant needs.
    sendNextStep(step) {
        if (!step?.prompt || this.isStreaming || this.rateLimit) return;
        this.input = step.prompt;
        this.localEditor()?.setText(step.prompt);
        this.$nextTick(() => {
            // sendMessage() reads the id before its first await, so clearing it
            // right after the call keeps a send it refused from tagging the next one.
            this.pendingNextStepId = step.id ?? null;
            this.sendMessage();
            this.pendingNextStepId = null;
        });
    },

    // Setup options carry an id, their own icon and sit under the reply.
    // Plain suggester chips in the same conversation carry no id.
    showsSetupButtons() {
        return this.isSetupConversation
            && this.nextSteps.length > 0
            && this.nextSteps.every((step) => !!step.id);
    },

    // Only an http(s) address becomes a link: the row comes from stored meta.
    nextStepLink(step) {
        if (step?.kind !== 'link' || !step.url) return null;
        try {
            const url = new URL(step.url, window.location.href);
            if (url.protocol !== 'http:' && url.protocol !== 'https:') return null;
            return { href: step.url, external: url.origin !== window.location.origin };
        } catch {
            return null;
        }
    },

    // Normalizes a server-fetched message row for the transcript: stable
    // client key, marks assistant rows as already-rendered HTML, and seeds
    // the per-row UI state the templates bind to. Shared by the initial
    // mount hydration and the chat:messages-prepended handler (see
    // chat-interface.blade.php).
    hydrateServerMessage(m) {
        this.ensureClientKey(m);
        if (m.role === 'assistant') {
            m.rendered = true;
            m.prerendered = true;
            if (!Array.isArray(m.next_steps)) {
                m.next_steps = [];
            }
            if (!Array.isArray(m.sources)) {
                m.sources = [];
            }
            m.feedback = m.feedback ?? null;
            m.feedbackPanelOpen = false;
            m.feedbackCategory = m.feedback?.category ?? null;
            m.feedbackComment = '';
        }
        if (m.role === 'user') {
            m.editing = false;
            m.editText = '';
        }
    },

    sourceLabel(sources, source) {
        if (sources.filter((s) => s.domain === source.domain).length < 2) {
            return source.domain;
        }

        if (source.title) {
            return source.title;
        }

        try {
            const path = new URL(source.url).pathname;

            return path === '/' ? source.domain : source.domain + path;
        } catch {
            return source.domain;
        }
    },

    // Calendar-day comparison uses the BROWSER's local timezone. No user
    // timezone is threaded to any chat view today (users.timezone is only
    // ever read server-side, to seed the agent's system prompt in
    // ProcessChatMessage): adding a new server-to-client channel just for
    // this would be new plumbing the task does not call for.
    sameCalendarDay(a, b) {
        if (!a || !b) return false;
        const da = new Date(a);
        const db = new Date(b);
        if (Number.isNaN(da.getTime()) || Number.isNaN(db.getTime())) return false;
        return da.getFullYear() === db.getFullYear()
            && da.getMonth() === db.getMonth()
            && da.getDate() === db.getDate();
    },

    minutesBetween(a, b) {
        if (!a || !b) return Infinity;
        const diff = new Date(b).getTime() - new Date(a).getTime();
        return Number.isNaN(diff) ? Infinity : Math.abs(diff) / 60000;
    },

    formatDaySeparator(iso) {
        if (!iso) return null;
        const parsed = new Date(iso);
        if (Number.isNaN(parsed.getTime())) return null;
        const now = new Date();
        if (this.sameCalendarDay(iso, now)) return todayLabel;
        const yesterday = new Date(now);
        yesterday.setDate(yesterday.getDate() - 1);
        if (this.sameCalendarDay(iso, yesterday)) return yesterdayLabel;
        return parsed.toLocaleDateString(document.documentElement.lang || undefined, { month: 'long', day: 'numeric', year: 'numeric' });
    },

    // Per-message render decorations, keyed by position in `messages`.
    //  - grouped: same role as the previous message, under the grouping gap,
    //    and the previous message carries no pending action (a proposal card
    //    must never be visually swallowed into a tight group).
    //  - daySeparator: the formatted date to show above this message, when
    //    its calendar day differs from the previous message's (null for the
    //    very first message, since there is nothing to differ from yet).
    decorations(index) {
        const msg = this.messages[index];
        if (!msg) return { grouped: false, daySeparator: null };
        const prev = index > 0 ? this.messages[index - 1] : null;

        const grouped = !!prev
            && prev.role === msg.role
            && this.minutesBetween(prev.created_at, msg.created_at) < GROUPING_GAP_MINUTES
            && !(Array.isArray(prev.pending_actions) && prev.pending_actions.length > 0);

        const daySeparator = (prev && prev.created_at && msg.created_at && !this.sameCalendarDay(prev.created_at, msg.created_at))
            ? this.formatDaySeparator(msg.created_at)
            : null;

        return { grouped, daySeparator };
    },

    // --- Read-tool display blocks -------------------------------------------
    //
    // A block is built inside the queued chat job, whose locale is whoever
    // happened to send that turn, and it is then persisted and re-read by
    // every later reader of the conversation. So its chrome (the table
    // heading, the core column's label) is generated in English and
    // translated HERE, at render time, against the reader's own locale. The
    // server strings stay as the fallback for anything these maps miss.

    // Blocks this build knows how to paint, in payload order. Filtering here
    // rather than in the template means an unregistered type leaves no empty
    // frame or stray margin behind.
    displayBlocks(msg) {
        return (msg?.display_blocks || []).filter((block) => window.ChatModules.isKnownBlock(block?.block));
    },

    // Interleaved render plan for an assistant reply: html and block segments
    // in reading order. The model places a block mid-reply by writing
    // {{block:N}} (1-based, tool-call order) alone on its own line, which both
    // markdown pipelines wrap as its own <p>; the reply splits there and the
    // real block component renders in that spot. Everything degrades to the
    // old behaviour: no markers, an out-of-range N, or a marker the split
    // cannot honor (inline mid-sentence) leaves the text intact minus the
    // marker and appends the unplaced blocks below the reply in order.
    messageSegments(msg) {
        const blocks = this.displayBlocks(msg);
        const html = msg.prerendered ? (msg.content || '') : window.renderMarkdown(msg.content || '');
        const stripStray = (chunk) => chunk.replace(/\{\{block:\d+\}\}/g, '');

        // Marker N follows tool-call order. A blockless earlier tool can make
        // that order differ from the display-block array index.
        const blockIndexForMarker = (markerOrder) => {
            const byOrder = blocks.findIndex((block) => block?.tool_call_order === markerOrder);
            if (byOrder !== -1) return byOrder;
            return blocks.some((block) => block?.tool_call_order !== undefined) ? -1 : markerOrder - 1;
        };

        const segments = [];
        const placed = new Set();
        const re = /<p>\s*\{\{block:(\d+)\}\}\s*<\/p>/g;
        let last = 0;
        let match;

        while ((match = re.exec(html)) !== null) {
            const idx = blockIndexForMarker(Number(match[1]));
            const before = stripStray(html.slice(last, match.index));
            if (before.trim() !== '') segments.push({ type: 'html', html: before });
            if (idx >= 0 && idx < blocks.length && !placed.has(idx)) {
                placed.add(idx);
                segments.push({ type: 'block', block: blocks[idx] });
            }
            last = re.lastIndex;
        }

        const rest = stripStray(html.slice(last));
        if (rest.trim() !== '') segments.push({ type: 'html', html: rest });

        blocks.forEach((block, idx) => {
            if (!placed.has(idx)) segments.push({ type: 'block', block });
        });

        return segments;
    },

    // Render streaming Markdown without exposing raw syntax.
    // Hide block markers until reconciliation.
    // Hide incomplete trailing markers and links until they close.
    streamingHtml(msg) {
        const text = (msg?.content || '')
            .replace(/\{\{block:\d+\}\}/g, '')
            .replace(/\{\{[^}]*\}?$/, '')
            .replace(/\{$/, '')
            .replace(/\[([^\]]*)\]\([^)]*$/, '$1')
            .replace(/\[[^\]]*$/, '');

        return window.renderMarkdown(text);
    },

    blockTitle(block) {
        return blockTitles[block?.type] ?? (block?.title || '');
    },

    // Two tables of one record type in a reply differ only in how they were read.
    blockSortLabel(block) {
        const sort = block?.sort;
        if (!sort) return '';

        const descending = sort.startsWith('-');
        const field = sort.replace(/^-/, '');

        if (field === 'created_at') return descending ? blockSortTexts.newest : blockSortTexts.oldest;
        if (field === 'updated_at') return descending ? blockSortTexts.recentlyUpdated : blockSortTexts.leastRecentlyUpdated;
        if (field === block.core) return descending ? blockSortTexts.zToA : blockSortTexts.aToZ;

        const column = (block.columns || []).find((c) => c.key === field);
        const label = column ? this.blockColumnLabel(block, column) : field.replace(/_/g, ' ');

        return (descending ? blockSortTexts.descending : blockSortTexts.ascending).replace(':column', () => label);
    },

    // Only columns THIS build named are ours to translate, and the map is
    // keyed by block type so a workspace's own custom attribute can share a key with
    // one of ours without inheriting our label: a records_table's non-core
    // columns are custom attributes, named by the workspace in the workspace's own words,
    // while an activity table's columns are all ours.
    blockColumnLabel(block, column) {
        return blockColumnLabels[block?.type]?.[column?.key] ?? (column?.label || '');
    },

    // A row may name its own record type: an activity table's rows point at a
    // mix of companies, tasks and notes, while a records_table's rows all share
    // the block's type.
    blockRowType(block, row) {
        return row?.type ?? block?.type;
    },

    // `cells` is sparse: formatStored() emits nothing for a field the record
    // holds no value for, so any column key can be missing from any row.
    blockCell(row, column) {
        return row?.cells?.[column?.key] ?? '';
    },

    // A link cell names its first records; `more` counts the rest, kept apart so the
    // cell truncates the names and never the count.
    blockCellMore(row, column) {
        return row?.more?.[column?.key] ?? '';
    },

    // The record's own name cell links to the record; a promoted filter/sort
    // column sits in front of it and must not steal the link.
    blockCellLinksRecord(block, row, column) {
        return column?.key === block?.core && !!row?.url && this.blockCell(row, column) !== '';
    },

    // --- Records-table row collapse (D4) ------------------------------------
    //
    // Widget state, not tool state: whether a block is expanded lives ONLY in
    // this plain object, never on `block` or `msg` themselves. That keeps the
    // OpenAI Apps SDK boundary this codebase already follows for `data` versus
    // `display_block` intact one level deeper: the tool result stays exactly
    // what the model saw, and "did the user click show-more" is purely a
    // rendering fact. Never reaches the server. `expandedBlocks` itself is
    // excluded from the conversation cache's snapshotMessages() (which clones
    // `messages`, not this), so switching conversations forgets it too - only
    // the KEYS below ever survive inside `messages`, and only because they are
    // plain data already present there for other reasons (see blockKey).
    expandedBlocks: {},

    // Identity for a records_table block, deliberately NOT read off the block
    // object: reconcileLatestAssistant() (stream.js) replaces
    // `assistantMsg.display_blocks` wholesale with a brand-new array of
    // brand-new objects on every stream-end and on the lost-stream watchdog,
    // so anything minted onto the old `block` is gone the moment that runs -
    // silently collapsing an expanded table and orphaning its expandedBlocks
    // entry. Composed instead from two things that are already stable:
    //  - msg.clientKey: minted once by ensureClientKey() and never reassigned,
    //    by its own contract survives reconciliation;
    //  - block.tool_call_order: stamped by DisplayBlocks::collect() on every
    //    path that ever produces this block (initial load AND reconcile), so
    //    a re-fetched block for the SAME tool call always carries the SAME
    //    order number, even though it is a different object instance.
    // Two blocks in one message get distinct keys because tool_call_order is
    // per tool call. Sanitized so it can double as a DOM id (aria-controls
    // target for the toggle button below).
    blockKey(msg, block) {
        const raw = `${msg?.clientKey ?? 'msg'}-${block?.tool_call_order ?? 'blk'}`;
        return 'rt-' + raw.replace(/[^a-zA-Z0-9_-]/g, '-');
    },

    toggleBlockExpanded(msg, block) {
        const key = this.blockKey(msg, block);
        this.expandedBlocks[key] = !this.expandedBlocks[key];
    },

    blockIsExpanded(msg, block) {
        return !!this.expandedBlocks[this.blockKey(msg, block)];
    },

    blockCanExpand(block) {
        return (block?.rows || []).length > RECORDS_TABLE_COLLAPSE_ROWS;
    },

    // The rows the table actually paints: every row once expanded, otherwise
    // the first RECORDS_TABLE_COLLAPSE_ROWS of the page `block.rows` already
    // holds in full (see BaseReadListTool, which stopped slicing server-side).
    blockVisibleRows(msg, block) {
        const rows = block?.rows || [];
        return this.blockIsExpanded(msg, block) ? rows : rows.slice(0, RECORDS_TABLE_COLLAPSE_ROWS);
    },

    blockToggleLabel(msg, block) {
        return this.blockIsExpanded(msg, block)
            ? blockShowFewerText
            : blockShowAllTemplate.replace(':count', String((block?.rows || []).length));
    },

    // D5: the entity's real list page, present on the payload only when the
    // tool's OWN pagination says a further page exists (see
    // BaseReadListTool::openUrlFor / RecordReferenceResolver::indexUrlFor).
    // Distinct from the row toggle above: expanding to see every row already
    // on this page never reveals a row that lives on page 2. No expansion
    // state involved, so this stays keyed on `block` alone.
    blockOpenUrl(block) {
        return block?.open_url ?? null;
    },

    blockOpenUrlLabel(block) {
        return blockOpenUrlTemplate
            .replace(':total', String(block?.total ?? ''))
            .replace(':title', this.blockTitle(block));
    },

    blockFooter(msg, block) {
        const showing = this.blockVisibleRows(msg, block).length;
        const from = Number(block?.from ?? 0);

        // On any page past the first the rows are a window into the middle of the
        // result set, so a bare count would claim they are the leading N.
        const label = from > 1 && showing > 0
            ? `${from}-${from + showing - 1}`
            : String(showing);

        return blockFooterTemplate
            .replace(':showing', label)
            .replace(':total', String(block?.total ?? showing));
    },

    // Counts VISIBLE rows, not the full page: while collapsed this is what
    // keeps "Showing 10 of 25" honest instead of silently claiming credit for
    // rows 11-25, which are in the DOM's data but not yet painted.
    blockHasMore(msg, block) {
        return (block?.total ?? 0) > this.blockVisibleRows(msg, block).length;
    },

    // Sticky date pill: a floating element (see chat-interface.blade.php)
    // shows the label of whichever inline `[data-day-separator]` the user
    // has most recently scrolled past. Re-wired on every change to the
    // message COUNT (push, splice, prepend), not a deep watch on `messages`
    // itself, which would also fire on every streamed token and rescan the
    // DOM on each one.
    initDaySeparatorObserver() {
        this.$nextTick(() => this.refreshDaySeparatorObserver());
        this._unwatchDaySeparatorCount = this.$watch('messages.length', () => {
            this.$nextTick(() => this.refreshDaySeparatorObserver());
        });
    },

    refreshDaySeparatorObserver() {
        const container = this.$refs.messages;
        if (!container || typeof IntersectionObserver === 'undefined') return;

        if (this._daySeparatorObserver) {
            this._daySeparatorObserver.disconnect();
            this._daySeparatorObserver = null;
        }

        this._daySeparatorEls = Array.from(container.querySelectorAll('[data-day-separator]'));
        if (this._daySeparatorEls.length === 0) {
            this.stickyDateLabel = null;
            return;
        }

        // The callback ignores individual entries and re-scans from scratch:
        // isIntersecting alone can't tell which of several separators is the
        // one the user last scrolled past (that needs their relative order),
        // so the observer here is purely a cheap "something moved near the
        // top, go recompute" signal rather than the source of truth itself.
        this._daySeparatorObserver = new IntersectionObserver(
            () => this.updateStickyDateLabel(),
            { root: container, threshold: [0, 1] },
        );
        this._daySeparatorEls.forEach((el) => this._daySeparatorObserver.observe(el));
        this.updateStickyDateLabel();
    },

    updateStickyDateLabel() {
        const container = this.$refs.messages;
        if (!container || !this._daySeparatorEls) return;

        const containerTop = container.getBoundingClientRect().top;
        let active = null;
        for (const el of this._daySeparatorEls) {
            if (el.getBoundingClientRect().top - containerTop <= 1) {
                active = el;
            } else {
                break;
            }
        }

        this.stickyDateLabel = active ? active.textContent.trim() : null;
    },

    teardownDaySeparatorObserver() {
        if (this._daySeparatorObserver) {
            this._daySeparatorObserver.disconnect();
            this._daySeparatorObserver = null;
        }
        this._daySeparatorEls = null;
        if (typeof this._unwatchDaySeparatorCount === 'function') {
            this._unwatchDaySeparatorCount();
            this._unwatchDaySeparatorCount = null;
        }
    },

    // Auto-loads earlier history when the top sentinel (see topSentinel ref in
    // _transcript.blade.php, a single node placed above the message list,
    // OUTSIDE the x-for loop) scrolls into view. Unlike the day-separator
    // observer above, this is created exactly once and never needs
    // re-observing on a message.length change: the sentinel is a persistent
    // DOM node rather than one recreated per message, so array replacement
    // (conversation switch, regenerate/edit splices) never detaches it and
    // never leaves this observer watching a stale element.
    initLoadEarlierObserver() {
        const container = this.$refs.messages;
        const sentinel = this.$refs.topSentinel;
        if (!container || !sentinel || typeof IntersectionObserver === 'undefined') return;

        // init() (and so this, deferred off it) can run more than once for
        // the same live component (confirmed empirically), and already
        // guarded the same way by refreshDaySeparatorObserver() above.
        // Without disconnecting a prior instance first, each extra call
        // leaves its OWN IntersectionObserver alive watching the same
        // sentinel, and since they fire independently (not synchronously
        // back to back), more than one can slip past the loadingEarlier
        // guard and each pull a real page, duplicating messages.
        if (this._loadEarlierObserver) {
            this._loadEarlierObserver.disconnect();
            this._loadEarlierObserver = null;
        }

        this._loadEarlierObserver = new IntersectionObserver((entries) => {
            const visible = entries.some((entry) => entry.isIntersecting);
            if (visible) this.loadEarlier();
        }, { root: container });

        this._loadEarlierObserver.observe(sentinel);
    },

    teardownLoadEarlierObserver() {
        if (this._loadEarlierObserver) {
            this._loadEarlierObserver.disconnect();
            this._loadEarlierObserver = null;
        }
    },

    // Stashes the CURRENT conversation's transcript so a later switch back to
    // it can paint instantly. Called from destroy() (every teardown path:
    // wire:navigate, the side panel's keyed remount) and also from the start
    // of switchConversation() itself: see the comment there for why leaving
    // it to destroy() alone would lose data on a rapid switch.
    stashConversationCache() {
        if (!this.conversationId) return;
        const snapshot = snapshotMessages(this.messages);
        if (!snapshot) return;
        cacheConversationMessages(this.userId, this.conversationId, snapshot);
    },

    // Paints a cached transcript for `targetConversationId` into THIS
    // still-alive instance the moment a switch begins, well before the real
    // wire:navigate round trip resolves. Server truth always wins: whatever
    // this paints is provisional only, because the navigation that follows
    // always finishes by destroying this instance and mounting a fresh one
    // from ChatInterface::mount()'s ConversationMessagesQuery fetch, which wholesale
    // replaces it regardless of whether the cache was right, stale, or
    // (via the ownership tag) refused outright. Returns true on a cache hit.
    switchConversation(targetConversationId) {
        if (!targetConversationId || targetConversationId === this.conversationId) return false;

        const cached = readCachedConversationMessages(this.userId, targetConversationId);
        if (!cached) return false;

        // Capture THIS conversation's true current state before it gets
        // overwritten below. Without this, a rapid switch (A -> C, cache
        // miss, immediately -> B, cache hit) would have already clobbered
        // this.messages/conversationId by the time destroy() runs, and
        // destroy()'s own stash would redundantly re-cache the wrong
        // (already-overwritten) content instead of A's real last state.
        this.stashConversationCache();

        // A pending draft-save debounce reads this.conversationId at fire
        // time (see send.js saveDraft()/destroy()'s own comment on this
        // exact bug): cancel it now that conversationId is about to change
        // out from under it, rather than let it fire later against the
        // wrong bucket.
        clearTimeout(this.draftDebounceTimer);

        this.messages = snapshotMessages(cached) ?? cached;
        this.conversationId = targetConversationId;

        // The cache stores messages only (see cacheConversationMessages()),
        // not whether more history exists, so this cannot know the real
        // answer for targetConversationId. Left stale (true, inherited from
        // whichever conversation was open before), the top-sentinel observer
        // could fire loadEarlierMessages() during this transitional window,
        // before the real wire:navigate swap replaces this instance: that
        // call would run against the Livewire component's STILL-OLD
        // server-side conversationId and land its response in the array now
        // painted for a different conversation. False is always safe here:
        // the destroy()-then-remount that always follows repaints with the
        // real value moments later. loadingEarlier and prependScrollAnchor
        // reset alongside it for the same reason: left stale (inherited from
        // whichever loadEarlier() call, if any, was in flight for the OLD
        // conversation), a late response landing after this paint would
        // apply its scroll-restore math against THIS conversation's now
        // totally unrelated scrollHeight, and a stale loadingEarlier=true
        // would wedge this freshly-painted conversation's own sentinel from
        // ever loading its real history.
        this.hasMoreMessages = false;
        this.loadingEarlier = false;
        this.prependScrollAnchor = null;

        // Hits and the highlight belong to the conversation being left: a
        // message id from it will never appear in the one being painted, so
        // carrying either over would just leave a dead result list open.
        // Belongs to the conversation being left, exactly like the search state
        // below it. The paint re-seeds it from the transcript it just painted.
        this.nextSteps = this.nextStepsFromTranscript();

        this.dismissMessageSearch();
        this.searchResults = [];
        this.searchActiveIndex = 0;
        this.searchUnreachable = false;
        this.searchStalled = false;
        this.highlightedMessageId = null;
        clearTimeout(this._highlightTimer);

        this.clearAnchor();
        this.scrollToBottom(true);

        this.$nextTick(() => {
            window.dispatchEvent(new CustomEvent('chat:cache-painted', {
                detail: { conversationId: targetConversationId },
            }));
        });

        return true;
    },

    // Only the full-page chat reacts to sidebar navigation: the side panel is
    // a different conversation entirely and must not have its transcript
    // hijacked just because the user navigated the main page elsewhere.
    // Guarded against mid-stream state (isStreaming / an active rate-limit
    // countdown) because both hold live references into this.messages
    // (the streaming target bubble, the countdown's userMsg) that a swap out
    // from under them would silently misfile onto the new conversation.
    installConversationSwitchWatch() {
        if (this.context !== 'conversation') return;
        this._conversationSwitchHandler = (event) => {
            if (this.isStreaming || this.rateLimit) return;
            const targetId = conversationIdFromNavigateUrl(event?.detail?.url);
            if (targetId) this.switchConversation(targetId);
        };
        document.addEventListener('livewire:navigate', this._conversationSwitchHandler);
    },

    uninstallConversationSwitchWatch() {
        if (this._conversationSwitchHandler) {
            document.removeEventListener('livewire:navigate', this._conversationSwitchHandler);
            this._conversationSwitchHandler = null;
        }
    },

    autosize(el) {
        el.style.height = 'auto';
        el.style.height = Math.min(el.scrollHeight, 200) + 'px';
    },

    renderMessageContent(message) {
        const emptyDocument = !message.document || (Array.isArray(message.document.content) && message.document.content.length === 0);

        if (emptyDocument) {
            return this.escapeHtml(message.content ?? '');
        }

        // Server-resolved mention URLs are authoritative. When a message carries a
        // `mentions` array (loaded from the backend) links are rendered ONLY from
        // it, never from the client-controlled document. A just-sent (optimistic)
        // message has no server mentions yet, so it falls back to the picker URL
        // stored on the node, which is still scheme-validated before use.
        const serverMentions = Array.isArray(message.mentions) ? message.mentions : null;
        const mentionUrls = {};
        (serverMentions ?? []).forEach((m) => {
            if (m && m.id != null && m.url) {
                mentionUrls[String(m.id)] = m.url;
            }
        });

        return this.walkDocumentToHtml(message.document, { mentionUrls, allowNodeUrl: serverMentions === null });
    },

    walkDocumentToHtml(node, ctx = {}) {
        if (!node) return '';
        if (node.type === 'doc') {
            return (node.content ?? []).map((c) => this.walkDocumentToHtml(c, ctx)).join('');
        }
        if (node.type === 'paragraph') {
            const children = (node.content ?? []).map((c) => this.walkDocumentToHtml(c, ctx)).join('');
            return `<p>${children}</p>`;
        }
        if (node.type === 'text') {
            return this.escapeHtml(node.text ?? '');
        }
        if (node.type === 'mention') {
            return this.renderMentionNode(node, ctx);
        }
        if (node.type === 'hardBreak') {
            return '<br>';
        }
        return '';
    },

    renderMentionNode(node, ctx = {}) {
        const id = node.attrs?.id ?? '';
        const idAttr = this.escapeHtml(id);
        const type = this.escapeHtml(node.attrs?.type ?? '');
        const label = this.escapeHtml(node.attrs?.label ?? '');
        const baseClass = MENTION_CHIP_CLASS;

        let url = ctx.mentionUrls?.[String(id)] ?? null;
        if (!url && ctx.allowNodeUrl) {
            url = node.attrs?.url ?? null;
        }

        if (url && this.isSafeUrl(url)) {
            const href = this.escapeHtml(url);
            return `<a href="${href}" target="_blank" rel="noopener noreferrer" data-mention-id="${idAttr}" data-mention-type="${type}" class="${baseClass} no-underline transition-colors hover:bg-primary-200 dark:hover:bg-primary-900/60">@${label}</a>`;
        }

        return `<span data-mention-id="${idAttr}" data-mention-type="${type}" class="${baseClass}">@${label}</span>`;
    },

    isSafeUrl(url) {
        if (typeof url !== 'string' || url === '') return false;
        // Root-relative ("/app/...") URLs are same-origin and safe. Both off-origin
        // authority forms are rejected: per the URL spec a special scheme treats "\\"
        // like "/" in path-or-authority state, so "/\\evil.com" resolves to
        // https://evil.com/ and must not take the same-origin fast path.
        if (url.startsWith('//') || url.startsWith('/\\')) return false;
        if (url.startsWith('/')) return true;
        try {
            const parsed = new URL(url, window.location.origin);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
        } catch (_) {
            return false;
        }
    },

    escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    },

    // Shared by the manual "Load earlier messages" button and the top-sentinel
    // observer. loadingEarlier is cleared in two places, deliberately NOT
    // symmetrically: chat-interface.blade.php's chat:messages-prepended
    // handler clears it only AFTER the scroll-restore has moved the sentinel
    // out of view (confirmed empirically: clearing it any earlier, e.g. as
    // soon as the $wire promise settles, races that restore: the sentinel
    // is still geometrically visible for one more frame, the observer sees
    // that and fires a second real request before the first one's restore
    // has run). .catch() here only covers the request actually failing.
    loadEarlier() {
        if (this.loadingEarlier || !this.hasMoreMessages) return;
        this.loadingEarlier = true;

        const el = this.$refs.messages;
        this.prependScrollAnchor = el ? el.scrollHeight : 0;

        this.$wire.loadEarlierMessages().catch(() => {
            this.loadingEarlier = false;
        });
    },

    visiblePendingActions() {
        const now = Date.now();
        return this.messages
            .flatMap((m) => m.pending_actions || [])
            .filter((a) => a.status === 'pending' && !this.proposalHasLapsed(a, now));
    },

    // A proposal the server will refuse, seen from the client. The composer is
    // hidden while one is docked, so getting this wrong strands the user with no
    // way to type: the server sweeps lapsed proposals on a five-minute schedule
    // and broadcasts nothing, and ProposalCard's own query already excludes them,
    // so a tab that trusted `status` alone kept an empty card docked forever.
    // A payload without the instant (a card rendered before this shipped) is
    // never treated as lapsed -- the server stays the authority either way.
    proposalHasLapsed(action, now = Date.now()) {
        if (!action?.expires_at) return false;
        const at = Date.parse(action.expires_at);
        return Number.isFinite(at) && at <= now;
    },

    // Marks what has lapsed so the card reads "Expired" instead of vanishing, and
    // re-arms for the next one. Status is what the transcript renders from, so
    // writing it here is also what releases the composer.
    sweepLapsedProposals() {
        const now = Date.now();

        for (const message of this.messages) {
            for (const action of (message.pending_actions || [])) {
                if (action.status === 'pending' && this.proposalHasLapsed(action, now)) {
                    this.settleLocally(action, 'expired');
                }
            }
        }

        this.scheduleProposalExpirySweep();
    },

    // Fires ON the earliest expiry rather than polling, so the composer comes
    // back at the moment it becomes usable. Background tabs are throttled and may
    // fire late, which is why installProposalExpiryWatch() also sweeps on focus:
    // late is harmless (the server refuses either way), invisible is not.
    scheduleProposalExpirySweep() {
        clearTimeout(this._proposalExpiryTimer);

        const now = Date.now();
        const next = this.messages
            .flatMap((m) => m.pending_actions || [])
            .filter((a) => a.status === 'pending' && a.expires_at)
            .map((a) => Date.parse(a.expires_at))
            .filter((at) => Number.isFinite(at) && at > now)
            .sort((a, b) => a - b)[0];

        if (next === undefined) return;

        // setTimeout overflows past ~24.8 days and fires immediately; clamping to
        // a day means a longer TTL just re-arms instead of spinning.
        const delay = Math.min(next - now + 250, 86_400_000);
        this._proposalExpiryTimer = setTimeout(() => this.sweepLapsedProposals(), delay);
    },

    installProposalExpiryWatch() {
        this._onProposalExpiryFocus = () => {
            if (document.visibilityState === 'visible') this.sweepLapsedProposals();
        };
        document.addEventListener('visibilitychange', this._onProposalExpiryFocus);
    },

    uninstallProposalExpiryWatch() {
        clearTimeout(this._proposalExpiryTimer);
        if (this._onProposalExpiryFocus) {
            document.removeEventListener('visibilitychange', this._onProposalExpiryFocus);
            this._onProposalExpiryFocus = null;
        }
    },

    activePendingActionId() {
        const pending = this.visiblePendingActions();
        return pending.length > 0 ? pending[0].pending_action_id : null;
    },

    // Keyed on the WHOLE pending set, not just the docked id: a chained turn
    // streams its steps in one by one, and the dock has to be told about the
    // later ones, otherwise it keeps rendering the plan as it looked when only
    // step one existed.
    syncActiveProposal() {
        const pending = this.visiblePendingActions();
        const signature = pending.map((a) => a.pending_action_id).join(',');
        if (signature === this._lastActiveProposalSignature) return;
        this._lastActiveProposalSignature = signature;
        this.scheduleProposalExpirySweep();

        const id = pending.length > 0 ? pending[0].pending_action_id : null;
        this._lastActiveProposalId = id;

        if (window.Livewire?.dispatch) {
            window.Livewire.dispatch('proposal:set-active', { id, context: this.context, model: this.selectedModel ?? null });
        }
    },

    findPendingAction(id) {
        for (const m of this.messages) {
            const found = (m.pending_actions || []).find((a) => a.pending_action_id === id);
            if (found) return found;
        }
        return null;
    },

    // Bridges BOTH resolution channels into one place: the resolving tab's own
    // synchronous Livewire `proposal:resolved` dispatch (which CARRIES the
    // created record), AND the `.pending_action.resolved` Reverb broadcast
    // every subscribed tab (including the resolving one, a moment later)
    // receives with `record` always null (see stream.js's
    // handlePendingActionResolved and PendingActionService::broadcastResolution
    // server-side). The resolving tab therefore gets this call TWICE for the
    // same resolution, and `ShouldBroadcastNow` typically delivers the
    // record-less broadcast FIRST (mid-request, before the Livewire response
    // finishes rendering). Whichever payload carries a record must still win
    // on the record, regardless of arrival order, so the "already applied"
    // guard below only gates the one-time ai-write-completed refresh, not the
    // record merge. There is no socket-id-based toOthers() filter to lean on
    // instead: this app never wires Echo's socket id onto outgoing Livewire
    // requests.
    applyProposalResolution(payload) {
        const action = this.findPendingAction(payload.pendingActionId);
        if (!action) return;

        let isNewResolution = false;

        if (payload.index === null || payload.index === undefined) {
            // Single proposal.
            if (action.status === 'pending') {
                action.status = payload.decision === 'approved' ? 'approved' : 'rejected';
                isNewResolution = true;
            }
            if (payload.record && !action.record) action.record = payload.record;
            // Why the step ended, not just that it did: a cascade cancel renders
            // "Cancelled with the step it depended on." off this field, and
            // without it the live card says only "Rejected" until a reload.
            if (payload.cancelledBy) action.cancelled_by = payload.cancelledBy;
        } else {
            // Batch item: the transcript renders per-item status 'approved'/'skipped'.
            const existing = action.itemResults && action.itemResults[payload.index];
            if (!existing) {
                action.itemResults = {
                    ...action.itemResults,
                    [payload.index]: {
                        status: payload.decision === 'approved' ? 'approved' : 'skipped',
                        record: payload.record || null,
                    },
                };
                // Mirror finalizeBatchIfComplete server-side: a batch whose every
                // item was skipped finalizes as rejected, not approved.
                if (payload.finalized) {
                    action.status = Object.values(action.itemResults).some((r) => r?.status === 'approved')
                        ? 'approved'
                        : 'rejected';
                }
                isNewResolution = true;
            } else if (payload.record && !existing.record) {
                action.itemResults = {
                    ...action.itemResults,
                    [payload.index]: { ...existing, record: payload.record },
                };
            }
        }

        this.applyReceipts(payload.receipts);

        if (!isNewResolution) return;

        if (payload.decision === 'approved' && window.Livewire?.dispatch) {
            window.Livewire.dispatch('ai-write-completed', {
                entityType: action.entity_type ?? null,
                operation: action.operation ?? null,
            });
        }
    },

    // Record citations are stored root-relative (`/r/{type}/{id}`) so a
    // transcript renders on whatever host serves it. Pasted anywhere else they
    // have to carry the origin. Only the markdown form is rewritten: what
    // reaches the clipboard is always text built by messageCopyText(), never
    // the markup the transcript happens to be painting.
    absolutizeRecordLinks(text) {
        return text.replaceAll('](/r/', `](${window.location.origin}/r/`);
    },

    // The copy payload for one message. A user message is stored as plain text
    // already (its mentions are painted from `document`, see
    // renderMessageContent). An assistant reply goes through the same segment
    // plan the transcript paints from, so the copy carries its display blocks
    // in the order they are shown and reads identically whether the reply just
    // streamed (markdown in `content`) or came back on a reload (server HTML).
    messageCopyText(msg) {
        if (msg?.role !== 'assistant') {
            return (msg?.content || '').trim();
        }

        const parts = this.messageSegments(msg)
            .map((segment) => (segment.type === 'html' ? htmlToText(segment.html) : this.blockCopyText(segment.block)))
            .filter((part) => part !== '');

        return this.absolutizeRecordLinks(parts.join('\n\n')).trim();
    },

    // A display block is a painted object, not prose, so it is serialized from
    // its payload rather than from the DOM. A block type with no serializer
    // here copies as nothing rather than as an empty placeholder, matching
    // displayBlocks()'s own drop-the-unknown rule.
    blockCopyText(block) {
        if (block?.block === 'records_table') return this.recordsTableCopyText(block);
        if (block?.block === 'record_card') return this.recordCardCopyText(block);

        return '';
    },

    // Every row on the page, not blockVisibleRows(): the collapse toggle is
    // paint state (see expandedBlocks), so honoring it here would hand two
    // readers of the same transcript two different tables.
    recordsTableCopyText(block) {
        const columns = block?.columns || [];
        const rows = block?.rows || [];
        const title = this.blockTitle(block);

        if (columns.length === 0 || rows.length === 0) return title;

        const cell = (row, column) => {
            const value = this.blockCell(row, column);

            if (Array.isArray(value)) {
                return value.map((chip) => this.linkCopyText(chip?.label, chip?.url)).join(', ');
            }

            if (this.blockCellLinksRecord(block, row, column)) {
                return this.linkCopyText(value, row.url);
            }

            const more = this.blockCellMore(row, column);

            return more ? `${value}, ${more}` : String(value);
        };

        const line = (cells) => `| ${cells.map((value) => String(value).replaceAll('|', '\\|')).join(' | ')} |`;

        return [
            title,
            line(columns.map((column) => this.blockColumnLabel(block, column))),
            line(columns.map(() => '---')),
            ...rows.map((row) => line(columns.map((column) => cell(row, column)))),
        ].join('\n');
    },

    recordCardCopyText(block) {
        const fields = Array.isArray(block?.fields) ? block.fields : [];

        return [
            this.linkCopyText(block?.title, block?.url),
            ...fields.map((field) => `${field?.label ?? ''}: ${this.fieldCopyText(field)}`),
        ].join('\n');
    },

    // Mirrors _proposal-field.blade.php: a badges/link field paints one chip
    // per entry, and an update row paints the value it replaces alongside it.
    fieldCopyText(field) {
        const values = Array.isArray(field?.values) ? field.values : [];
        const value = values.length > 0
            ? values.join(', ')
            : String(field?.new ?? field?.value ?? '');

        return field?.old ? `${field.old} → ${value}` : value;
    },

    linkCopyText(label, url) {
        const text = String(label ?? '').trim();

        if (!url) return text;

        return text === '' ? String(url) : `[${text}](${url})`;
    },

    async copyMessage(msg) {
        const text = this.messageCopyText(msg);
        if (!text) return;

        try {
            await navigator.clipboard.writeText(text);
            this.copiedKey = msg.clientKey;
            clearTimeout(this._copiedTimer);
            this._copiedTimer = setTimeout(() => { this.copiedKey = null; }, 1500);
        } catch (_) { /* clipboard blocked, silently ignore */ }
    },

    // Runs after sanitizing, which drops every <button> and every `target` a
    // reply carries: the copy button and the new-tab links are ours alone.
    decorateReply(root) {
        root.querySelectorAll('a[href]').forEach((link) => {
            if (new URL(link.href, window.location.href).origin === window.location.origin) return;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
        });

        root.querySelectorAll('pre').forEach((pre) => {
            if (pre.querySelector('[data-code-copy]')) return;

            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.codeCopy = '';
            button.className = 'chat-icon-button absolute end-1.5 top-1.5 bg-[var(--surface-subtle-bg)]/85 hover:bg-[var(--surface-control-hover-bg)] backdrop-blur-xs dark:bg-gray-950/85 dark:hover:bg-[var(--surface-control-hover-bg)]';
            this.showCodeCopyState(button, false);
            button.addEventListener('click', () => this.copyCode(pre, button));

            pre.classList.add('relative');
            pre.querySelector('code')?.classList.add('pe-10');
            pre.append(button);
        });
    },

    showCodeCopyState(button, copied) {
        const label = copied ? this.codeCopy.copied : this.codeCopy.copy;
        button.setAttribute('aria-label', label);
        button.title = label;
        button.innerHTML = copied ? this.codeCopy.copiedIcon : this.codeCopy.copyIcon;
    },

    async copyCode(pre, button) {
        try {
            await navigator.clipboard.writeText((pre.querySelector('code')?.innerText ?? '').trimEnd());
            this.showCodeCopyState(button, true);
            setTimeout(() => this.showCodeCopyState(button, false), 1500);
        } catch (_) { /* clipboard blocked, silently ignore */ }
    },

    feedbackCategories,

    // Injected copy for decided proposals: outcome icons and words come from
    // ProposalOutcome, the per-entity verbs from ProposalEntity::receipts().
    proposalTexts: {
        outcomes: {},
        head: { one: '', other: '' },
        justNow: '',
        leftOut: '',
        localOutcomes: {},
        settleOrder: [],
        changes: { one: '', other: '' },
        receipts: {},
        proposeAgain: '',
        proposeAgainPrompt: '',
        ...proposalTexts,
    },

    // Thumbs funnel: up = one tap; down = rating recorded immediately, then an
    // optional category/comment panel. Tapping the active thumb retracts.
    async rateMessage(msg, rating) {
        if (!msg.id) return;

        if (msg.feedback?.rating === rating) {
            // A saved category survives reload (msg.feedback.category comes back
            // from the server); a saved comment only survives within this same
            // session (feedbackComment resets to '' on load, the server never
            // sends it back, see ConversationMessagesQuery). Either one means the
            // user typed real detail that a silent toggle-off would discard.
            const hasSavedDetail = rating === 'down'
                && (msg.feedback?.category || (msg.feedbackComment || '').trim() !== '');
            if (hasSavedDetail && !window.confirm(feedbackDeleteConfirmText)) return;

            const previous = msg.feedback ? { ...msg.feedback } : null;
            msg.feedback = null;
            msg.feedbackPanelOpen = false;
            await this.postFeedback(msg, null, previous);
            return;
        }

        const previous = msg.feedback ? { ...msg.feedback } : null;
        msg.feedback = { rating, category: null };
        msg.feedbackPanelOpen = rating === 'down';
        msg.feedbackCategory = null;
        msg.feedbackComment = '';
        await this.postFeedback(msg, { rating }, previous);
    },

    async submitFeedbackDetail(msg) {
        if (!msg.id || msg.feedback?.rating !== 'down') {
            msg.feedbackPanelOpen = false;
            return;
        }
        const previous = msg.feedback ? { ...msg.feedback } : null;
        msg.feedback = { rating: 'down', category: msg.feedbackCategory ?? null };
        msg.feedbackPanelOpen = false;
        await this.postFeedback(msg, {
            rating: 'down',
            category: msg.feedbackCategory ?? null,
            comment: (msg.feedbackComment || '').trim() || null,
        }, previous);
    },

    // Optimistic UI with a revert: the thumbs never block the conversation,
    // but a failed request must not leave a rating painted as saved. `previous`
    // is the caller's pre-mutation snapshot of msg.feedback.
    async postFeedback(msg, payload, previous = null) {
        try {
            const url = messagesUrl + '/' + msg.id + '/feedback';
            const headers = {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            };
            const res = payload === null
                ? await fetch(url, { method: 'DELETE', headers })
                : await fetch(url, { method: 'POST', headers, body: JSON.stringify(payload) });
            if (!res.ok) throw new Error('failed');
        } catch (_) {
            msg.feedback = previous;
            msg.feedbackPanelOpen = false;
        }
    },

    // Whether this message came from a prompt at all. A reply with no user
    // message before it has nothing to regenerate FROM: the button is hidden
    // rather than disabled, because every disabled reason the UI can offer is
    // about a pending approval and would be a lie here.
    hasUserPrompt(index) {
        return this.messages.slice(0, index).some((m) => m.role === 'user');
    },

    // A file sent on its own says everything the turn has to say, so the text
    // bubble would paint as an empty pill beside the card. Measured on the
    // rendered output: a stored turn carries an empty paragraph, not "".
    showsTextBubble(message) {
        return !message.attachment || htmlToText(this.renderMessageContent(message)) !== '';
    },

    attachmentRowLabel(count) {
        return count === 1
            ? attachmentRowText
            : attachmentRowsTemplate.replace(':count', count.toLocaleString());
    },

    // A single-use attachment is consumed by the turn it was sent with, so
    // regenerate/retry/edit have no file left to resend and would silently
    // drop the CSV context the model saw the first time.
    precedingPromptHasAttachment(index) {
        const userIndex = this.messages.slice(0, index).findLastIndex((m) => m.role === 'user');
        return userIndex !== -1 && !!this.messages[userIndex].attachment;
    },

    canRegenerate(index) {
        const msg = this.messages[index];
        if (msg?.pending_actions?.some((a) => a.status === 'pending')) {
            return false;
        }
        if (this.precedingPromptHasAttachment(index)) {
            return false;
        }
        return this.hasUserPrompt(index);
    },

    canRetryTurn(index) {
        return this.hasUserPrompt(index) && !this.precedingPromptHasAttachment(index);
    },

    canEdit(index) {
        if (this.isStreaming) return false;
        if (this.messages[index]?.attachment) return false;

        for (let i = index + 1; i < this.messages.length; i++) {
            const next = this.messages[i];
            if (next.role !== 'assistant') continue;
            const hasPending = (next.pending_actions || []).some((a) => a.status === 'pending');
            if (hasPending) return false;
            break;
        }
        return true;
    },

    startEdit(msg, index) {
        if (!this.canEdit(index)) return;
        this.messages.forEach((m) => {
            if (m.role === 'user' && m.editing) {
                m.editing = false;
                m.editText = '';
            }
        });
        msg.editText = msg.content;
        msg.editing = true;
        // Focus/caret/autosize live on the textarea's own x-init (see
        // _transcript.blade.php): doing it from here raced the teardown of the
        // hover action row the edit click came from, which blurred it back out.
    },

    cancelEdit(msg) {
        msg.editing = false;
        msg.editText = '';
    },

    async saveEdit(msg, index) {
        if (this.isStreaming) return;
        // Same guard as regenerateMessage() and retryTurn() (issue #499): sendMessage()
        // below is a no-op while rate-limited, so running the supersede-then-splice
        // sequence first would permanently delete this turn server-side (superseded_at
        // stamped, never undone) with nothing sent to replace it. Bail before the
        // supersede call, not just before the splice: unlike a local-only splice, the
        // server-side supersede is not recoverable by a later reload.
        if (this.rateLimit) return;

        const newText = (msg.editText || '').trim();
        if (!newText || newText.length > 5000) return;

        if (!(await this.supersedeServerTurns(msg))) return;

        this.messages.splice(index);

        this.input = newText;
        this.localEditor()?.setText(newText);
        this.$nextTick(() => this.sendMessage());
    },

    // Optimistic local supersede when the user sends a new message. The server
    // confirms via .pending_actions_superseded; both paths converge on the same
    // visual state so a single broadcast loss doesn't leave stale "pending" CTAs.
    markPendingActionsSuperseded(idFilter = null) {
        for (const msg of this.messages) {
            if (msg.role !== 'assistant' || !Array.isArray(msg.pending_actions)) continue;
            for (const action of msg.pending_actions) {
                if (action.status !== 'pending') continue;
                if (idFilter && !idFilter.has(action.pending_action_id)) continue;
                this.settleLocally(action, 'superseded');
            }
        }
    },

    // The transcript renders batch cards with per-item Created/Skipped chips.
    // applyProposalResolution() (the docked card's resolution bridge) writes
    // action.itemResults; the _proposal-card partial reads them through this
    // getter in both its compact-while-pending and full resolved modes.
    itemResult(action, index) {
        return (action.itemResults && action.itemResults[index]) || null;
    },

    // The server sends both forms of one plural key; the locale's rule picks, as trans_choice would.
    plural(forms, count) {
        const one = new Intl.PluralRules(document.documentElement.lang || undefined).select(count) === 'one';

        return (one ? forms.one : forms.other).replace(':count', () => String(count));
    },

    outcomeIcon(key) {
        return this.proposalTexts.outcomes[key]?.icon ?? '';
    },

    outcomeLabel(key) {
        return this.proposalTexts.outcomes[key]?.label ?? '';
    },

    fieldValue(fields, label, code = null) {
        const labels = Array.isArray(label) ? label : [label];
        const field = (Array.isArray(fields) ? fields : []).find((f) => (code && f.code === code) || labels.includes(f.label));
        return field ? String(field.new ?? field.value ?? '') : '';
    },

    batchItems(action) {
        return Array.isArray(action?.display?.items) ? action.display.items : [];
    },

    isSkipped(action, index) {
        return action.itemResults?.[index]?.status === 'skipped';
    },

    // Records a decided step wrote. A batch approved in one go reports no
    // per-row results, so only a row reported skipped is subtracted.
    writtenCount(action) {
        const items = this.batchItems(action);
        return items.length === 0 ? 1 : items.filter((_, i) => !this.isSkipped(action, i)).length;
    },

    // A transition only the browser sees (a lapse, a newer message): the server
    // broadcasts nothing for it, so the outcome comes from the enum's table and a
    // plan with nothing approved re-reads as the one outcome its steps share.
    settleLocally(action, status) {
        action.status = status;
        action.outcome = this.proposalTexts.localOutcomes[status] ?? null;

        const group = this.messages
            .flatMap((m) => this.proposalGroups(m))
            .find((g) => g.actions.some((a) => a.pending_action_id === action.pending_action_id));

        if (!group || this.receiptApplied(group)) return;

        const outcomes = group.actions.map((a) => a.outcome).filter(Boolean);
        const settled = this.proposalTexts.settleOrder.find((o) => outcomes.includes(o));

        for (const step of group.actions) {
            if (step.outcome) step.outcome = settled;
        }
    },

    isExcluded(excluded, field) {
        return !!field?.code && Array.isArray(excluded) && excluded.includes(field.code);
    },

    // "ICP left out": the fields the user unchecked, named the way the card showed them.
    leftOutNote(excluded, fields) {
        const labels = (Array.isArray(fields) ? fields : []).filter((f) => this.isExcluded(excluded, f)).map((f) => f.label);
        if (labels.length === 0) return '';

        return this.proposalTexts.leftOut.replace(':items', () => this.listFormat(labels));
    },

    listFormat(items) {
        return new Intl.ListFormat(document.documentElement.lang || undefined, { style: 'long', type: 'conjunction' }).format(items);
    },

    // Folds the server's receipt facts for a plan into the actions on screen,
    // keeping the record a row already resolved.
    applyReceipts(receipts) {
        for (const [id, receipt] of Object.entries(receipts || {})) {
            const action = this.findPendingAction(id);
            if (!action) continue;

            const { itemResults, ...facts } = receipt;
            Object.assign(action, facts);

            if (Object.keys(itemResults || {}).length > 0) {
                action.itemResults = {
                    ...action.itemResults,
                    ...Object.fromEntries(Object.entries(itemResults).map(([index, result]) => [
                        index,
                        { record: null, ...(action.itemResults?.[index] ?? {}), ...result },
                    ])),
                };
            }
        }
    },

    receiptApplied(group) {
        return group.actions.some((a) => a.status === 'approved');
    },

    receiptSettled(group) {
        return !this.receiptApplied(group) && group.actions.every((a) => a.status !== 'pending');
    },

    // A plan says once what happened to its steps; a single step says it on its own line.
    receiptHead(group) {
        if (group.actions.length < 2) return '';

        if (!this.receiptApplied(group)) {
            if (!this.receiptSettled(group)) return '';

            const records = group.actions.reduce((sum, a) => sum + Math.max(1, this.batchItems(a).length), 0);

            return [this.outcomeVerb(this.settledOutcome(group)), this.plural(this.proposalTexts.changes, records), this.relativeWhen(this.lastResolvedAt(group.actions))].join(' · ');
        }

        const approved = group.actions.filter((a) => a.status === 'approved');
        const written = approved.reduce((sum, a) => sum + this.writtenCount(a), 0);

        return this.plural(this.proposalTexts.head, written).replace(':when', () => this.relativeWhen(this.lastResolvedAt(approved)));
    },

    waitingNote(group) {
        const waiting = group.actions.filter((a) => a.status === 'pending' && !this.hasItemResults(a)).length;

        return waiting > 0 ? this.plural(this.proposalTexts.waiting, waiting) : '';
    },

    lastResolvedAt(actions) {
        return actions.map((a) => a.resolved_at).filter(Boolean).sort().at(-1);
    },

    // The time a one-step receipt ends its line with; a plan's head carries it instead.
    lineWhen(group, action) {
        return group.actions.length > 1 ? '' : this.relativeWhen(action.resolved_at);
    },

    outcomeVerb(key) {
        return this.proposalTexts.outcomes[key]?.verb ?? '';
    },

    relativeWhen(iso) {
        const seconds = iso ? Math.round((Date.parse(iso) - Date.now()) / 1000) : 0;
        if (!iso || Number.isNaN(seconds) || seconds > -60) return this.proposalTexts.justNow;

        const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
        const [unit, size] = units.find(([, length]) => -seconds >= length);
        const locale = document.documentElement.lang || undefined;

        return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(Math.round(seconds / size), unit);
    },

    // The outcome of a wholly undone proposal: the server gives every step of
    // it the same one.
    settledOutcome(group) {
        return group.actions.map((a) => a.outcome).find(Boolean) ?? null;
    },

    latestDecidedGroupKey() {
        for (let i = this.messages.length - 1; i >= 0; i--) {
            const groups = this.proposalGroups(this.messages[i]);

            for (let j = groups.length - 1; j >= 0; j--) {
                if (groups[j].actions.every((a) => a.status !== 'pending')) return groups[j].key;
            }
        }

        return null;
    },

    canProposeAgain(group) {
        return this.receiptSettled(group)
            && !!this.proposalTexts.outcomes[this.settledOutcome(group)]?.again
            && !this.hasPendingProposal
            && !this.isStreaming
            && this.latestDecidedGroupKey() === group.key;
    },

    proposeAgain(group) {
        const summary = group.actions.map((a) => a.display?.summary).filter(Boolean).join('; ');
        this.sendNextStep({ prompt: this.proposalTexts.proposeAgainPrompt.replace(':summary', () => summary) });
    },

    // Normalized receipt line data (outcome, verb, chip, label, meta) so the template
    // carries no per-outcome branching.
    receiptLines(action, group = null) {
        if (action.status === 'pending') return [];
        const inPlan = !!group && group.actions.length > 1;
        const items = this.batchItems(action);

        return [action.status === 'approved' && items.length > 0 ? this.batchLine(action, items) : this.stepLine(action, items, inPlan, inPlan && this.receiptSettled(group))];
    },

    recordName(action) {
        const target = this.proposalTexts.receipts[action.entity_type]?.target;

        return (target ? this.fieldValue(action.display?.fields, target) : '') || this.proposalRecordLabel(action) || '';
    },

    // One step, written or undone. A plan undone as a whole says its outcome once in the head, so its lines name only what each step held.
    stepLine(action, items, inPlan, headSaysOutcome) {
        const applied = action.status === 'approved';
        const outcome = applied ? 'applied' : (action.outcome ?? this.proposalTexts.localOutcomes[action.status] ?? 'discarded');
        const receipt = this.proposalTexts.receipts[action.entity_type] ?? {};
        const fields = Array.isArray(action.display?.fields) ? action.display.fields : [];
        const name = this.recordName(action);
        const type = this.recordType(action);
        const deleted = action.operation === 'delete';
        const url = applied && !deleted ? action.record?.url : null;
        const asChip = items.length === 0 && !!name && !!window.ChatModules.recordChipIcon(type) && (!applied || deleted || !!url);
        const summary = action.display?.summary ?? '';
        let label = '';

        if (items.length > 0) {
            const noun = receipt.plural ? this.plural(receipt.plural, items.length) : '';
            label = noun ? `${items.length} ${noun}` : summary;
        } else if (name && !asChip) {
            label = applied && !deleted ? name : [receipt.noun, name].filter(Boolean).join(' ');
        } else if (!name) {
            label = applied && deleted && action.entity_type === 'sample_data' && receipt.noun ? receipt.noun : summary;
        }

        const kept = applied ? fields.filter((f) => !this.isExcluded(action.excluded, f)) : fields;
        const sharedChange = items.length > 0 && action.operation === 'update' ? this.changeSummary(this.sharedDetailFields(action).map((entry) => entry.field), action) : '';
        const inline = inPlan ? '' : this.inlineValue(action);
        const metaFor = (compact) => [
            items.length > 0 ? sharedChange || this.namesMeta(items.map((item) => this.itemName(item, action))) : '',
            items.length === 0 && receipt.target ? this.fieldValue(fields, receipt.titleLabels, receipt.titleKey) : '',
            items.length === 0 && action.operation === 'update' ? this.changeSummary(this.detailFields(kept, action), action, compact) : '',
            inline,
            applied ? this.leftOutNote(action.excluded, fields) : '',
            !applied && deleted && (name || items.length > 0) ? this.proposalTexts.deletion : '',
            applied ? '' : (action.display?.confirm ?? ''),
        ].filter(Boolean).join(' · ');

        return {
            key: `${action.pending_action_id}:step`,
            outcome,
            muted: !applied,
            expandable: !inline && this.hasDetails(action),
            verb: applied ? (action.display?.done ?? receipt.verbs?.[action.operation] ?? '') : (headSaysOutcome ? '' : this.outcomeVerb(outcome)),
            fixed: items.length > 0,
            chip: asChip ? { label: name, url, type } : null,
            label,
            meta: metaFor(false),
            metaCompact: metaFor(true),
        };
    },

    batchLine(action, items) {
        const receipt = this.proposalTexts.receipts[action.entity_type] ?? {};
        const moved = action.operation === 'update' && !!action.moved_to;
        const done = items.filter((_, index) => !this.isSkipped(action, index));
        const names = done.map((item) => this.itemName(item, action));
        const leftOutNames = items.filter((_, index) => this.isSkipped(action, index)).map((item) => this.itemName(item, action));
        const forms = moved ? receipt.moved : (receipt.batch?.[action.operation] ?? { one: ':count', other: ':count' });
        const label = (leftOutNames.length > 0
            ? forms.other.replace(':count', () => this.proposalTexts.partOf.replace(':done', done.length).replace(':total', items.length))
            : this.plural(forms, done.length)).replace(':value', () => action.moved_to);

        const groups = new Map();
        done.forEach((item) => {
            const group = (item.fields || []).find((f) => f.group)?.group;
            if (group) groups.set(group, (groups.get(group) ?? 0) + 1);
        });

        const groupNames = groups.size === 1 && [...groups.values()][0] === done.length
            ? this.proposalTexts.groupCount.replace(':count', () => this.namesMeta(names)).replace(':group', () => [...groups.keys()][0])
            : [...groups].map(([group, count]) => this.proposalTexts.groupCount.replace(':count', count).replace(':group', () => group)).join(', ');
        const sharedChange = action.operation === 'update' ? this.changeSummary(this.sharedDetailFields(action).map((entry) => entry.field), action) : '';
        const summary = moved ? (action.moved_total ?? '') : (groupNames || sharedChange);
        // Changes that share one command, such as two stopped enrollments, say it instead of counting updates.
        const [command = '', ...others] = new Set(done.map((item) => item.done ?? ''));
        const verb = leftOutNames.length === 0 && others.length === 0 ? command : '';

        return {
            key: `${action.pending_action_id}:step`,
            outcome: 'applied',
            muted: false,
            expandable: this.hasDetails(action),
            verb,
            fixed: !verb,
            chip: null,
            label: verb ? this.namesMeta(names) : label,
            // A left-out row is named first, so truncation never leaves it reading as written; a move, a group or a shared change still follows.
            meta: [
                leftOutNames.length > 0 ? this.proposalTexts.leftOutRecords.replace(':items', () => this.namesMeta(leftOutNames)) : '',
                summary || (moved || verb || leftOutNames.length > 0 ? '' : this.namesMeta(names)),
            ].filter(Boolean).join(' · '),
        };
    },


    namesMeta(names) {
        return this.truncateList(names.filter(Boolean), 2).join(', ');
    },

    // A list longer than max keeps its first two and says how many more, so the line never wraps.
    truncateList(items, max) {
        return items.length <= max ? items : [...items.slice(0, 2), this.proposalTexts.more.replace(':count', items.length - 2)];
    },

    // "Priority → High" for one change; the field names for several.
    // Compact drops the old value, for a phone where the line would otherwise truncate the new one away.
    changeSummary(fields, action, compact = false) {
        const changed = (fields || []).filter((f) => f.label && !f.group);
        if (changed.length === 0) return '';

        if (changed.length === 1) {
            const field = changed[0];
            const value = this.fieldValues(field, action).join(', ');
            if (value === '') return this.proposalTexts.cleared.replace(':field', () => field.label);

            const old = this.oldValue(field, action);

            return [field.label, old && (compact ? '→' : `${old} →`), value].filter(Boolean).join(' ');
        }

        const labels = changed.map((f) => f.label);

        return labels.length > 3 ? this.truncateList(labels, 3).join(', ') : this.listFormat(labels);
    },

    // A value that named a record an earlier plan step would create reads as that record's name once it exists.
    // Only a step of the same plan counts, so a record whose own name ends in "(step 2)" keeps it.
    displayValue(value, action) {
        const text = String(value ?? '');
        const steps = this.planStepCount(action);
        if (steps === 0 || !text || !this.proposalTexts.planLabel) return text;

        return text.split(', ').map((part) => {
            const match = planLabelMatch(this.proposalTexts.planLabel, part);

            return match && Number(match.groups.step) <= steps ? match.groups.name : part;
        }).join(', ');
    },

    planStepCount(action) {
        if (!action?.turn_id) return 0;

        const actions = this.messages.find((m) => m.pending_actions?.includes(action))?.pending_actions ?? [];

        return actions.filter((a) => a.turn_id === action.turn_id).length;
    },

    // The rows an opened receipt shows: what the line does not already say, and never an empty or "(none)" value
    // except on an update, where "(none)" means a value was cleared.
    detailFields(fields, action, name = null) {
        const titleLabels = this.proposalTexts.receipts[action.entity_type]?.titleLabels ?? [];
        const recordName = name ?? this.recordName(action);
        const isUpdate = action.operation === 'update';

        return (Array.isArray(fields) ? fields : []).filter((field) => {
            if (titleLabels.includes(field.label) && !(isUpdate && this.oldValue(field, action))) return false;
            if (!field.code && !this.oldValue(field, action) && String(field.value ?? '') === recordName) return false;

            return this.fieldValues(field, action).length > 0 || (isUpdate && !!this.oldValue(field, action));
        });
    },

    // Inline one short built-in value on a single-record create; attribute values stay
    // behind the chevron because a bare date or amount needs its label.
    inlineValue(action) {
        if (action.operation !== 'create' || this.batchItems(action).length > 0) return '';

        const rows = this.detailFields(action.display?.fields, action);
        if (rows.length !== 1 || rows[0].code || rows[0].type === 'link' || this.isExcluded(action.excluded, rows[0])) return '';

        const text = this.fieldValues(rows[0], action).join(', ');

        return text.length > 0 && text.length <= 40 && !text.includes('\n') ? text : '';
    },

    // Shared rows opened above a batch, minus the stage a move already names on its line.
    shownSharedFields(action) {
        return this.sharedDetailFields(action)
            .map((entry) => entry.field)
            .filter((field) => (this.oldValue(field, action) || this.fieldValues(field, action).length > 0) && !(action.moved_to && this.fieldValues(field, action).join(', ') === action.moved_to));
    },

    hasDetails(action) {
        const items = this.batchItems(action);

        if (items.length > 0) {
            const ownRows = items.some((item) => this.itemDetailFields(item, action).length > 0);
            const links = items.some((_, index) => this.itemResult(action, index)?.record?.url);
            const skipped = items.some((_, index) => this.isSkipped(action, index));

            return ownRows || links || skipped || this.shownSharedFields(action).length > 0 || items.length > 2;
        }

        const rows = this.detailFields(action.display?.fields, action);

        return action.operation === 'update' ? rows.length > 1 : rows.length > 0;
    },

    // Like the pending card: on a create an icon stands in for its label when no other value
    // shown beside it draws the same icon. A row the server marks keeps_label always keeps it.
    showsFieldLabel(field, action, item = null) {
        if (field.icon && action.operation !== 'update') return false;
        if (action.operation === 'update' || field.keeps_label || !window.ATTRIBUTE_ICONS?.[field.attribute_icon]) return true;

        return this.labelArea(action, item).filter((f) => f.attribute_icon === field.attribute_icon).length > 1;
    },

    // What a reader sees beside a row: a step's rows, or a batch's shared rows with the record's own (every record's, for a shared row).
    labelArea(action, item) {
        const items = this.batchItems(action);
        if (items.length === 0) return this.detailFields(action.display?.fields, action);

        return [...this.shownSharedFields(action), ...(item ? [item] : items).flatMap((other) => this.itemDetailFields(other, action))];
    },

    // The pending card's rule: plain text over 48 characters or across lines gets its own row, clamped.
    isLongValue(field) {
        if (['steps', 'block'].includes(field.type)) return true;

        const text = String(field.new ?? field.value ?? '');
        const hasValues = Array.isArray(field.values) && field.values.length > 0;

        return !hasValues && !['boolean', 'link', 'badges'].includes(field.type) && !this.isBlank(text) && ([...text].length > 48 || text.includes('\n'));
    },

    // Two lines, or three when the text has paragraphs: a greeting alone says nothing about the message.
    clampClass(text) {
        return text.includes('\n') ? 'line-clamp-3' : 'line-clamp-2';
    },

    // Apart, so a clamp counts lines of text and never ends on the blank line between two paragraphs.
    paragraphs(text) {
        return text.split(/\n{2,}/);
    },

    fieldValues(field, action) {
        if (Array.isArray(field.values) && field.values.length > 0) return field.values.map((value) => this.displayValue(value, action));

        return this.isBlank(field.new ?? field.value) ? [] : [this.displayValue(field.new ?? field.value, action)];
    },

    oldValue(field, action) {
        return this.isBlank(field.old) ? '' : this.displayValue(field.old, action);
    },

    // A relation row says "(none)" for no record, which reads as a value nobody set.
    isBlank(value) {
        return value === null || value === undefined || ['', this.proposalTexts.none, '(none)'].includes(String(value));
    },

    // Whether any item of a batch has been decided. Read by the card's
    // compact-while-pending branch and by its exact complement, the
    // still-undecided-step branch; they must stay complements or a pending step
    // renders both or neither, which is how "0 of 0 resolved" reached a card
    // nobody had answered.
    hasItemResults(action) {
        return Object.keys(action?.itemResults || {}).length > 0;
    },

    // Past-tense verb for a resolved item's outcome, by entity then operation.
    itemVerb(action) {
        return this.proposalTexts.receipts[action?.entity_type]?.verbs?.[action?.operation] ?? '';
    },

    // The type a proposal's glyph and chip draw: a saved view's display names its layout.
    recordType(action, item = null) {
        return item?.record_type ?? action?.display?.record_type ?? action?.entity_type;
    },

    // Keep resolved proposal identity aligned with the record pills used in
    // assistant replies and read-result blocks. Approved records carry their
    // resolved label. Rejected and expired proposals fall back to the quoted
    // title stored in the display summary.
    proposalRecordLabel(action) {
        const resolvedLabel = action?.record?.label;
        if (typeof resolvedLabel === 'string' && resolvedLabel !== '') return resolvedLabel;

        return action?.display?.name || this.proposalTitleValue(action?.entity_type, action?.display?.fields);
    },

    // Batch items whose results open the same page (every attribute on one record
    // type opens that type's settings) share one link under the batch.
    sharedRecordLinks(action) {
        const byUrl = new Map();

        (action.display?.items || []).forEach((item, index) => {
            const url = this.itemResult(action, index)?.record?.url;
            if (!url) return;

            const entry = byUrl.get(url) ?? { url, count: 0, group: (item.fields || []).find((f) => f.group)?.group ?? '' };
            entry.count++;
            byUrl.set(url, entry);
        });

        return [...byUrl.values()].filter((entry) => entry.count > 1 && entry.group).map((entry) => ({
            url: entry.url,
            label: this.proposalTexts.sharedLink.replace(':group', () => entry.group),
        }));
    },

    hasSharedRecordLink(action, index) {
        const url = this.itemResult(action, index)?.record?.url;

        return !!url && this.sharedRecordLinks(action).some((link) => link.url === url);
    },

    // Like the pending card: a value every record of a batch shares is said once above the records.
    // A batch update that sets one new value over different old ones shares the new value only.
    sharedDetailFields(action) {
        const cached = sharedFieldsCache.get(action);
        if (cached?.display === action.display && cached.itemResults === action.itemResults) return cached.shared;

        const items = this.batchItems(action);
        if (!['create', 'update'].includes(action.operation) || items.length < 2) return [];

        const shownAs = (field) => JSON.stringify([field.old ?? null, field.new ?? field.value ?? null, field.values ?? null]);
        const rows = items.map((item) => this.detailFields(item.fields, action, this.itemName(item, action)));
        const excludedAnywhere = (field) => items.some((item, index) => this.isExcluded(this.itemResult(action, index)?.excluded, field));
        const shared = [];

        for (const candidate of rows[0]) {
            if (candidate.group || excludedAnywhere(candidate)) continue;

            const matches = (test) => rows.every((fields) => fields.some((field) => fieldKey(field) === fieldKey(candidate) && test(field)));
            const newValue = String(candidate.new ?? '');

            if (matches((field) => shownAs(field) === shownAs(candidate))) {
                shared.push({ field: candidate, newOnly: false });
            } else if (action.operation === 'update' && matches((field) => String(field.new ?? '') === newValue && (newValue !== '' || !!this.oldValue(field, action)))) {
                const { old, ...rest } = candidate;
                shared.push({ field: rest, newOnly: true });
            }
        }

        sharedFieldsCache.set(action, { display: action.display, itemResults: action.itemResults, shared });

        return shared;
    },

    // One record's own rows under its name: what the batch does not already say above it.
    itemDetailFields(item, action) {
        const shared = new Map(this.sharedDetailFields(action).map((entry) => [fieldKey(entry.field), entry.newOnly]));
        const groups = new Set(this.batchItems(action).map((other) => (other.fields || []).find((f) => f.group)?.group));

        return this.detailFields(item.fields, action, this.itemName(item, action))
            .filter((field) => !(shared.has(fieldKey(field)) && !shared.get(fieldKey(field))))
            .filter((field) => !(field.group && groups.size === 1))
            .map((field) => { const { new: _new, values: _values, ...rest } = field; return shared.get(fieldKey(field)) ? rest : field; })
            .filter((field) => this.oldValue(field, action) !== '' || this.fieldValues(field, action).length > 0);
    },

    // A batch item's display title holds the operation ("Create Task"), so the
    // record name is the value of its title row.
    itemName(item, action) {
        return item?.name || this.proposalTitleValue(action?.entity_type, item?.fields) || item?.summary || '';
    },

    proposalTitleValue(entityType, fields) {
        const receipt = this.proposalTexts.receipts[entityType] ?? {};
        return this.fieldValue(fields, receipt.titleLabels ?? [], receipt.titleKey);
    },

    // Proposals from one assistant turn are ONE decision, so the transcript shows
    // them as one card in the order they run. A proposal without a turn (anything
    // written before plans existed) stands alone, which is also the single-write
    // case.
    proposalGroups(msg) {
        const actions = (msg && msg.pending_actions) || [];
        const groups = [];
        const byTurn = new Map();

        for (const action of actions) {
            const turn = action.turn_id || null;

            if (!turn) {
                groups.push({ key: action.pending_action_id, turnId: null, actions: [action] });
                continue;
            }

            if (!byTurn.has(turn)) {
                const group = { key: turn, turnId: turn, actions: [] };
                byTurn.set(turn, group);
                groups.push(group);
            }

            byTurn.get(turn).actions.push(action);
        }

        return groups;
    },

    // Follows streaming only while the reader is pinned near the bottom, and never
    // in an anchored turn, whose reply grows into the reserve. force lands a conversation.
    scrollToBottom(force = false) {
        if (this.anchorKey) return;
        if (!force && !this.pinnedToBottom) return;

        this.$nextTick(() => {
            const el = this.$refs.messages;
            if (el) el.scrollTop = el.scrollHeight;
            this.pinnedToBottom = true;
        });
    },

    // Travelling back to the newest message on the user's own click, animated:
    // this is the one scroll they asked for as a movement, so it reads as one
    // instead of teleporting them past everything they had scrolled through.
    jumpToLatest() {
        const el = this.$refs.messages;
        if (!el) return;

        // Jumping past an anchored reply that outgrew the viewport asks to follow
        // it; with the reserve already spent, dropping the anchor shrinks nothing.
        if (this.anchorKey && this.$refs.anchorReserve?.offsetHeight === 0) this.clearAnchor();

        this.animateScrollTo(el.scrollHeight);
    },

    animateScrollTo(top, { anchored = false } = {}) {
        const el = this.$refs.messages;
        if (!el) return;

        this._anchorScrollTarget = anchored ? top : null;

        // Pin up front and hold it for the length of the animation. A smooth
        // scroll fires scroll events the whole way, and re-deriving the pin
        // from those would drop it mid-flight and flash the jump button on.
        this.pinnedToBottom = true;
        this.scrollAnimating = true;

        el.scrollTo({
            top,
            behavior: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        });

        clearTimeout(this._scrollAnimationTimer);
        this._scrollAnimationTimer = setTimeout(() => {
            if (this.destroyed) return;
            this.scrollAnimating = false;
            if (this._anchorScrollTarget !== null) {
                const landed = Math.abs(el.scrollTop - this._anchorScrollTarget) <= 1;
                this._anchorRestTop = landed ? this._anchorScrollTarget : null;
                this._anchorScrollTarget = null;
            }
            // A wheel/trackpad gesture cancels a smooth scroll mid-flight, so
            // re-derive rather than assume we landed where we aimed.
            this.trackScrollPosition();
        }, 700);
    },

    // A turn's first row sits at the top and a spacer reserves the viewport below it,
    // so the reply and its late blocks grow into the reserve without moving anything.
    anchorTo(msg) {
        if (!msg?.clientKey) return;

        this.anchorKey = msg.clientKey;
        this._anchorScrollPending = true;
        this._anchorOnTail = null;

        // Edit, regenerate and next-step sends render the row a tick later, so the
        // first sync that finds it scrolls: this frame's, or the observer's.
        requestAnimationFrame(() => {
            if (!this.destroyed) this.syncAnchorReserve();
        });
    },

    clearAnchor() {
        this.anchorKey = null;
        this._anchorScrollPending = false;
        this._anchorScrollTarget = null;
        this._anchorRestTop = null;
        this._anchorOnTail = null;
        this.setAnchorReserve(0);
    },

    anchorElement() {
        if (!this.anchorKey) return null;

        return this.$refs.messages?.querySelector(`[data-client-key="${CSS.escape(this.anchorKey)}"]`) ?? null;
    },

    anchorScrollTop(el) {
        const scroller = this.$refs.messages;
        const rect = el.getBoundingClientRect();
        // A reply is read from its start. Deciding from a growing reply's live height
        // would scroll after its tail on every delta.
        this._anchorOnTail ??= rect.height > ANCHOR_TALL_ROW_PX
            && this.messages.find((m) => m.clientKey === this.anchorKey)?.role === 'user';
        const edge = this._anchorOnTail ? rect.bottom - ANCHOR_TALL_ROW_TAIL_PX : rect.top;

        const offset = edge - scroller.getBoundingClientRect().top + scroller.scrollTop;

        return Math.max(0, Math.round(offset - ANCHOR_GAP_PX));
    },

    // Sizes the reserve so the transcript scrolls no further than the anchor. Measured
    // against scrollHeight, not summed from padding, so the side panel holds too.
    syncAnchorReserve() {
        const scroller = this.$refs.messages;
        const reserve = this.$refs.anchorReserve;
        if (!scroller || !reserve || scroller.clientHeight === 0) return;

        const el = this.anchorElement();
        if (!el) {
            this.releaseVanishedAnchor(scroller, reserve);

            return;
        }

        const target = this.anchorScrollTop(el);
        const maxScrollTop = scroller.scrollHeight - scroller.clientHeight;
        const atRest = this._anchorRestTop !== null && Math.abs(scroller.scrollTop - this._anchorRestTop) <= 1;
        // Content that shrank under a reader sitting at the anchor already had
        // its scrollTop clamped by layout; growing the reserve back cannot undo that.
        const clamped = scroller.scrollTop < target - 1 && scroller.scrollTop >= maxScrollTop - 1;

        this.setAnchorReserve(Math.max(0, reserve.offsetHeight + target - maxScrollTop));

        if (this._anchorScrollPending || (this._anchorScrollTarget !== null && this._anchorScrollTarget !== target)) {
            this._anchorScrollPending = false;
            this.animateScrollTo(target, { anchored: true });

            return;
        }

        if (atRest || clamped) {
            scroller.scrollTop = target;
            this._anchorRestTop = target;
        }

        // A reply outgrowing the viewport fires no scroll event, yet the jump
        // button has to appear for the content now below the fold.
        this.trackScrollPosition();
    },

    // Regenerate, retry and edit splice the anchored row out and send it again a tick
    // later, so a reader resting on it is held there instead of losing the reserve.
    releaseVanishedAnchor(scroller, reserve) {
        if (this._anchorScrollPending) return;

        if (this._anchorRestTop === null) {
            this.clearAnchor();

            return;
        }

        const maxScrollTop = scroller.scrollHeight - scroller.clientHeight;
        this.setAnchorReserve(Math.max(0, reserve.offsetHeight + this._anchorRestTop - maxScrollTop));
        scroller.scrollTop = this._anchorRestTop;
    },

    setAnchorReserve(px) {
        const reserve = this.$refs.anchorReserve;
        if (reserve) reserve.style.height = `${Math.round(px)}px`;
    },

    // Runs before paint, so no frame shows a stale reserve. The reserve sits outside
    // both observed boxes, so writing it cannot re-trigger the observer.
    initAnchorObserver() {
        this.teardownAnchorObserver();
        if (typeof ResizeObserver === 'undefined') return;

        this._anchorObserver = new ResizeObserver((entries) => {
            const isKeyboardOpening = document.documentElement.hasAttribute('data-typing')
                && entries.some(({ target }) => target === this.$refs.messages);
            const wasAtEnd = this.pinnedToBottom && !this.isStreaming;

            if (this.anchorKey) this.syncAnchorReserve();
            if (isKeyboardOpening && wasAtEnd) this.keepEndInView();
        });

        [this.$refs.messages, this.$refs.messageColumn]
            .filter(Boolean)
            .forEach((el) => this._anchorObserver.observe(el));
    },

    // The keyboard takes half the transcript, and the reply being answered sits at its end.
    keepEndInView() {
        if (this.anchorKey && this.$refs.anchorReserve?.offsetHeight === 0) this.clearAnchor();

        this.scrollToBottom(true);
    },

    teardownAnchorObserver() {
        this._anchorObserver?.disconnect();
        this._anchorObserver = null;
    },

    trackScrollPosition() {
        if (this.scrollAnimating) return;

        const el = this.$refs.messages;
        if (!el) return;
        // An anchored turn never follows, so any content below the fold needs the jump button.
        const slack = this.anchorKey ? 2 : 80;
        this.pinnedToBottom = el.scrollHeight - el.scrollTop - el.clientHeight < slack;

        // Content shrinking under the reader clamps scrollTop to the new bottom; that is
        // layout moving, not the reader scrolling away from the anchor.
        const bottom = el.scrollHeight - el.clientHeight;
        const clampedByLayout = el.scrollTop < this._anchorRestTop && el.scrollTop >= bottom - 1;
        if (this._anchorRestTop !== null && Math.abs(el.scrollTop - this._anchorRestTop) > 1 && !clampedByLayout) {
            this._anchorRestTop = null;
        }
    },

    // Cmd+O and Cmd+F work anywhere on the full-page chat, bound on the window by
    // chat-interface.blade.php. Cmd+K and Cmd+J stay Filament's and the side panel's.
    onChatPageKeydown(e) {
        if (e.defaultPrevented || !(e.metaKey || e.ctrlKey) || e.shiftKey || e.altKey) return;

        const key = e.key.toLowerCase();
        if (key !== 'o' && key !== 'f') return;
        if (!this.ownsPageShortcut(e.target)) return;

        if (key === 'o') {
            e.preventDefault();
            this.switcherOpen ? this.closeSwitcher() : this.openSwitcher();
            return;
        }

        if (this.searchOpen) {
            e.preventDefault();
            this.closeMessageSearch();
            return;
        }

        // A chat with nothing to search yet leaves Cmd+F to the browser's own find.
        if (!this.canOpenMessageSearch()) return;

        e.preventDefault();
        this.openMessageSearch();
    },

    // Another dialog, menu or modal, or the side panel's own chat, keeps the key.
    ownsPageShortcut(target) {
        if (this.$root.contains(target)) return true;
        if (document.querySelector('.fi-modal-open')) return false;

        return !target?.closest?.('[role=dialog], [role=menu], [role=listbox], .fi-modal, [data-chat-side-panel]');
    },

    // The rest of the keyboard layer is bound on the chat root, so it only sees keys
    // pressed inside this chat instance.
    onChatRootKeydown(e) {
        // The side panel renders its own chatInterface instance on every page
        // (including this one); the switcher is a full-page-only feature, and
        // the side panel already has its own history dropdown.
        if (this.context !== 'conversation') return;

        if (e.key === 'Escape') {
            if (!this.switcherOpen && !this.searchOpen && !this.searchJumping) {
                // Nothing overlay-like open: Escape stops an active generation
                // (the ChatGPT/Claude convention). Guarded to this full-page
                // context by the top of this handler, so the side panel keeps
                // its own Escape-closes-panel behaviour.
                if (this.isStreaming) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.cancelStream();
                }
                return;
            }
            e.preventDefault();
            // Stops the side panel's own window-level Escape handler from also
            // acting on this same keypress (it closes the panel/its dropdowns
            // when open): the two must not both react to one Esc.
            e.stopPropagation();
            if (this.searchJumping) {
                this.searchJumpCancelled = true;
                return;
            }
            this.switcherOpen ? this.closeSwitcher() : this.closeMessageSearch();
            return;
        }

        if (this.searchOpen) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.messageSearchMoveActive(1);
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.messageSearchMoveActive(-1);
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                this.openActiveMessageSearchResult();
            }
            return;
        }

        if (!this.switcherOpen) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            this.switcherMoveActive(1);
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            this.switcherMoveActive(-1);
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            this.switcherOpenActive();
        }
    },

    // ArrowUp-to-edit: wired from chat-editor.js's handleKeyDown (which only
    // calls this when the composer doc is empty) via the chat:editor-arrow-up
    // bridge event on the chatInterface root, see chat-interface.blade.php.
    // Reuses canEdit()/startEdit() so this behaves exactly like clicking the
    // edit pencil on the last user message (isStreaming and a pending-approval
    // block are already covered by canEdit()).
    maybeEditLastUserMessage() {
        const i = this.messages.findLastIndex((m) => m.role === 'user');
        if (i !== -1 && this.canEdit(i)) this.startEdit(this.messages[i], i);
    },

    filteredSwitcherItems() {
        const needle = this.switcherQuery.trim().toLowerCase();
        if (!needle) return this.switcherItems;
        return this.switcherItems.filter((item) => (item.title || '').toLowerCase().includes(needle));
    },

    openSwitcher() {
        if (this.switcherOpen) return;
        this.dismissMessageSearch();
        this.switcherOpen = true;
        this.switcherQuery = '';
        this.switcherActiveIndex = 0;
        this.$nextTick(() => this.$refs.switcherSearch?.focus());
        this.loadSwitcherConversations();
    },

    closeSwitcher() {
        if (!this.switcherOpen) return;
        this.switcherOpen = false;
        this.restoreInputFocus();
    },

    async loadSwitcherConversations() {
        this.switcherLoading = true;
        this.switcherError = false;
        try {
            const res = await fetch(this.conversationsUrl, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error('failed');
            this.switcherItems = (await res.json()).data ?? [];
        } catch (_) {
            this.switcherItems = [];
            this.switcherError = true;
        } finally {
            this.switcherLoading = false;
        }
    },

    switcherMoveActive(delta) {
        const items = this.filteredSwitcherItems();
        if (items.length === 0) return;
        this.switcherActiveIndex = (this.switcherActiveIndex + delta + items.length) % items.length;
    },

    switcherOpenActive() {
        const item = this.filteredSwitcherItems()[this.switcherActiveIndex];
        if (item) this.openSwitcherItem(item);
    },

    // Navigates via Alpine's SPA transition (the same mechanism a real
    // `wire:navigate` link click drives) rather than a hard `location.href`
    // assignment, so the existing cache-first switchConversation() instant
    // paint (installConversationSwitchWatch(), fired off the resulting
    // `livewire:navigate` event) applies here for free.
    openSwitcherItem(item) {
        this.closeSwitcher();
        if (!item?.id || !this.switcherConversationUrlTemplate) return;
        if (item.id === this.conversationId) return;
        const url = this.switcherConversationUrlTemplate.replace(CONVERSATION_ID_PLACEHOLDER, item.id);
        if (window.Alpine?.navigate) {
            window.Alpine.navigate(url);
        } else {
            window.location.href = url;
        }
    },

    // ---- In-conversation search (Cmd+F) -----------------------------------

    // A brand-new chat has no conversation to search yet. Checked before the
    // keydown handler calls preventDefault(), so Cmd+F falls through to the
    // browser's own find rather than being swallowed for nothing.
    canOpenMessageSearch() {
        return !!this.conversationId && !!this.messageSearchUrlTemplate;
    },

    openMessageSearch() {
        if (this.searchOpen) return;
        if (!this.canOpenMessageSearch()) return;

        this.switcherOpen = false;
        this.searchOpen = true;
        this.searchQuery = '';
        this.searchResults = [];
        this.searchActiveIndex = 0;
        this.searchError = false;
        this.searchUnreachable = false;
        this.searchStalled = false;
        this.focusMessageSearchInput();
    },

    // The overlay is toggled by x-show, so the input is display:none at the
    // moment the flag flips and .focus() on it would be a no-op. $nextTick puts
    // this after Alpine has applied the show, which is where every other focus
    // call in this component sits. Destroyed-guarded because callers reach here
    // after an await.
    focusMessageSearchInput() {
        this.$nextTick(() => {
            if (this.destroyed) return;
            this.$refs.messageSearchInput?.focus();
        });
    },

    closeMessageSearch() {
        if (!this.searchOpen) return;
        this.dismissMessageSearch();
        this.restoreInputFocus();
    },

    // Closes without touching focus, so opening the other overlay (or jumping
    // to a hit) does not fight it for the caret.
    dismissMessageSearch() {
        this.searchOpen = false;
        this.searchLoading = false;
        clearTimeout(this._searchDebounceTimer);
        // Invalidates any response still in flight: it must not repopulate the
        // list of a search the user has already dismissed.
        this._searchRequestToken++;
    },

    onMessageSearchInput() {
        this.searchActiveIndex = 0;
        this.searchUnreachable = false;
        this.searchStalled = false;
        clearTimeout(this._searchDebounceTimer);
        this._searchDebounceTimer = setTimeout(() => this.runMessageSearch(), SEARCH_DEBOUNCE_MS);
    },

    async runMessageSearch() {
        const query = this.searchQuery.trim();

        this.searchError = false;

        if (query.length < SEARCH_MIN_QUERY || !this.conversationId || !this.messageSearchUrlTemplate) {
            this.searchResults = [];
            this.searchLoading = false;
            return;
        }

        // Monotonic token, checked after every await: a slow response for an
        // earlier keystroke must never overwrite a newer one's results.
        const token = ++this._searchRequestToken;
        this.searchLoading = true;

        try {
            const url = this.messageSearchUrlTemplate.replace(CONVERSATION_ID_PLACEHOLDER, encodeURIComponent(this.conversationId))
                + '?q=' + encodeURIComponent(query);
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error('failed');
            const payload = await res.json();
            if (this.destroyed || token !== this._searchRequestToken) return;
            this.searchResults = Array.isArray(payload?.matches) ? payload.matches : [];
            this.searchActiveIndex = 0;
        } catch (_) {
            if (this.destroyed || token !== this._searchRequestToken) return;
            this.searchResults = [];
            this.searchError = true;
        } finally {
            if (!this.destroyed && token === this._searchRequestToken) {
                this.searchLoading = false;
            }
        }
    },

    // The one notice that outranks the result rows, or '' when there is none.
    // Both outcomes it covers are dead ends for the hit the user just picked,
    // so they share a slot rather than each growing another gate on every other
    // branch in the overlay.
    messageSearchNotice() {
        if (this.searchUnreachable) return this.messageSearchUnreachableText;
        if (this.searchStalled) return this.messageSearchStalledText;

        return '';
    },

    messageSearchMoveActive(delta) {
        const total = this.searchResults.length;
        if (total === 0) return;
        this.searchActiveIndex = (this.searchActiveIndex + delta + total) % total;
    },

    openActiveMessageSearchResult() {
        const match = this.searchResults[this.searchActiveIndex];
        if (match) this.jumpToMessage(match.message_id);
    },

    messageIndexById(messageId) {
        return this.messages.findIndex((m) => m.id === messageId);
    },

    // Resolves once no loadEarlier() is in flight. `loadingEarlier` is cleared
    // by chat-interface.blade.php's chat:messages-prepended handler, and only
    // AFTER that handler has restored the scroll position, so seeing it false
    // here means the prepend has fully settled. Returns false when it never
    // settles (a wedged request) or the component died mid-wait, which is the
    // signal for the caller to give up rather than spin.
    async settleEarlierLoad() {
        const deadline = Date.now() + LOAD_EARLIER_TIMEOUT_MS;

        while (this.loadingEarlier && Date.now() < deadline) {
            await new Promise((resolve) => setTimeout(resolve, LOAD_EARLIER_POLL_MS));
            if (this.destroyed) return false;
        }

        return !this.loadingEarlier;
    },

    // Walks earlier pages until `messageId` is in `this.messages`, then centres
    // and highlights it. Drives the SAME loadEarlier() path the top sentinel
    // uses rather than a parallel fetch, so paging stays single-sourced.
    //
    // Terminates on any of: the message is present; the server says there is no
    // more history; a page came back without growing the array (empty or
    // failed); MAX_SEARCH_JUMP_PAGES; a load that never settles; teardown.
    //
    // Every exit that leaves the user on this page reopens the overlay and puts
    // the caret back in its input. The overlay is hidden while the walk runs, so
    // the focused input is display:none'd and focus falls to <body>, which is
    // NOT inside the chat root: without re-focusing, the reopened dialog would
    // ignore Escape, the arrows and Enter, and a later Cmd+F would be dead too
    // (both measured before this was added).
    async jumpToMessage(messageId) {
        if (!messageId) return;

        this.dismissMessageSearch();
        // Parks focus on the composer (still inside the chat root) instead of
        // leaving it stranded on the now-hidden search input, whose display:none
        // drops focus to <body>, outside onChatRootKeydown's subtree, meaning
        // Escape could never reach the handler to cancel this same walk.
        this.restoreInputFocus();
        this.searchJumping = true;

        try {
            for (let page = 0; page < MAX_SEARCH_JUMP_PAGES; page++) {
                if (this.searchJumpCancelled) return;

                // First: let any load the top sentinel already started finish,
                // otherwise loadEarlier() below would no-op on its re-entry
                // guard and this loop would give up on its first pass.
                if (!(await this.settleEarlierLoad())) return this.abandonJump();
                if (this.messageIndexById(messageId) !== -1) break;
                if (!this.hasMoreMessages) break;

                const before = this.messages.length;
                this.loadEarlier();
                if (!(await this.settleEarlierLoad())) return this.abandonJump();
                if (this.messages.length === before) break;
            }
        } finally {
            this.searchJumping = false;
            this.searchJumpCancelled = false;
        }

        if (this.destroyed) return;

        if (this.messageIndexById(messageId) === -1) {
            // Drop the hit that led nowhere before reopening, otherwise the
            // notice sits above the very row it just said no longer exists and
            // invites a second futile click. Any other hits stay clickable, so
            // the active row is clamped back into the shortened list rather
            // than left pointing past its end.
            this.searchResults = this.searchResults.filter((match) => match.message_id !== messageId);
            this.searchActiveIndex = 0;
            this.searchUnreachable = true;
            this.searchOpen = true;
            this.focusMessageSearchInput();
            return;
        }

        this.revealMessage(messageId);
        this.restoreInputFocus();
    },

    // A history load that never settled (its 10s deadline elapsed). Without
    // this the banner just disappeared and the user was told nothing at all.
    abandonJump() {
        if (this.destroyed) return;
        this.searchStalled = true;
        this.searchOpen = true;
        this.focusMessageSearchInput();
    },

    revealMessage(messageId) {
        this.highlightedMessageId = messageId;
        clearTimeout(this._highlightTimer);

        // A macrotask, not $nextTick: the prepend handler restores scrollTop
        // inside its own $nextTick, and Alpine flushes those in queue order, so
        // a $nextTick queued here could still land before a restore and have
        // its centring stomped. Destroyed-guarded because a wire:navigate can
        // land in the gap.
        setTimeout(() => {
            if (this.destroyed) return;

            const container = this.$refs.messages;
            if (!container) return;

            const id = window.CSS?.escape ? window.CSS.escape(messageId) : messageId;
            const el = container.querySelector(`[data-message-id="${id}"]`);
            if (!el) return;

            el.scrollIntoView({
                block: 'center',
                behavior: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            });
        }, 0);

        this._highlightTimer = setTimeout(() => {
            if (this.destroyed) return;
            this.highlightedMessageId = null;
        }, SEARCH_HIGHLIGHT_MS);
    },

    teardownMessageSearch() {
        clearTimeout(this._searchDebounceTimer);
        clearTimeout(this._highlightTimer);
        this._searchRequestToken++;
    },
});
