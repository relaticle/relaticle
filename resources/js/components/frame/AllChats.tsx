import { Dialog as DialogPrimitive } from '@base-ui/react/dialog';
import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { MessageSquare, Plus, RefreshCw, SquarePen, Trash, X } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { useFrame, type Chat } from '../../lib/frame';
import { request } from '../../lib/http';
import { avoidsSearchFocus } from '../../lib/screen';
import { useSidebar } from '../../lib/sidebar';
import { useStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';
import { ChatName, DeleteChat } from './Chats';

const TYPING_PAUSE = 250;

const ROW_BUTTON = 'chat-icon-button absolute inset-y-0 my-auto size-8 max-sm:size-11 text-gray-500 pointer-fine:opacity-0 pointer-fine:group-hover/chat:opacity-100 pointer-fine:focus-visible:opacity-100';

// Every saved chat, in a panel that slides out beside the sidebar.
export function AllChats() {
    const t = useStrings();
    const { isWide, isOpen: isSidebarOpen } = useSidebar();
    const [isOpen, setIsOpen] = useState(false);
    const panel = useRef<HTMLDivElement>(null);
    const path = usePage().url.split('?')[0];

    useEffect(() => setIsOpen(false), [path]);
    useWindowEvent('chat:open-all-chats', () => setIsOpen(true));
    useWindowEvent('chat:close-all-chats', () => setIsOpen(false));

    return (
        <DialogPrimitive.Root open={isOpen} onOpenChange={setIsOpen}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Popup
                    ref={panel}
                    data-chat-all-chats-panel=""
                    initialFocus={() => (avoidsSearchFocus() ? panel.current : panel.current?.querySelector('input'))}
                    className={cn(
                        'fixed inset-y-0 left-0 z-50 flex w-90 max-w-full flex-col overflow-hidden border-r border-(--border-default) bg-(--surface-page-bg) text-foreground shadow-(--shadow-dialog) outline-none max-sm:w-full motion-safe:transition motion-safe:duration-200 motion-safe:ease-out data-ending-style:-translate-x-full data-starting-style:-translate-x-full',
                        isWide && (isSidebarOpen ? 'left-(--sidebar-width)' : 'left-(--sidebar-collapsed-width)'),
                    )}
                >
                    <DialogPrimitive.Title className="sr-only">{t('chats.all')}</DialogPrimitive.Title>
                    <List onLeave={() => setIsOpen(false)} />
                </DialogPrimitive.Popup>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}

function List({ onLeave }: { onLeave: () => void }) {
    const t = useStrings();
    const { url, tabs } = useFrame();
    const [search, setSearch] = useState('');
    const [chats, setChats] = useState<Chat[] | null>(null);
    const [state, setState] = useState<'reading' | 'read' | 'failed'>('reading');
    const [renamed, setRenamed] = useState<string | null>(null);
    const [deleted, setDeleted] = useState<Chat | null>(null);
    const asked = useRef<AbortController | null>(null);

    const read = async () => {
        asked.current?.abort();

        const own = new AbortController();

        asked.current = own;
        setState('reading');

        try {
            const { chats: found } = await request<{ chats: Chat[] }>(`${url}/chats?q=${encodeURIComponent(search.trim())}`, { signal: own.signal });

            setChats(found);
            setState('read');
        } catch {
            if (!own.signal.aborted) {
                setState('failed');
            }
        }
    };

    const readSoon = useEffectEvent(() => setTimeout(() => void read(), chats === null ? 0 : TYPING_PAUSE));

    useEffect(() => {
        const timer = readSoon();

        return () => clearTimeout(timer);
    }, [search]);

    useEffect(() => () => asked.current?.abort(), []);

    useWindowEvent('chat:conversation-created', () => void read());
    useWindowEvent('chat:conversation-deleted', () => void read());
    useWindowEvent('chat:conversation-renamed', () => void read());

    return (
        <>
            <div className="flex h-(--topbar-height) shrink-0 items-center justify-between border-b border-(--border-subtle) px-4 max-sm:h-auto max-sm:pt-[calc(0.375rem+env(safe-area-inset-top))] max-sm:pb-1.5">
                <h3 className="text-sm font-semibold text-gray-900 dark:text-white">{t('chats.title')}</h3>
                <div className="flex items-center gap-0.5 max-sm:gap-1">
                    {tabs[0] && (
                        <a href={tabs[0].url} aria-label={t('chats.new')} title={t('chats.new')} className="chat-icon-button hover:text-primary-600 max-sm:size-11 dark:hover:text-primary-400" onClick={onLeave}>
                            <Plus />
                        </a>
                    )}
                    <button type="button" aria-label={t('chats.close_all')} className="chat-icon-button max-sm:size-11" onClick={onLeave}>
                        <X />
                    </button>
                </div>
            </div>
            <div className="relative border-b border-(--border-subtle) px-3 py-2">
                <input
                    type="search"
                    placeholder={t('chats.search')}
                    aria-label={t('chats.search_label')}
                    className="chat-input-frame w-full rounded-chat-control px-2.5 py-1.5 pe-8 text-sm text-gray-900 placeholder-gray-400 focus:ring-0 focus:outline-none max-sm:text-base dark:text-white"
                    onChange={(event) => setSearch(event.target.value)}
                />
                {state === 'reading' && chats !== null && <RefreshCw aria-hidden="true" className="absolute end-5 top-1/2 size-3.5 -translate-y-1/2 text-gray-400 motion-safe:animate-spin" />}
            </div>
            <ul className="flex-1 overflow-y-auto p-1">
                {state === 'failed' && (
                    <li>
                        <p role="status" className="px-4 py-3 text-xs text-destructive">
                            {t('chats.failed')}
                        </p>
                    </li>
                )}
                {state === 'read' && chats?.length === 0 && (
                    <li>
                        <p role="status" className="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">
                            {t(search.trim() ? 'chats.no_matches' : 'chats.empty')}
                        </p>
                    </li>
                )}
                {chats?.map((chat) => (
                    <li key={chat.id} className="group/chat relative">
                        {renamed === chat.id ? (
                            <ChatName chat={chat} onDone={() => setRenamed(null)} />
                        ) : (
                            <>
                                <a href={chat.url} className="chat-menu-row max-sm:min-h-12 max-sm:text-base" onClick={onLeave}>
                                    <MessageSquare className="size-4 shrink-0 text-gray-400" />
                                    <span title={chat.title} className="truncate pe-20">
                                        {chat.title}
                                    </span>
                                </a>
                                <button
                                    type="button"
                                    aria-label={t('chats.rename')}
                                    title={t('chats.rename')}
                                    className={cn(ROW_BUTTON, 'end-12 hover:text-primary-600 max-sm:end-11 dark:hover:text-primary-400')}
                                    onClick={() => setRenamed(chat.id)}
                                >
                                    <SquarePen />
                                </button>
                                <button
                                    type="button"
                                    aria-label={t('chats.delete')}
                                    title={t('chats.delete')}
                                    className={cn(ROW_BUTTON, 'end-3 hover:text-danger-600 max-sm:end-0 dark:hover:text-danger-400')}
                                    onClick={() => setDeleted(chat)}
                                >
                                    <Trash />
                                </button>
                            </>
                        )}
                    </li>
                ))}
            </ul>
            {deleted && <DeleteChat chat={deleted} onClose={() => setDeleted(null)} />}
        </>
    );
}
