import { router } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { useEffect } from 'react';
import { announce } from '../../../../packages/Chat/resources/js/chat/events';
import { useChat } from '../../lib/chat';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { goTo } from '../../lib/visits';
import { useWindowEvent, useWindowKey } from '../../lib/window-event';
import { Finder } from './Finder';

const SHORTEST_SEARCH = 2;

// What a chat can do only on its own page: the address, the switcher (Cmd+O) and the search in it (Cmd+F).
export function PageTools({ newChatUrl, onBegun }: { newChatUrl: string; onBegun: (id: string) => void }) {
    const chat = useChat();
    const { reactPages } = useFrame();

    useWindowKey((event) => chat.onChatPageKeydown(event));

    // The first message gave the chat its address. What the browser keeps of the page is still the empty one, and a list of
    // chats asked for before that has changed never reaches the page.
    useWindowEvent<{ id?: string } | null>('chat:conversation-created', (begun) => {
        if (begun?.id && begun.id === chat.conversationId) {
            onBegun(begun.id);
            router.replace({
                url: window.location.pathname,
                preserveState: true,
                preserveScroll: true,
                props: (props) => ({ ...props, start: null }),
                onFinish: () => announce('refresh-sidebar'),
            });
        }
    });

    useWindowEvent<{ conversationId?: string } | null>('chat:conversation-deleted', (deleted) => {
        if (deleted?.conversationId && deleted.conversationId === chat.conversationId) {
            goTo(newChatUrl, reactPages);
        }
    });

    // A chat that was open before shows at once, while its page loads.
    useEffect(() => {
        let left: { id: string | null; url: string } | null = null;

        const stops = [
            router.on('start', ({ detail: { visit } }) => {
                const id = chat.conversationId;

                if (visit.method === 'get' && !visit.prefetch && visit.only.length === 0 && chat.leaveFor(visit.url)) {
                    left = { id, url: visit.url.href };
                }
            }),
            router.on('finish', ({ detail: { visit } }) => {
                if (left?.url === visit.url.href && !visit.completed) {
                    chat.switchConversation(left.id);
                    left = null;
                }
            }),
        ];

        return () => stops.forEach((stop) => stop());
    }, [chat]);

    return (
        <>
            <Switcher />
            <MessageSearch />
        </>
    );
}

function Switcher() {
    const chat = useChat();
    const t = useStrings();
    const found = chat.filteredSwitcherItems();

    return (
        <Finder
            name="chat-switcher"
            isOpen={chat.switcherOpen}
            title={t('switcher.title')}
            label={t('switcher.search')}
            placeholder={t('switcher.placeholder')}
            results={t('switcher.results')}
            input={chat.$ref('switcherSearch')}
            query={chat.switcherQuery}
            onQuery={(query) => {
                chat.switcherQuery = query;
                chat.switcherActiveIndex = 0;
            }}
            note={
                (chat.switcherLoading && { text: t('finder.loading') }) ||
                (chat.switcherError && { text: t('switcher.failed'), isError: true }) ||
                (found.length === 0 && { text: t(chat.switcherQuery.trim() ? 'finder.no_matches' : 'switcher.empty') }) ||
                null
            }
            items={found.map((item) => ({ key: item.id, text: item.title || t('switcher.untitled'), onPick: () => chat.openSwitcherItem(item) }))}
            active={chat.switcherActiveIndex}
            onActive={(index) => (chat.switcherActiveIndex = index)}
            onClose={() => chat.closeSwitcher()}
        />
    );
}

function MessageSearch() {
    const chat = useChat();
    const t = useStrings();
    const notice = chat.messageSearchNotice();
    const isShort = chat.searchQuery.trim().length < SHORTEST_SEARCH;

    return (
        <>
            <Finder
                name="chat-message-search"
                isOpen={chat.searchOpen}
                title={t('search.title')}
                label={t('search.title')}
                placeholder={t('search.placeholder')}
                results={t('search.results')}
                input={chat.$ref('messageSearchInput')}
                query={chat.searchQuery}
                onQuery={(query) => {
                    chat.searchQuery = query;
                    chat.onMessageSearchInput();
                }}
                note={
                    (notice && { text: notice }) ||
                    (chat.searchLoading && { text: t('finder.loading') }) ||
                    (chat.searchError && { text: t('search.failed'), isError: true }) ||
                    (chat.searchResults.length === 0 && { text: t(isShort ? 'search.too_short' : 'finder.no_matches') }) ||
                    null
                }
                items={chat.searchResults.map((match) => ({ key: match.message_id, text: match.snippet, isLong: true, onPick: () => void chat.jumpToMessage(match.message_id) }))}
                active={chat.searchActiveIndex}
                onActive={(index) => (chat.searchActiveIndex = index)}
                onClose={() => chat.closeMessageSearch()}
            />
            {chat.searchJumping && (
                <div role="status" aria-live="polite" className="pointer-events-none fixed inset-x-0 top-4 z-60 flex justify-center">
                    <span className="inline-flex items-center gap-2 rounded-full border border-(--border-default) bg-(--surface-elevated-bg) px-3 py-1.5 text-xs font-medium text-gray-700 shadow-(--shadow-popover) dark:text-gray-200">
                        <RefreshCw aria-hidden="true" className="size-3.5 motion-safe:animate-spin" />
                        {t('transcript.loading_earlier')}
                    </span>
                </div>
            )}
        </>
    );
}
