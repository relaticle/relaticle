import { Head, router, usePage } from '@inertiajs/react';
import { RotateCcwClock, SquarePen } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Conversation } from '../../components/chat/Conversation';
import { FrameLink } from '../../components/frame/FrameLink';
import { barButton, TopbarSlot } from '../../components/PageHeading';
import { hasHandedOver, type ChatClient, type ConversationStart } from '../../lib/chat';
import { useFramePage } from '../../lib/frame';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';

type ChatPage = {
    client: ChatClient;
    // Null in the history of the browser, for a chat that began on the page of a new one.
    start: ConversationStart | null;
    title: string;
    urls: { home: string; new: string };
};

export default function Show() {
    const t = useStrings();
    const { client, start, title: opened, urls } = usePage<ChatPage>().props;
    const { chatRecord } = useFramePage();
    const [shown, setShown] = useState({ key: 0, start });
    const [conversation, setConversation] = useState(start?.conversationId ?? null);
    const [title, setTitle] = useState(opened);

    // A chat starts on Home. Only a phone, whose tab this is, a link with a prompt and the box on Home open an empty one.
    const [belongsHome] = useState(() => start !== null && start.conversationId === null && !start.prompt && !isPhone() && !hasHandedOver());

    useEffect(() => {
        if (belongsHome) {
            router.visit(urls.home, { replace: true });
        }
    }, []);

    // The browser went back to the chat as it was then.
    useEffect(
        () =>
            router.on('navigate', ({ detail }) => {
                if (detail.type === 'history') {
                    router.reload({
                        only: ['start', 'title'],
                        onSuccess: (page) => {
                            const read = page.props as unknown as ChatPage;

                            setTitle(read.title);
                            setConversation(read.start?.conversationId ?? null);
                            setShown(({ key }) => ({ key: key + 1, start: read.start }));
                        },
                    });
                }
            }),
        [],
    );

    useWindowEvent<{ conversationId: string; title: string }>('chat:renamed', (renamed) => {
        if (renamed.conversationId === conversation) {
            setTitle(renamed.title);
        }
    });

    if (belongsHome) {
        return <Head title={title} />;
    }

    return (
        <div
            data-slot="chat-page"
            className="h-full max-sm:h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-top)-max(env(safe-area-inset-bottom),var(--keyboard-height,0px)))]"
        >
            <Head title={title} />
            <TopbarSlot>
                <h1 title={title} className="min-w-0 truncate">
                    {title}
                </h1>
                <div className="-mr-3 ml-auto flex shrink-0 items-center sm:hidden">
                    <Button variant="ghost" aria-haspopup="dialog" aria-label={t('chat.history')} className={barButton} onClick={() => window.dispatchEvent(new CustomEvent('chat:open-all-chats'))}>
                        <RotateCcwClock />
                    </Button>
                    {conversation && (
                        <FrameLink href={urls.new} aria-label={t('chat.new')} className={buttonVariants({ variant: 'ghost', className: barButton })}>
                            <SquarePen />
                        </FrameLink>
                    )}
                </div>
            </TopbarSlot>
            {shown.start && (
                <Conversation key={shown.key} client={client} start={shown.start} record={chatRecord} page={{ onBegun: setConversation, newChatUrl: isPhone() ? urls.new : urls.home }} />
            )}
        </div>
    );
}
