<div
    x-data="chatInterface(@js($conversationId), @js(route('chat.send')), @js($initialMessage), @js($messages), @js(auth()->id()), @js($hasMoreMessages), @js($initialModel ?? auth()->user()?->ai_preferences['default_model'] ?? 'auto'), @js($initialPrompt ?? null), @js($turnInFlight))"
    x-on:keydown="onChatRootKeydown($event)"
    x-on:chat:focus-editor.window="if ($event.detail?.context === @js($context ?? 'conversation')) localEditor()?.focus()"
    x-on:chat:editor-arrow-up.window="if ($event.detail?.context === @js($context ?? 'conversation')) maybeEditLastUserMessage()"
    @if (($context ?? 'conversation') === 'conversation')
        x-on:keydown.window="onChatPageKeydown($event)"
    @endif
    x-on:chat:context-updated.window="
        pageContext = ($event.detail.type && $event.detail.id) ? { type: $event.detail.type, id: $event.detail.id } : null;
        pageContextLabel = $event.detail.label ?? null;
        pageContextDismissed = false;
        pageContextConsumed = false;
    "
    data-chat-context="{{ $context ?? 'conversation' }}"
    class="relative flex h-full flex-col bg-[var(--surface-canvas-bg)]"
>
    @include('chat::livewire.chat.partials._transcript')

    @include('chat::livewire.chat.partials._composer')

    {{-- Full-page chat only: the switcher never opens on the side panel's own
         nested chatInterface instance (see onChatRootKeydown's context guard),
         and rendering the overlay markup there too would leave two identical
         role="dialog" aria-label="Switch conversation" nodes on every page
         that hosts the side panel, i.e. nearly every app page. --}}
    @if (($context ?? 'conversation') === 'conversation')
        @include('chat::livewire.chat.partials._switcher')
        @include('chat::livewire.chat.partials._message-search')
    @endif
</div>

@php
    $includeColumnLabels = [
        '_include_companies' => __('Companies'),
        '_include_people' => __('People'),
        '_include_opportunities' => __('Opportunities'),
        '_include_tasks' => __('Tasks'),
        '_include_notes' => __('Notes'),
    ];
@endphp

@script
<script>
Alpine.data('chatInterface', (initialConversationId, sendUrl, initialMessage, initialMessages, userId, initialHasMoreMessages, initialModel, initialPrompt, turnInFlight) => ({
    ...window.ChatModules.transcriptModule({
        messagesUrl: @js(url('/chat/messages')),
        {{-- Templated on the conversation id for the same reason the switcher's
             own URL is: the id is minted client-side for a brand-new chat, so
             it is not knowable when this attribute renders. --}}
        messageSearchUrlTemplate: @js(route('chat.conversations.search', ['conversationId' => '__CONVERSATION_ID__'])),
        messageSearchUnreachableText: @js(__('That message is no longer part of this conversation.')),
        messageSearchStalledText: @js(__('Could not load enough history to reach that message. Try again.')),
        todayLabel: @js(__('Today')),
        yesterdayLabel: @js(__('Yesterday')),
        feedbackDeleteConfirmText: @js(__('Remove this feedback? Your category and comment will be deleted.')),
        {{-- Display-block chrome. The block itself is generated inside the queued
             chat job in whatever locale sent that turn, then persisted and re-read
             by everyone else, so the heading and the core column label are
             translated here against the reader's locale instead. --}}
        blockTitles: @js([
            'company' => __('Companies'),
            'people' => __('People'),
            'opportunity' => __('Opportunities'),
            'task' => __('Tasks'),
            'note' => __('Notes'),
            'activity' => __('Activity'),
        ]),
        blockColumnLabels: @js([
            'company' => ['name' => __('Name'), ...$includeColumnLabels],
            'people' => ['name' => __('Name'), ...$includeColumnLabels],
            'opportunity' => ['name' => __('Name'), ...$includeColumnLabels],
            'task' => ['title' => __('Title'), ...$includeColumnLabels],
            'note' => ['title' => __('Title'), ...$includeColumnLabels],
            'activity' => [
                'when' => __('When'),
                'record' => __('Record'),
                'who' => __('Who'),
                'what' => __('What changed'),
            ],
        ]),
        blockFooterTemplate: @js(__('Showing :showing of :total')),
        blockSortTexts: @js([
            'newest' => __('Newest first'),
            'oldest' => __('Oldest first'),
            'recentlyUpdated' => __('Recently updated first'),
            'leastRecentlyUpdated' => __('Least recently updated first'),
            'aToZ' => __('A to Z'),
            'zToA' => __('Z to A'),
            'descending' => __('By :column, descending'),
            'ascending' => __('By :column, ascending'),
        ]),
        {{-- Records-table collapse (D4) and the tool's own "more pages exist"
             link (D5). See blockToggleLabel/blockOpenUrlLabel in transcript.js. --}}
        blockShowAllTemplate: @js(__('Show all :count rows')),
        blockShowFewerText: @js(__('Show fewer')),
        blockOpenUrlTemplate: @js(__('Open all :total in :title')),
        attachmentRowText: @js(__(':count row', ['count' => 1])),
        attachmentRowsTemplate: @js(__(':count rows')),
        feedbackCategories: @js([
            ['value' => 'inaccurate', 'label' => __('Inaccurate')],
            ['value' => 'did_not_follow', 'label' => __("Didn't do what I asked")],
            ['value' => 'too_slow', 'label' => __('Too slow')],
            ['value' => 'other', 'label' => __('Other')],
        ]),
        proposalTexts: @js([
            ...\Relaticle\Chat\Enums\ProposalOutcome::forClient(),
            'receipts' => \Relaticle\Chat\Enums\ProposalEntity::receipts(),
            'proposeAgain' => __('Propose again'),
            'proposeAgainPrompt' => __('Propose again: :summary'),
            'leftOut' => __('(:fields left out)'),
            'groupCount' => __(':count on :group'),
            'sharedLink' => __('View attributes on :group'),
        ]),
    }),
    ...window.ChatModules.sendModule({
        sendUrl,
        createConversationUrl: @js(route('chat.conversations.create')),
        texts: @js([
            'sessionExpired' => __('Your session expired. Please sign in again: your message is saved locally.'),
            'paywallHeading' => __("You've used all your AI credits"),
            'paywallReset' => __('Your plan resets on :date.'),
            'paywallTopUp' => __('Add credits to keep chatting.'),
            'paywallAwaitingPayment' => __("Trial credits don't refill. Your plan's monthly credits start with your first subscription payment."),
            'paywallAddCredits' => __('Add credits'),
            'paywallUpgrade' => __('Upgrade'),
            'paywallViewBilling' => __('View billing'),
            'requestError' => __('Error :status: :text'),
            'networkError' => __('Network error. Please try again.'),
            'cancelled' => __('Cancelled.'),
        ]),
    }),
    ...window.ChatModules.streamModule({
        texts: @js([
            'runningTool' => __('Running tool…'),
            'runningName' => __('Running :name…'),
            'streamError' => __('The assistant encountered an error. Please try again.'),
            'timeout' => __('The assistant took too long to respond.'),
            'retrying' => __('Provider is busy, retrying (attempt :attempt of :max)…'),
            'searchingWebFor' => __('Searching the web for ":query"…'),
            'readingDomain' => __('Reading :domain…'),
            'newChat' => __('New chat'),
        ]),
        {{-- The shimmer label for each tool the agent can call, keyed by the
             snake_case class basename laravel/ai broadcasts as `tool_name`.
             Every tool registered in CrmAssistant::tools() needs an entry here,
             or the user reads a raw identifier while it runs. --}}
        toolLabels: @js([
            'list_companies' => __('Searching companies…'),
            'get_company' => __('Reading company details…'),
            'list_people' => __('Searching people…'),
            'get_person' => __('Reading person details…'),
            'list_opportunities' => __('Searching opportunities…'),
            'get_opportunity' => __('Reading opportunity details…'),
            'list_tasks' => __('Searching tasks…'),
            'get_task' => __('Reading task details…'),
            'list_notes' => __('Searching notes…'),
            'get_note' => __('Reading note details…'),
            'search_crm' => __('Searching your CRM…'),
            'get_crm_summary' => __('Reading CRM summary…'),
            'aggregate_crm' => __('Crunching the numbers…'),
            'list_activity' => __('Reading recent activity…'),
            'list_workspace_members' => __('Looking up workspace members…'),
            'list_emails' => __('Searching email…'),
            'get_email' => __('Reading an email…'),
            'list_email_accounts' => __('Checking your mailboxes…'),
            'create_email_draft' => __('Preparing an email draft…'),
            'send_email' => __('Preparing an email…'),
            'update_email_draft' => __('Preparing a draft update…'),
            'delete_email_draft' => __('Preparing to delete a draft…'),
            'send_email_draft' => __('Preparing to send a draft…'),
            'cancel_email' => __('Preparing to cancel an email…'),
            'reschedule_email' => __('Preparing to reschedule an email…'),
            'retry_email' => __('Preparing to send an email again…'),
            'list_custom_attributes' => __('Reading custom attributes…'),
            'list_saved_views' => __('Reading your saved views…'),
            'create_saved_view' => __('Drafting a saved view…'),
            'update_saved_view' => __('Preparing saved view changes…'),
            'get_related_records' => __('Following the links between records…'),
            'search_docs' => __('Searching the documentation…'),
            'guide_to_page' => __('Finding the right page…'),
            'read_attachment_rows' => __('Reading the attached file…'),
            'get_credit_balance' => __('Checking your AI credits…'),
            'request_web_access' => __('Asking to search the web…'),
            'web_search' => __('Searching the web…'),
            'web_fetch' => __('Reading a web page…'),
            'create_company' => __('Drafting a company…'),
            'update_company' => __('Preparing company changes…'),
            'delete_company' => __('Preparing company deletion…'),
            'create_person' => __('Drafting a person…'),
            'update_person' => __('Preparing person changes…'),
            'delete_person' => __('Preparing person deletion…'),
            'create_opportunity' => __('Drafting an opportunity…'),
            'update_opportunity' => __('Preparing opportunity changes…'),
            'delete_opportunity' => __('Preparing opportunity deletion…'),
            'create_task' => __('Drafting a task…'),
            'update_task' => __('Preparing task changes…'),
            'delete_task' => __('Preparing task deletion…'),
            'create_note' => __('Drafting a note…'),
            'update_note' => __('Preparing note changes…'),
            'delete_note' => __('Preparing note deletion…'),
            'invite_workspace_member' => __('Preparing a workspace invitation…'),
            'remove_sample_data' => __('Preparing sample data removal…'),
            'create_custom_attribute' => __('Drafting a custom attribute…'),
            'update_custom_attribute' => __('Preparing custom attribute changes…'),
            'set_custom_attribute_options' => __('Preparing attribute option changes…'),
            'delete_custom_attribute' => __('Preparing custom attribute deletion…'),
            'list_sequences' => __('Reading your sequences…'),
            'get_sequence' => __('Reading a sequence…'),
            'preview_enrollment' => __('Previewing an enrollment…'),
            'list_sequence_runs' => __('Reading sequence enrollments…'),
            'sequence_report' => __('Reading a sequence report…'),
            'save_sequence' => __('Drafting a sequence…'),
            'publish_sequence' => __('Preparing to publish a sequence…'),
            'enroll_records' => __('Preparing an enrollment…'),
            'update_sequence_run' => __('Preparing an enrollment update…'),
        ]),
        toolTraceLabels: @js([
            'list_companies' => __('Searched companies'),
            'get_company' => __('Read a company'),
            'list_people' => __('Searched people'),
            'get_person' => __('Read a person'),
            'list_opportunities' => __('Searched opportunities'),
            'get_opportunity' => __('Read an opportunity'),
            'list_tasks' => __('Searched tasks'),
            'get_task' => __('Read a task'),
            'list_notes' => __('Searched notes'),
            'get_note' => __('Read a note'),
            'search_crm' => __('Searched your CRM'),
            'get_crm_summary' => __('Read the CRM summary'),
            'aggregate_crm' => __('Crunched the numbers'),
            'list_activity' => __('Read recent activity'),
            'list_workspace_members' => __('Looked up workspace members'),
            'list_emails' => __('Searched email'),
            'get_email' => __('Read an email'),
            'list_email_accounts' => __('Checked your mailboxes'),
            'list_custom_attributes' => __('Read custom attributes'),
            'search_docs' => __('Searched the documentation'),
            'guide_to_page' => __('Found the right page'),
            'read_attachment_rows' => __('Read the attached file'),
            'get_credit_balance' => __('Checked your AI credits'),
            'web_search' => __('Searched the web'),
            'web_fetch' => __('Read a web page'),
            'list_sequences' => __('Read your sequences'),
            'get_sequence' => __('Read a sequence'),
            'preview_enrollment' => __('Previewed an enrollment'),
            'list_sequence_runs' => __('Read sequence enrollments'),
            'sequence_report' => __('Read a sequence report'),
        ]),
    }),

    conversationId: initialConversationId,
    userId,
    context: 'conversation',
    // Conversation switcher (Cmd+O / Ctrl+O): the list itself is fetched fresh
    // client-side from chat.conversations on open, but building the URL for a
    // conversation the user picks needs a template resolved server-side:
    // mirrors ChatSidePanel's own CONVERSATION_URL_PLACEHOLDER mechanism,
    // including the null-tenant guard (this view also renders on tenant-less
    // pages/tests, where ChatConversation::getUrl() would otherwise throw
    // a UrlGenerationException for the missing {tenant} route parameter).
    conversationsUrl: @js(url('/chat/conversations')),
    switcherConversationUrlTemplate: @js(\Filament\Facades\Filament::getTenant() === null ? null : \App\Filament\Pages\ChatConversation::getUrl(['conversationId' => '__CONVERSATION_ID__'])),
    messages: initialMessages || [],
    hasMoreMessages: !!initialHasMoreMessages,
    isStreaming: false,
    // Next steps for the LATEST turn only, so this is conversation state rather
    // than per-message state: the strip sits at the floor of the transcript,
    // and only one of them can be on screen. Seeded from the last assistant row
    // on mount, replaced by the `.next_steps` broadcast, emptied on every send.
    nextSteps: [],
    pendingNextStepId: null,
    isSetupConversation: @js($isSetupConversation),
    {{-- Each icon carries its own size: an SVG that arrives as a string collapses to 0x0 in WebKit without one. --}}
    setupButtonIcons: @js(collect(\Relaticle\Chat\Data\SetupOption::ICONS)->mapWithKeys(fn (string $name): array => [$name => svg($name, 'size-4 shrink-0')->toHtml()])->all()),
    codeCopy: @js([
        'copy' => __('Copy code'),
        'copied' => __('Copied'),
        'copyIcon' => svg('lucide-copy', 'size-3.5')->toHtml(),
        'copiedIcon' => svg('lucide-check', 'size-3.5 text-green-400')->toHtml(),
    ]),
    @include('chat::livewire.chat.partials._model-state', ['persistSelection' => true])
    pageContext: @js($pageContextType && $pageContextId ? ['type' => $pageContextType, 'id' => $pageContextId] : null),
    pageContextLabel: @js($pageContextLabel),
    // Alpine re-initialises on SPA navigation, so this resets per record. A dismissal
    // applies to the record you dismissed it on, not to every record afterwards.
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

    pageContextIcon() {
        const icons = {
            company: '<svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4 16.5v-13h-.25a.75.75 0 0 1 0-1.5h12.5a.75.75 0 0 1 0 1.5H16v13h.25a.75.75 0 0 1 0 1.5h-3.5a.75.75 0 0 1-.75-.75v-2.5a1 1 0 0 0-1-1h-2a1 1 0 0 0-1 1v2.5a.75.75 0 0 1-.75.75h-3.5a.75.75 0 0 1 0-1.5H4Zm3-11a.75.75 0 0 1 .75-.75h.5a.75.75 0 0 1 0 1.5h-.5A.75.75 0 0 1 7 5.5Zm4.75-.75a.75.75 0 0 0 0 1.5h.5a.75.75 0 0 0 0-1.5h-.5ZM7 8.5a.75.75 0 0 1 .75-.75h.5a.75.75 0 0 1 0 1.5h-.5A.75.75 0 0 1 7 8.5Zm4.75-.75a.75.75 0 0 0 0 1.5h.5a.75.75 0 0 0 0-1.5h-.5ZM7 11.5a.75.75 0 0 1 .75-.75h.5a.75.75 0 0 1 0 1.5h-.5a.75.75 0 0 1-.75-.75Zm4.75-.75a.75.75 0 0 0 0 1.5h.5a.75.75 0 0 0 0-1.5h-.5Z" clip-rule="evenodd" /></svg>',
            people: '<svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3.465 14.493a1.23 1.23 0 0 0 .41 1.412A9.957 9.957 0 0 0 10 18c2.31 0 4.438-.784 6.131-2.1.43-.333.604-.903.408-1.41a7.002 7.002 0 0 0-13.074.003Z" /></svg>',
            opportunity: '<svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 10.818v2.614A3.13 3.13 0 0 0 11.888 13c.482-.315.612-.648.612-.875 0-.227-.13-.56-.612-.875a3.13 3.13 0 0 0-1.138-.432ZM8.33 8.62c.053.055.115.11.184.164.208.16.46.284.736.363V6.603a2.45 2.45 0 0 0-.35.13c-.14.065-.27.143-.386.233-.377.292-.514.627-.514.909 0 .184.058.39.202.592.037.051.08.102.128.152Z" /><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-6a.75.75 0 0 1 .75.75v.316a3.78 3.78 0 0 1 1.653.713c.426.33.744.74.925 1.2a.75.75 0 0 1-1.395.55 1.35 1.35 0 0 0-.447-.563 2.187 2.187 0 0 0-.736-.363V9.3c.698.093 1.383.32 1.891.66.533.359 1.017.937 1.017 1.723 0 .74-.4 1.32-.923 1.709a3.945 3.945 0 0 1-1.985.752v.316a.75.75 0 0 1-1.5 0v-.316a3.76 3.76 0 0 1-1.79-.813 3.187 3.187 0 0 1-.933-1.216.75.75 0 1 1 1.38-.59c.09.211.224.4.394.552.28.25.63.418 1 .486V9.7a3.68 3.68 0 0 1-1.786-.756C7.185 8.581 6.75 8 6.75 7.25c0-.79.44-1.377.972-1.79a3.712 3.712 0 0 1 1.528-.694V4.75A.75.75 0 0 1 10 4Z" clip-rule="evenodd" /></svg>',
            task: '<svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" /></svg>',
            note: '<svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.25 2A2.25 2.25 0 0 0 2 4.25v11.5A2.25 2.25 0 0 0 4.25 18h11.5A2.25 2.25 0 0 0 18 15.75V4.25A2.25 2.25 0 0 0 15.75 2H4.25ZM6 6.25a.75.75 0 0 1 .75-.75h6.5a.75.75 0 0 1 0 1.5h-6.5A.75.75 0 0 1 6 6.25Zm.75 3.25a.75.75 0 0 0 0 1.5h6.5a.75.75 0 0 0 0-1.5h-6.5ZM6 13.75a.75.75 0 0 1 .75-.75h3.5a.75.75 0 0 1 0 1.5h-3.5a.75.75 0 0 1-.75-.75Z" clip-rule="evenodd" /></svg>',
        };

        return icons[this.pageContext?.type] ?? icons.company;
    },

    // Scoped lookup of THIS chat-interface's TipTap editor. Avoids a global
    // that breaks when multiple chat-interface instances render simultaneously
    // (e.g. side panel + main page). Deliberately `document.querySelector`
    // scoped by data-chat-context rather than `this.$root.querySelector`:
    // Livewire's morphdom can briefly detach children from the root during a
    // re-render, which is exactly when sendMessage() needs the editor most.
    localEditor() {
        const ctx = (this.$root || this.$el)?.getAttribute?.('data-chat-context') ?? 'conversation';
        const wrapper = document.querySelector(`[data-chat-context="${ctx}"][x-data*="chatEditor"]`);
        if (! wrapper || ! window.Alpine) return null;
        return window.Alpine.$data(wrapper);
    },

    init() {
        this.context = this.$root?.dataset?.chatContext ?? 'conversation';
        this.installConversationSwitchWatch();
        this.installProposalExpiryWatch();
        this.initDaySeparatorObserver();

        const validModels = this.modelOptions
            .map((o) => o.value)
            .filter((v) => this.allowedModels.includes(v));
        let stored = null;
        try { stored = localStorage.getItem('chat:model'); } catch (_) { /* ignore */ }
        const candidate = stored || initialModel || 'auto';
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
        if (turnInFlight && this.conversationId) {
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

        if (initialMessage) {
            this.$nextTick(() => {
                this.input = initialMessage;
                this.localEditor()?.setText(initialMessage);
                this.sendMessage();
            });
        }

        // Seeded, never sent: the user reads it and presses send themselves.
        // Skipped when a bootstrap handoff already filled the composer, so a
        // ?prompt= in the URL cannot overwrite what the user just typed.
        if (initialPrompt && !initialMessage && !ranBootstrapSend) {
            this.$nextTick(() => {
                this.input = initialPrompt;
                this.localEditor()?.setText(initialPrompt);
                this.localEditor()?.focus();
            });
        }

        this.pruneStaleDrafts();

        // A message is about to be sent automatically (bootstrap handoff or a
        // ?prompt= deep link): restoring a leftover draft on top of that would
        // just get overwritten by sendMessage()'s own clear() a moment later,
        // so skip it entirely rather than race the two setDocument calls.
        if (!ranBootstrapSend && !initialMessage) {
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
            if (window.Livewire?.dispatch) {
                window.Livewire.dispatch('proposal:create-current', { context: this.context });
            }
        };
        window.addEventListener('keydown', this.approvalKeyHandler);

        this.renamedHandler = (e) => {
            const detail = e.detail || {};
            if (!detail.conversationId || detail.conversationId !== this.conversationId) return;

            // Update document.title for the browser tab.
            document.title = `${detail.title || @js(__('Untitled chat'))} - ${@js(config('app.name'))}`;

            const title = document.querySelector('[data-page-heading]');
            if (title && detail.title) {
                title.textContent = detail.title;
                title.setAttribute('title', detail.title);
            }
        };
        window.addEventListener('chat:renamed', this.renamedHandler);

        // Registered exactly once: init() itself now runs exactly once per
        // mount (the root element's x-data auto-invokes init() on its own;
        // this file used to ALSO carry x-init="init()", which double-called
        // it, doubling every registration below including this one). See the
        // removed x-init attribute's git history for the fix and how it was
        // confirmed.
        this.$wire.$on('chat:messages-prepended', (payload) => {
            const earlier = (payload && payload.messages) || [];
            const hasMore = payload ? !!payload.hasMore : false;
            if (earlier.length > 0) {
                earlier.forEach((m) => this.hydrateServerMessage(m));
                this.messages = [...earlier, ...this.messages];
            }
            this.hasMoreMessages = hasMore;

            this.$nextTick(() => {
                const el = this.$refs.messages;
                if (el && this.prependScrollAnchor !== null) {
                    el.scrollTop = el.scrollHeight - this.prependScrollAnchor;
                    this.prependScrollAnchor = null;
                }
                // Cleared here, after the restore above, not any earlier (e.g.
                // not from loadEarlier()'s own $wire promise settling): see
                // the comment on loadEarlier() in transcript.js for why that
                // ordering matters. Unconditional (outside the `if` above) so
                // a missing ref or an already-null anchor can never leave this
                // stuck true and permanently disable further history loading.
                this.loadingEarlier = false;
            });
        });

        // Bridge the docked livewire proposal-card's resolution lifecycle back
        // into Alpine state. window.Livewire.on returns an unsubscribe fn (v4);
        // named-arg dispatches arrive as a single params object (e.detail).
        // A FAILED resolve needs no bridge: the proposal stays pending, so the dock
        // keeps rendering it and owns the error message (`resolve` error bag).
        this._proposalListeners = [
            window.Livewire.on('proposal:resolved', (payload) => {
                if ((payload?.context ?? 'conversation') !== this.context) return;
                this.applyProposalResolution(payload);
            }),
            window.Livewire.on('proposal:lapsed', (payload) => {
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
            window.Livewire.on('chat:resuming', (payload) => {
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
        (this._proposalListeners || []).forEach((off) => typeof off === 'function' && off());
    },

    get pendingLabel() {
        return this.currentToolStatus ?? @js(__('Thinking…'));
    },

    // Shared by :title and :aria-label on the transcript's edit/regenerate
    // buttons, so the four call sites stay one string each.
    editButtonLabel(index) {
        if (this.rateLimit !== null) return @js(__('Cannot edit: sending too fast'));
        return this.canEdit(index) ? @js(__('Edit message')) : @js(__('Cannot edit: pending approval'));
    },

    regenerateButtonLabel(index) {
        if (this.rateLimit !== null) return @js(__('Cannot regenerate: sending too fast'));
        return this.canRegenerate(index) ? @js(__('Regenerate response')) : @js(__('Cannot regenerate: pending approval'));
    },

    restoreInputFocus() {
        this.$nextTick(() => {
            if (this.messages.some((m) => m.editing)) return;
            this.localEditor()?.focus();
        });
    },
}));
</script>
@endscript
