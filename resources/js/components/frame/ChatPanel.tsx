import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { Copy, EllipsisVertical, Loader, Maximize2, MessageSquare, MessagesSquare, Plus, RotateCcwClock, Trash, X } from 'lucide-react';
import { Suspense, useEffect, useEffectEvent, useLayoutEffect, useRef, useState, useSyncExternalStore } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { announce } from '../../../../packages/Chat/resources/js/chat/events';
import type { ChatClient, ConversationStart } from '../../lib/chat';
import { copyText } from '../../lib/copy';
import { useFramePage, useIsChat, useIsHome, type Chat } from '../../lib/frame';
import { request } from '../../lib/http';
import { part } from '../../lib/part';
import { whenAtRest } from '../../lib/rest';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { goTo } from '../../lib/visits';
import { isEscape, isWriting, useWindowEvent, useWindowKey } from '../../lib/window-event';
import { Boundary } from '../Boundary';
import { Dialog } from '../Dialog';
import { LoadFailed } from '../record/Message';
import { Panel, PanelItem, PanelNote, PanelSearch, whenChanged } from '../Panel';
import { ResizeHandle } from '../ResizeHandle';

const Conversation = part(async () => ({ default: (await import('../chat/Conversation')).Conversation }));

const CONVERSATION_ID = '__CONVERSATION_ID__';

type Shown = { key: number; start: ConversationStart };

const wide = window.matchMedia('(min-width: 80rem)');
const watchWide = (changed: () => void) => {
    wide.addEventListener('change', changed);

    return () => wide.removeEventListener('change', changed);
};

const focusEditor = () => window.dispatchEvent(new CustomEvent('chat:focus-editor', { detail: { context: 'side-panel' } }));

// The assistant beside the page. It stays drawn after it is closed, so a reply that still runs is there on the next open.
export function ChatPanel() {
    const t = useStrings();
    const { frame, chatRecord } = useFramePage();
    const [isOpen, setIsOpen] = useState(false);
    const [client, setClient] = useState<ChatClient | null>(null);
    const [shown, setShown] = useState<Shown | null>(null);
    const [current, setCurrent] = useState<string | null>(null);
    const [failed, setFailed] = useState<{ id: string | null } | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);
    const isDocked = useSyncExternalStore(watchWide, () => wide.matches) && isOpen;
    const wanted = useRef(0);
    const openedFrom = useRef<Element | null>(null);
    const reading = useRef<Promise<ChatClient> | null>(null);
    const { url: page } = usePage();
    const isHome = useIsHome();
    const isChat = useIsChat();
    const hasOwnChat = isHome || isChat;

    const readClient = () =>
        (reading.current ??= request<ChatClient>(`${frame.url}/chat`).catch((failure: unknown) => {
            reading.current = null;

            throw failure;
        }));

    const readAhead = useEffectEvent(() => void readClient().catch(() => {}));

    // Read before the first open, so the words typed right after it have an editor to land in.
    useEffect(() => whenAtRest(() => readAhead()), []);

    const show = async (id: string | null) => {
        const key = ++wanted.current;

        openedFrom.current = document.activeElement;
        setFailed(null);

        try {
            const chat = await readClient();
            const saved = id === null ? { messages: [], hasMore: false, isTurnRunning: false, isSetup: false, proposal: null } : await request<Pick<ConversationStart, 'messages' | 'hasMore' | 'isTurnRunning' | 'isSetup' | 'proposal'>>(`${chat.settings.conversationsUrl}/${id}`);

            if (key === wanted.current) {
                setClient(chat);
                setCurrent(id);
                setShown({ key, start: { ...saved, context: 'side-panel', conversationId: id, userId: frame.user.id, model: chat.model } });
            }
        } catch {
            if (key === wanted.current) {
                setFailed({ id });
            }

            tellFailure();
        }
    };

    const open = (id: string | null = null) => {
        setIsOpen(true);

        if (id !== null ? id !== current : !shown) {
            void show(id);
        }
    };

    // A member who began to write somewhere else while the chat was read stays there.
    const takesFocus = () => document.activeElement === openedFrom.current || !isWriting(document.activeElement);

    const close = () => setIsOpen(false);
    const toggle = () => (isOpen ? close() : open());

    useWindowEvent<{ conversationId?: string } | null>('chat:open-panel', (detail) => open(detail?.conversationId));
    useWindowEvent('chat:toggle-panel', toggle);
    useWindowEvent('chat:close-panel', close);
    useWindowEvent('chat:close-side-panel', close);
    // The page of a chat and Home tell of their own chats too.
    useWindowEvent<{ id?: string; context?: string } | null>('chat:conversation-created', (begun) => begun?.id && begun.context === 'side-panel' && setCurrent(begun.id));

    useWindowKey((event) => {
        if ((event.metaKey || event.ctrlKey) && event.key === 'j') {
            event.preventDefault();
            toggle();
        } else if (isOpen && isEscape(event, '[data-chat-side-panel] .ProseMirror')) {
            event.preventDefault();
            close();
        }
    });

    useEffect(() => {
        if (isOpen) {
            focusEditor();
        }
    }, [isOpen]);

    // Home and the page of a chat show the assistant themselves.
    useEffect(() => {
        if (hasOwnChat) {
            close();
        }
    }, [hasOwnChat, page]);

    useLayoutEffect(() => {
        document.documentElement.classList.toggle('chat-docked', isDocked);

        return () => document.documentElement.classList.remove('chat-docked');
    }, [isDocked]);

    const remove = async () => {
        const id = current;

        setIsDeleting(false);

        try {
            await request(`${client!.settings.conversationsUrl}/${id}`, { method: 'DELETE' });
            announce('chat:conversation-deleted', { conversationId: id });
            announce('refresh-sidebar');
            void show(null);
        } catch {
            tellFailure();
        }
    };

    const fullPage = client && (current ? client.settings.conversationUrlTemplate.replace(CONVERSATION_ID, current) : client.newChatUrl);

    const waiting = failed ? <LoadFailed className="m-auto" onRetry={() => void show(failed.id)} /> : <Loader aria-label={t('chats.loading')} className="m-auto size-5 text-gray-400 motion-safe:animate-spin" />;

    return (
        <div
            role="dialog"
            aria-modal="false"
            aria-label={t('chats.panel')}
            tabIndex={-1}
            data-chat-side-panel=""
            className={cn(
                'fixed inset-y-0 right-0 z-50 w-full max-w-full outline-none max-sm:top-(--visible-top,0px) max-sm:bottom-(--keyboard-height,0px) motion-safe:transition-[translate,display] motion-safe:transition-discrete motion-safe:duration-200 motion-safe:ease-out sm:w-(--chat-panel-width)',
                isOpen ? 'flex starting:translate-x-full' : 'hidden translate-x-full',
            )}
        >
            {isOpen && <ResizeHandle storageKey="chat-panel-width" edge="start" label={t('chats.resize')} className="sm:block" />}
            <div className={cn('flex flex-1 flex-col overflow-hidden border-l border-(--border-default) bg-(--surface-page-bg)', !isDocked && 'shadow-(--shadow-dialog)')}>
                <div className="flex h-(--topbar-height) shrink-0 items-center justify-between gap-2 border-b border-(--border-subtle) px-4 max-sm:h-auto max-sm:pt-[calc(0.375rem+env(safe-area-inset-top))] max-sm:pb-1.5">
                    <div className="flex min-w-0 items-center gap-2">
                        <MessagesSquare className="size-4 shrink-0 text-primary-600 dark:text-primary-400" />
                        <h2 className="truncate text-sm font-semibold text-gray-900 dark:text-white">{t('assistant')}</h2>
                    </div>
                    <div className="flex shrink-0 items-center gap-0.5 max-sm:gap-1">
                        <History current={current} onPick={(id) => void show(id)} />
                        <DropdownMenu>
                            <DropdownMenuTrigger aria-label={t('chats.actions')} title={t('chats.actions')} className={HEADER_BUTTON}>
                                <EllipsisVertical />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-56" data-chat-actions-menu="">
                                {fullPage && (
                                    <DropdownMenuItem
                                        onClick={() => {
                                            close();
                                            goTo(fullPage, frame.reactPages);
                                        }}
                                    >
                                        <Maximize2 />
                                        {t('chats.full_page')}
                                    </DropdownMenuItem>
                                )}
                                {current && (
                                    <>
                                        <DropdownMenuItem onClick={() => copyText(current, t('chats.copied'))}>
                                            <Copy />
                                            {t('chats.copy_id')}
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem variant="destructive" onClick={() => setIsDeleting(true)}>
                                            <Trash />
                                            {t('chats.remove')}
                                        </DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <button type="button" aria-label={t('chats.close')} data-close-chat="" className={HEADER_BUTTON} onClick={close}>
                            <X />
                        </button>
                    </div>
                </div>
                <div className="flex min-h-0 flex-1 flex-col" data-chat-messages="">
                    <Boundary retryWith={shown}>
                        <Suspense fallback={waiting}>{client && shown ? <Conversation key={shown.key} client={client} start={shown.start} record={chatRecord} takesFocus={takesFocus} /> : waiting}</Suspense>
                    </Boundary>
                </div>
            </div>
            {isDeleting && <Dialog heading={t('chats.delete')} description={t('chats.delete_body')} submit={t('chats.delete')} tone="danger" onSubmit={() => void remove()} onClose={() => setIsDeleting(false)} />}
        </div>
    );
}

const HEADER_BUTTON = 'chat-icon-button aria-expanded:bg-(--surface-control-hover-bg) aria-expanded:text-gray-700 max-sm:size-11 dark:aria-expanded:text-gray-200 [&>svg]:size-4';

function History({ current, onPick }: { current: string | null; onPick: (id: string | null) => void }) {
    const t = useStrings();
    const { url } = useFramePage().frame;
    const [isOpen, setIsOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [chats, setChats] = useState<Chat[] | 'failed' | null>(null);
    const needle = search.trim().toLowerCase();
    const found = Array.isArray(chats) ? chats.filter(({ title }) => title.toLowerCase().includes(needle)) : [];

    const read = async () => {
        setIsOpen(true);
        setSearch('');
        setChats(null);
        setChats(await request<{ chats: Chat[] }>(`${url}/chats`).then(({ chats: read }) => read, () => 'failed' as const));
    };

    const pick = (id: string | null) => {
        setIsOpen(false);
        onPick(id);
    };

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen: () => void read(), onClose: () => setIsOpen(false) })}>
            <PopoverTrigger aria-label={t('chats.history')} title={t('chats.history')} className={HEADER_BUTTON}>
                <RotateCcwClock />
            </PopoverTrigger>
            <Panel title={t('chats.history_title')} align="end" sideOffset={6} onClose={() => setIsOpen(false)} className="w-80 overflow-hidden" data-history-menu="">
                <div className="-mx-1 -mt-1 mb-1 flex items-center gap-2 border-b border-(--border-subtle) pr-2">
                    <PanelSearch label={t('chats.search_history_label')} placeholder={t('chats.search_history')} onSearch={setSearch} className="m-0 flex-1 border-0" />
                    <button type="button" aria-label={t('chats.new')} title={t('chats.new')} className="chat-icon-button hover:text-primary-600 max-sm:size-11 dark:hover:text-primary-400 [&>svg]:size-4" onClick={() => pick(null)}>
                        <Plus />
                    </button>
                </div>
                <div className="max-h-72 min-h-0 overflow-y-auto max-sm:max-h-none">
                    {chats === null && <PanelNote role="status">{t('chats.loading')}</PanelNote>}
                    {chats === 'failed' && (
                        <PanelNote role="status" className="text-destructive">
                            {t('chats.failed')}
                        </PanelNote>
                    )}
                    {Array.isArray(chats) && found.length === 0 && <PanelNote role="status">{t(needle ? 'chats.no_matches' : 'chats.empty')}</PanelNote>}
                    {found.map(({ id, title }) => (
                        <PanelItem key={id} isChosen={id === current} aria-current={id === current || undefined} data-history-row="" onClick={() => pick(id)}>
                            <MessageSquare />
                            <span title={title} className="truncate">
                                {title}
                            </span>
                        </PanelItem>
                    ))}
                </div>
            </Panel>
        </Popover>
    );
}
