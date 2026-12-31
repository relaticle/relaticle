// One conversation on screen: what the full-page chat, the side panel and the React chat share. It holds no
// markup. Alpine and React each give it `$refs`, `$root`, `$nextTick` and `$watch`, and draw what it holds.

import { announce, hear } from './events';
import { recordChipIcon } from './icons';
import { modelPickerModule } from './model-picker';
import { sendModule } from './send';
import { streamModule } from './stream';
import { transcriptModule } from './transcript';

export const conversation = ({ settings, models, start, findEditor = null, visit = null }) => ({
    ...transcriptModule(settings.transcript),
    ...sendModule(settings.send),
    ...streamModule(settings.stream),
    ...modelPickerModule({ ...models, persistSelection: true }),

    visit,
    context: start.context,
    conversationId: start.conversationId,
    userId: start.userId,
    conversationsUrl: settings.conversationsUrl,
    // Null on a page without a workspace, where the chat has no address.
    switcherConversationUrlTemplate: settings.conversationUrlTemplate,
    setupButtonIcons: settings.setupButtonIcons,
    codeCopy: settings.codeCopy,
    messages: start.messages,
    hasMoreMessages: start.hasMore,
    isSetupConversation: start.isSetup,
    isStreaming: false,
    // Next steps for the LATEST turn only: seeded from the last assistant row on mount, replaced by the
    // `.next_steps` broadcast, emptied on every send.
    nextSteps: [],
    pendingNextStepId: null,
    pageContext: start.pageContext?.type && start.pageContext?.id ? { type: start.pageContext.type, id: start.pageContext.id } : null,
    pageContextLabel: start.pageContext?.label ?? null,
    // A dismissal applies to the record you dismissed it on, not to every record afterwards.
    pageContextDismissed: false,
    // The pill behaves like a pre-filled attachment: it attaches to the NEXT message
    // only, then this flips true and the pill disappears. Subsequent messages carry
    // no page_context until the bound record actually changes. Distinct from
    // pageContextDismissed (explicit "stop referring to this"): chat:context-updated
    // resets both, but only dismissal is a user action.
    pageContextConsumed: false,

    // Snapshot of the record this message is bound to, in the same shape
    // ConversationMessagesQuery returns after a reload. The optimistic bubble
    // and the reloaded one must render identically. `url` isn't resolvable
    // client-side, so the chip falls back to its non-clickable branch until
    // a reload fills it in from the server.
    activePageContext() {
        if (this.pageContextDismissed || this.pageContextConsumed || !this.pageContext?.type || !this.pageContext?.id) {
            return null;
        }

        return {
            type: this.pageContext.type,
            id: this.pageContext.id,
            label: this.pageContextLabel || this.pageContext.id,
            url: null,
        };
    },

    pageContextIconPath() {
        return recordChipIcon(this.pageContext?.type)
            || recordChipIcon('company');
    },

    // By context name, never through the root: Livewire's morphdom can detach children for a moment,
    // which is exactly when sendMessage() needs the editor.
    localEditor() {
        if (findEditor) return findEditor();
        const wrapper = document.querySelector(`[data-chat-context="${this.context}"][x-data*="chatEditor"]`);

        return wrapper && window.Alpine ? window.Alpine.$data(wrapper) : null;
    },

    init() {
        this.installConversationSwitchWatch();
        this.installProposalExpiryWatch();
        this.initDaySeparatorObserver();

        const validModels = this.modelOptions
            .map((o) => o.value)
            .filter((v) => this.allowedModels.includes(v));
        let stored = null;
        try { stored = localStorage.getItem('chat:model'); } catch (_) { /* ignore */ }
        const candidate = stored || start.model || 'auto';
        this.selectedModel = validModels.includes(candidate) ? candidate : 'auto';

        this.messages.forEach((m) => this.hydrateServerMessage(m));
        this.nextSteps = this.nextStepsFromTranscript();

        if (this.conversationId) {
            this.subscribeToConversation(this.conversationId);
        }

        // A turn is mid-flight server-side (reload during a running turn): show
        // it as one from the first paint, exactly as the chat:resuming handler
        // does for a resume this tab never sent. The watchdog bounds a job that
        // died without broadcasting; stream_end/failure clear it as usual.
        if (start.isTurnRunning && this.conversationId) {
            this.isStreaming = true;
            this.currentToolStatus = null;
            this.startStreamTimeout();
            this.watchTurn();
        }

        // Land at the latest message when reopening an existing conversation.
        // Without this, the messages container starts scrolled to the top
        // (oldest message), forcing the user to scroll down to see context.
        if (this.messages.length > 0) {
            this.scrollToBottom(true);
        }

        // Deferred behind its own $nextTick, queued after scrollToBottom's
        // above, so the observer's first intersection check runs against the
        // settled post-scroll layout rather than a mid-render one.
        this.$nextTick(() => {
            this.initLoadEarlierObserver();
            this.initAnchorObserver();
        });

        // Bootstrap payload from the dashboard: when the user submits their
        // first message there, we stash the editor document in sessionStorage
        // and navigate immediately. Restore the document (preserves mentions)
        // and fire sendMessage() so this page does the actual POST without a
        // server round-trip blocking the navigation.
        let ranBootstrapSend = false;
        try {
            const raw = sessionStorage.getItem('chat:bootstrap');
            if (raw) {
                // Clear it whatever happens next. A payload that cannot be
                // delivered here must not survive to fire into the next chat
                // the user opens, which is how a first-run reply ended up
                // starting a second conversation.
                sessionStorage.removeItem('chat:bootstrap');
                const parsed = JSON.parse(raw);

                // The payload names the conversation it was typed for, so a
                // stale handoff cannot fire into whichever chat is opened next.
                if ((parsed?.conversationId ?? null) === (this.conversationId ?? null)) {
                    const bootstrapDoc = parsed?.document;
                    const bootstrapModel = parsed?.model;

                    if (bootstrapModel && this.modelOptions.some((o) => o.value === bootstrapModel)) {
                        this.selectedModel = bootstrapModel;
                    }

                    if (bootstrapDoc || parsed?.attachment) {
                        ranBootstrapSend = true;
                        this.$nextTick(() => {
                            this.localEditor()?.setDocument?.(bootstrapDoc);
                            this.pendingAttachment = parsed?.attachment ?? null;
                            this.sendMessage();
                        });
                    }
                }
            }
        } catch (_) { /* sessionStorage unavailable or malformed payload */ }

        if (start.message) {
            this.$nextTick(() => {
                this.input = start.message;
                this.localEditor()?.setText(start.message);
                this.sendMessage();
            });
        }

        // Seeded, never sent: the user reads it and presses send themselves.
        // Skipped when a bootstrap handoff already filled the composer, so a
        // ?prompt= in the URL cannot overwrite what the user just typed.
        if (start.prompt && !start.message && !ranBootstrapSend) {
            this.$nextTick(() => {
                this.input = start.prompt;
                this.localEditor()?.setText(start.prompt);
                this.localEditor()?.focus();
            });
        }

        this.pruneStaleDrafts();

        // A message is about to be sent automatically (bootstrap handoff or a
        // ?prompt= deep link): restoring a leftover draft on top of that would
        // just get overwritten by sendMessage()'s own clear() a moment later,
        // so skip it entirely rather than race the two setDocument calls.
        if (!ranBootstrapSend && !start.message) {
            try {
                const legacyDraft = localStorage.getItem('chat:draft');
                if (legacyDraft) {
                    this.input = legacyDraft;
                    this.$nextTick(() => this.localEditor()?.setText(legacyDraft));
                    localStorage.removeItem('chat:draft');
                } else {
                    this.restoreDraft(this.conversationId);
                }
            } catch (_) { /* ignore */ }
        }

        this.beforeUnloadHandler = (e) => {
            // A streaming turn is reload-safe (TurnPresence restores it), so
            // only undelivered input warrants the prompt: a send the server
            // has not accepted yet, or a message queued behind the stream.
            const undelivered = this.queuedSend
                || this.messages.some((m) => m.role === 'user' && m.sendState === 'sending');
            if (!undelivered) return;
            // Browsers show their own generic prompt; custom strings are ignored.
            e.preventDefault();
            e.returnValue = '';
        };
        window.addEventListener('beforeunload', this.beforeUnloadHandler);

        this.approvalKeyHandler = (e) => {
            if (!((e.metaKey || e.ctrlKey) && e.key === 'Enter')) return;

            if (this.isStreaming || !this.hasPendingProposal || !this.$root.querySelector('[data-proposal-shortcut]:not([disabled])')) return;
            if (this.input.trim().length > 0) return; // composer draft wins

            e.preventDefault();
            announce('proposal:create-current', { context: this.context });
        };
        window.addEventListener('keydown', this.approvalKeyHandler);

        this.renamedHandler = (e) => {
            const detail = e.detail || {};
            if (this.context !== 'conversation' || !detail.conversationId || detail.conversationId !== this.conversationId) return;

            document.title = `${detail.title || settings.texts.untitled} - ${settings.appName}`;

            const heading = document.querySelector('[data-page-heading]');
            if (heading && detail.title) {
                heading.querySelector('.fi-topbar-page-title').textContent = detail.title;
                heading.setAttribute('title', detail.title);
            }
        };
        window.addEventListener('chat:renamed', this.renamedHandler);

        // What the docked proposal card tells the transcript. A failed decision needs no word here: the
        // proposal stays pending, so the dock keeps drawing it and owns the message.
        this._proposalListeners = [
            hear('proposal:resolved', (payload) => {
                if ((payload?.context ?? 'conversation') !== this.context) return;
                this.applyProposalResolution(payload);
            }),
            hear('proposal:lapsed', (payload) => {
                if ((payload?.context ?? 'conversation') !== this.context) return;
                const action = this.findPendingAction(payload?.pendingActionId);
                if (action?.status === 'pending') this.settleLocally(action, 'expired');
            }),
            // The dock queued a resumed turn (TurnContinuationService). Nothing
            // streams for a second or two while the job picks it up, and without
            // this the composer sits there looking like the approval ended the
            // exchange. Only ever dispatched when a turn really was queued, and
            // the same three exits a sent turn has clear it: stream_end, stream
            // failure, and the watchdog below.
            hear('chat:resuming', (payload) => {
                if ((payload?.context ?? 'conversation') !== this.context) return;
                this.isStreaming = true;
                this.currentToolStatus = null;
                this.startStreamTimeout();
                this.watchTurn();
            }),
        ];
    },

    get hasPendingProposal() {
        return this.visiblePendingActions().length > 0;
    },

    destroy() {
        // First line, unconditionally: guards a stream-end/stream-failed
        // continuation already mid-await when this instance is torn down (see
        // the `destroyed` comment in stream.js). Set before any teardown step
        // below that could throw, so the guard is armed even if one does.
        this.destroyed = true;
        this.stashConversationCache();
        this.uninstallConversationSwitchWatch();
        this.uninstallProposalExpiryWatch();
        this.teardownDaySeparatorObserver();
        this.teardownLoadEarlierObserver();
        this.teardownAnchorObserver();
        this.teardownMessageSearch();
        this.clearStreamTimeout();
        this.stopWatchingTurn();
        clearTimeout(this._copiedTimer);
        clearTimeout(this._scrollAnimationTimer);
        this.clearRateLimit();
        // Without this, a pending saveDraft() debounce outlives this instance
        // (e.g. a fragment typed here, then the user switches conversations
        // within 400ms via the side panel or a wire:navigate link). The
        // orphaned timer still fires bound to this dead instance's `this`,
        // calls localEditor(), which resolves by context name and finds the
        // NEW live instance mounted under the same context: it reads and
        // saves THAT instance's content under THIS instance's conversation
        // id. Confirmed live: switching A -> B within the debounce window
        // wrote B's private draft text into both chat.draft.<A> and
        // chat.draft.<B>.
        clearTimeout(this.draftDebounceTimer);
        this.unsubscribe();
        window.removeEventListener('beforeunload', this.beforeUnloadHandler);
        window.removeEventListener('chat:renamed', this.renamedHandler);
        window.removeEventListener('keydown', this.approvalKeyHandler);
        (this._proposalListeners || []).forEach((stop) => stop());
    },

    get pendingLabel() {
        return this.currentToolStatus ?? settings.texts.thinking;
    },

    copyButtonLabel(msg) {
        return this.copiedKey === msg?.clientKey ? settings.texts.copied : settings.texts.copyMessage;
    },

    // Shared by :title and :aria-label on the transcript's edit/regenerate
    // buttons, so the four call sites stay one string each.
    editButtonLabel(index) {
        if (this.rateLimit !== null) return settings.texts.cannotEditFast;
        return this.canEdit(index) ? settings.texts.editMessage : settings.texts.cannotEditPending;
    },

    regenerateButtonLabel(index) {
        if (this.rateLimit !== null) return settings.texts.cannotRegenerateFast;
        return this.canRegenerate(index) ? settings.texts.regenerate : settings.texts.cannotRegeneratePending;
    },

    restoreInputFocus() {
        this.$nextTick(() => {
            if (this.messages.some((m) => m.editing)) return;
            this.localEditor()?.refocus();
        });
    },
});
