import { router } from '@inertiajs/react';
import { Ellipsis, MessageSquare, SquarePen, Trash } from 'lucide-react';
import { useRef, useState } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { announce } from '../../../../packages/Chat/resources/js/chat/events';
import { isCurrent, useFramePage, type Chat } from '../../lib/frame';
import { request } from '../../lib/http';
import { isDrawn } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { goTo } from '../../lib/visits';
import { useWindowEvent, useWindowKey } from '../../lib/window-event';
import { Dialog } from '../Dialog';
import { SidebarGroup } from './SidebarGroup';
import { RowMenuButton, SidebarRow } from './SidebarRow';

const TITLE_LENGTH = 255;
const TAKES_KEYS = 'input, textarea, select, [contenteditable=true], [role=dialog], [role=alertdialog], [role=menu], [role=listbox], .fi-modal';

const readChats = () => router.reload({ only: ['chats'] });

export function Chats({ isRail, onLeave }: { isRail: boolean; onLeave: () => void }) {
    const t = useStrings();
    const { chats } = useFramePage();
    const [deleted, setDeleted] = useState<Chat | null>(null);

    useWindowEvent('refresh-sidebar', readChats);

    const openAll = () => {
        onLeave();
        window.dispatchEvent(new CustomEvent('chat:open-all-chats'));
    };

    return (
        <>
            <SidebarGroup label={t('chats.title')} isRail={isRail}>
                {!isRail && chats.items.map((chat) => <ChatRow key={chat.id} chat={chat} onDelete={() => setDeleted(chat)} />)}
                {!isRail && chats.hasMore && (
                    <li>
                        <SidebarRow isQuiet icon={<Ellipsis />} label={t('chats.all')} aria-label={t('chats.open_all')} onClick={openAll} />
                    </li>
                )}
                {!isRail && chats.items.length === 0 && (
                    <li>
                        <p role="status" className="px-3 py-2 text-xs text-gray-500 dark:text-gray-400">
                            {t('chats.empty')}
                        </p>
                    </li>
                )}
            </SidebarGroup>
            {deleted && <DeleteChat chat={deleted} onClose={() => setDeleted(null)} />}
        </>
    );
}

// One letter opens a new chat, the next one or the one before, while nothing on the page takes the key itself.
export function useChatKeys() {
    const { frame, chats } = useFramePage();
    const open = chats.items.findIndex(({ url }) => isCurrent(url));
    const pages: Record<string, string | undefined> = { n: frame.tabs[0]?.url, j: chats.items[Math.min(chats.items.length - 1, open + 1)]?.url, k: chats.items[Math.max(0, open - 1)]?.url };

    useWindowKey((event) => {
        const page = pages[event.key];
        const isTaken = event.target instanceof Element && event.target.closest(TAKES_KEYS);

        if (page && !isTaken && !event.metaKey && !event.ctrlKey && !event.altKey && !event.shiftKey && ![...document.querySelectorAll('[data-chat-side-panel]')].some(isDrawn) && !document.querySelector('.fi-modal-open')) {
            event.preventDefault();
            goTo(page, frame.reactPages);
        }
    });
}

function ChatRow({ chat, onDelete }: { chat: Chat; onDelete: () => void }) {
    const t = useStrings();
    const [isRenaming, setIsRenaming] = useState(false);

    if (isRenaming) {
        return (
            <li>
                <ChatName chat={chat} onDone={() => setIsRenaming(false)} />
            </li>
        );
    }

    const menu = (
        <DropdownMenu>
            <DropdownMenuTrigger render={<RowMenuButton label={t('chats.actions')} />} />
            <DropdownMenuContent align="end" finalFocus={() => document.querySelector<HTMLElement>('[data-chat-name]') ?? true}>
                <DropdownMenuItem onClick={() => setIsRenaming(true)}>
                    <SquarePen />
                    {t('chats.rename')}
                </DropdownMenuItem>
                <DropdownMenuItem variant="destructive" onClick={onDelete}>
                    <Trash />
                    {t('chats.delete')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );

    return (
        <li>
            <SidebarRow isQuiet isActive={isCurrent(chat.url)} icon={<MessageSquare />} label={chat.title} href={chat.url} menu={menu} />
        </li>
    );
}

export function ChatName({ chat, onDone }: { chat: Chat; onDone: () => void }) {
    const t = useStrings();
    const [title, setTitle] = useState(chat.title);
    const isDone = useRef(false);

    const save = async () => {
        const wanted = title.trim();

        if (isDone.current) {
            return;
        }

        isDone.current = true;

        if (wanted && wanted !== chat.title) {
            try {
                const saved = await request<{ conversation_id: string; title: string }>(chat.renameUrl, { method: 'POST', body: { title: wanted } });
                const detail = { conversationId: saved.conversation_id, title: saved.title };

                window.dispatchEvent(new CustomEvent('chat:renamed', { detail }));
                announce('chat:conversation-renamed', detail);

                return router.reload({ only: ['chats'], onFinish: onDone });
            } catch {
                tellFailure();
            }
        }

        onDone();
    };

    return (
        <form
            className="px-3 py-0.5"
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
        >
            <input
                type="text"
                autoFocus
                data-chat-name=""
                value={title}
                maxLength={TITLE_LENGTH}
                aria-label={t('chats.rename')}
                className="h-7 w-full rounded-md border border-border bg-popover px-2 py-0 text-sm text-foreground shadow-xs outline-none focus:border-input focus:ring-0 max-lg:pointer-coarse:h-11"
                onFocus={(event) => event.target.select()}
                onChange={(event) => setTitle(event.target.value)}
                onBlur={() => void save()}
                onKeyDown={(event) => {
                    if (event.key === 'Escape') {
                        event.stopPropagation();
                        isDone.current = true;
                        onDone();
                    }
                }}
            />
        </form>
    );
}

export function DeleteChat({ chat, onClose }: { chat: Chat; onClose: () => void }) {
    const t = useStrings();
    const [busy, setBusy] = useState(false);

    const remove = async () => {
        setBusy(true);

        try {
            await request(chat.deleteUrl, { method: 'DELETE' });
            announce('chat:conversation-deleted', { conversationId: chat.id });
            readChats();
        } catch {
            tellFailure();
        }

        onClose();
    };

    return <Dialog heading={t('chats.delete')} description={t('chats.delete_body')} submit={t('chats.delete')} tone="danger" busy={busy} onSubmit={() => void remove()} onClose={onClose} />;
}
