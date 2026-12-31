import type { ModelPicker, Models } from './model-picker';

// What a React chat reads and calls of `conversation()`. The Alpine chat reads the same members from its templates.

export type NextStep = { id: string | null; kind: string; label: string; prompt: string | null; url: string | null; icon: string | null };

export type RecordLink = { label: string; url?: string | null; type: string };

export type Cell = string | number | null | RecordLink[];

export type Field = {
    label: string;
    type?: string;
    value?: string | null;
    new?: string | null;
    old?: string | null;
    values?: string[] | null;
    icon?: string | null;
    attribute_icon?: string | null;
};

export type Column = { key: string; label: string };
export type Row = { id: string; url?: string | null; cells?: Record<string, Cell> };
export type RecordsTableBlock = { block: 'records_table'; type: string; title: string; columns?: Column[]; rows?: Row[] };
export type RecordCardBlock = { block: 'record_card'; type: string; title: string; url?: string | null; fields?: Field[] };
export type Block = RecordsTableBlock | RecordCardBlock;
export type Segment = { type: 'html'; html: string } | { type: 'block'; block: Block };

export type Item = { summary?: string; fields?: Field[] };
export type ItemResult = { status: 'approved' | 'skipped'; outcome: string; record?: { url?: string | null; label?: string | null } | null; excluded?: string[] | null };

export type Action = {
    pending_action_id: string;
    operation: string;
    entity_type: string;
    status: string;
    cancelled_by?: string | null;
    excluded?: string[] | null;
    itemResults?: Record<string, ItemResult>;
    display?: { summary?: string; fields?: Field[]; items?: Item[] } | null;
};

export type ActionGroup = { key: string; actions: Action[] };

export type ReceiptLine = {
    key: string;
    outcome: string;
    muted: boolean;
    expandable: boolean;
    verb: string;
    fixed: boolean;
    chip: RecordLink | null;
    label: string;
    meta: string;
    metaCompact?: string;
};

export type Source = { url: string; title: string | null; domain: string };
export type Attachment = { id: string; name: string; kind: string; row_count: number };
export type PageContext = { type: string; id: string };

export type Message = {
    id?: string;
    clientKey: string;
    role: 'user' | 'assistant' | 'system';
    content: string;
    created_at?: string | null;
    rendered?: boolean;
    sendState?: 'sending' | 'sent' | 'failed';
    editing?: boolean;
    editText?: string;
    attachment?: Attachment | null;
    page_context?: { label: string; url?: string | null } | null;
    sources?: Source[];
    streamError?: string | null;
    retryable?: boolean;
    retryOnAuto?: boolean;
    pending_actions?: Action[];
    feedback?: { rating: 'up' | 'down'; category: string | null } | null;
    feedbackPanelOpen?: boolean;
    feedbackCategory?: string | null;
    feedbackComment?: string;
    paywall?: { heading: string; body: string; action_url?: string | null; action_label?: string } | null;
};

export type ConversationStart = {
    context: 'conversation' | 'side-panel';
    conversationId: string | null;
    userId: string | null;
    messages: Message[];
    hasMore: boolean;
    isTurnRunning: boolean;
    isSetup: boolean;
    model?: string | null;
    message?: string | null;
    prompt?: string | null;
    pageContext?: { type: string | null; id: string | null; label: string | null } | null;
};

export type ComposerEditor = {
    focus(): void;
    refocus(): void;
    clear(): void;
    setText(text: string): void;
    setDocument(document: unknown): void;
    getDocument(): unknown;
    getText(): string;
    isEmpty(): boolean;
};

export type SavedChat = { id: string; title: string | null };
type KeyPress = Pick<KeyboardEvent, 'key' | 'preventDefault' | 'stopPropagation'>;

export type Conversation = ModelPicker & {
    context: string;
    conversationId: string | null;
    messages: Message[];
    input: string;
    isStreaming: boolean;
    currentToolStatus: string | null;
    readonly pendingLabel: string;
    readonly hasPendingProposal: boolean;
    syncActiveProposal(): void;

    hasMoreMessages: boolean;
    loadingEarlier: boolean;
    loadEarlier(): Promise<void>;
    pinnedToBottom: boolean;
    anchorKey: string | null;
    stickyDateLabel: string | null;
    trackScrollPosition(): void;
    jumpToLatest(): void;
    decorations(index: number): { grouped: boolean; daySeparator: string | null };
    showThinkingIndicator(): boolean;

    showsTextBubble(message: Message): boolean;
    attachmentRowLabel(count: number): string;
    renderMessageContent(message: Message): string;
    autosize(element: HTMLTextAreaElement): void;
    canEdit(index: number): boolean;
    startEdit(message: Message, index: number): void;
    cancelEdit(message: Message): void;
    saveEdit(message: Message, index: number): Promise<void>;
    editButtonLabel(index: number): string;
    maybeEditLastUserMessage(): void;
    resendMessage(message: Message): Promise<void>;
    copiedKey: string | null;
    copyMessage(message: Message): Promise<void>;
    copyButtonLabel(message: Message): string;

    messageSegments(message: Message): Segment[];
    streamingHtml(message: Message): string;
    displayBlocks(message: Message): Block[];
    decorateReply(root: HTMLElement): void;
    toolTrace(message: Message): string[];
    sourceLabel(sources: Source[], source: Source): string;
    canRetryTurn(index: number): boolean;
    retryTurn(message: Message): Promise<void>;
    hasUserPrompt(index: number): boolean;
    precedingPromptHasAttachment(index: number): boolean;
    canRegenerate(index: number): boolean;
    regenerateMessage(index: number): Promise<void>;
    regenerateButtonLabel(index: number): string;
    feedbackCategories: { value: string; label: string }[];
    rateMessage(message: Message, rating: 'up' | 'down'): Promise<void>;
    submitFeedbackDetail(message: Message): Promise<void>;

    blockTitle(block: Block): string;
    blockSortLabel(block: Block): string;
    blockColumnLabel(block: Block, column: Column): string;
    blockHasMore(message: Message, block: Block): boolean;
    blockFooter(message: Message, block: Block): string;
    blockKey(message: Message, block: Block): string;
    blockVisibleRows(message: Message, block: Block): Row[];
    blockCell(row: Row, column: Column): Cell;
    blockCellMore(row: Row, column: Column): string;
    blockCellLinksRecord(block: Block, row: Row, column: Column): boolean;
    blockRowType(block: Block, row: Row): string;
    blockCanExpand(block: Block): boolean;
    blockIsExpanded(message: Message, block: Block): boolean;
    toggleBlockExpanded(message: Message, block: Block): void;
    blockToggleLabel(message: Message, block: Block): string;
    blockOpenUrl(block: Block): string | null;
    blockOpenUrlLabel(block: Block): string;

    nextSteps: NextStep[];
    setupButtonIcons: Record<string, string>;
    showsSetupButtons(): boolean;
    nextStepLink(step: NextStep): { href: string; external: boolean } | null;
    sendNextStep(step: NextStep): void;

    proposalTexts: { proposeAgain: string };
    proposalGroups(message: Message): ActionGroup[];
    visiblePendingActions(): Action[];
    receiptHead(group: ActionGroup): string;
    receiptSettled(group: ActionGroup): boolean;
    receiptLines(action: Action, group: ActionGroup): ReceiptLine[];
    waitingNote(group: ActionGroup): string;
    lineWhen(group: ActionGroup, action: Action): string;
    canProposeAgain(group: ActionGroup): boolean;
    proposeAgain(group: ActionGroup): void;
    hasItemResults(action: Action): boolean;
    itemResult(action: Action, index: number): ItemResult | null;
    itemVerb(action: Action): string;
    itemName(item: Item, action: Action): string;
    itemDetailFields(item: Item, action: Action): Field[];
    batchItems(action: Action): Item[];
    isSkipped(action: Action, index: number): boolean;
    recordType(action: Action): string;
    proposalRecordLabel(action: Action): string;
    outcomeIcon(outcome: string): string;
    outcomeLabel(outcome: string): string;
    detailFields(fields: Field[] | undefined, action: Action): Field[];
    shownSharedFields(action: Action): Field[];
    sharedRecordLinks(action: Action): { url: string; label: string }[];
    hasSharedRecordLink(action: Action, index: number): boolean;
    isLongValue(field: Field): boolean;
    isExcluded(excluded: string[] | null | undefined, field: Field): boolean;
    showsFieldLabel(field: Field, action: Action, item?: Item | null): boolean;
    fieldValues(field: Field, action: Action): string[];
    oldValue(field: Field, action: Action): string;

    rateLimit: { secondsLeft: number; [detail: string]: unknown } | null;
    clearRateLimit(): void;
    pendingAttachment: Attachment | null;
    sendMessage(): Promise<void>;
    cancelStream(): Promise<void>;
    saveDraft(change: { document: unknown; text: string }): void;

    onChatRootKeydown(event: KeyPress): void;
    onChatPageKeydown(event: KeyboardEvent): void;
    leaveFor(url: URL): boolean;
    switchConversation(id: string | null): boolean;

    switcherOpen: boolean;
    switcherQuery: string;
    switcherLoading: boolean;
    switcherError: boolean;
    switcherActiveIndex: number;
    filteredSwitcherItems(): SavedChat[];
    openSwitcherItem(chat: SavedChat): void;
    closeSwitcher(): void;

    searchOpen: boolean;
    searchQuery: string;
    searchLoading: boolean;
    searchError: boolean;
    searchResults: { message_id: string; snippet: string }[];
    searchActiveIndex: number;
    searchJumping: boolean;
    highlightedMessageId: string | null;
    onMessageSearchInput(): void;
    messageSearchNotice(): string;
    jumpToMessage(id: string): Promise<void>;
    closeMessageSearch(): void;

    pageContext: PageContext | null;
    pageContextLabel: string | null;
    pageContextDismissed: boolean;
    pageContextConsumed: boolean;
    pageContextIconPath(): string;
};

export type ConversationSettings = { appName: string; conversationsUrl: string; conversationUrlTemplate: string; send: { texts: { networkError: string } }; [detail: string]: unknown };

export function conversation(options: { settings: ConversationSettings; models: Models; start: ConversationStart; findEditor?: (() => ComposerEditor | null) | null; visit?: ((url: string) => void) | null; tellFailure?: (() => void) | null }): Conversation;
