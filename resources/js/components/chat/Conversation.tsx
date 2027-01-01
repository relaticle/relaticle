import { useEffect, useEffectEvent, useRef, type ComponentProps } from 'react';
import { ChatContext, conversation, type Chat, type ChatClient, type ComposerEditor, type ConversationStart } from '../../lib/chat';
import { useFrame } from '../../lib/frame';
import { useScript } from '../../lib/script';
import { OwnStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { goTo } from '../../lib/visits';
import { useWindowEvent } from '../../lib/window-event';
import { Composer } from './Composer';
import { PageTools } from './PageTools';
import { Transcript } from './Transcript';

export type PageRecord = { type: string | null; id: string | null; label: string | null };

type Props = {
    client: ChatClient;
    start: ConversationStart;
    record: PageRecord;
    // Set where the chat has a page of its own.
    page?: ComponentProps<typeof PageTools>;
    takesFocus?: () => boolean;
};

export function Conversation({ client, start, record, page, takesFocus }: Props) {
    const { reactPages } = useFrame();
    const editor = useRef<ComposerEditor | null>(null);
    const shownRecord = useRef(record.id);
    const chat: Chat & { $ref: Chat['$ref'] } = useScript(() =>
        Object.assign(
            conversation({
                settings: client.settings,
                models: client.models,
                start: { ...start, pageContext: record },
                findEditor: () => editor.current,
                visit: (url) => goTo(url, reactPages),
                tellFailure,
            }),
            { client, proposal: start.proposal },
        ),
    );

    useEffect(() => {
        chat.pageContextLabel = record.label;

        if (shownRecord.current === record.id) {
            return;
        }

        shownRecord.current = record.id;
        chat.pageContext = record.type && record.id ? { type: record.type, id: record.id } : null;
        chat.pageContextDismissed = false;
        chat.pageContextConsumed = false;
    }, [chat, record]);

    // The page of a chat raises no keyboard on a touch screen. A panel the member opened does.
    const focusWhenDrawn = useEffectEvent(() => {
        if (!takesFocus) {
            editor.current?.refocus();
        } else if (takesFocus()) {
            editor.current?.focus();
        }
    });

    useEffect(() => focusWhenDrawn(), [chat]);

    useWindowEvent<{ context?: string } | null>('chat:focus-editor', (detail) => {
        if (detail?.context === chat.context) {
            editor.current?.focus();
        }
    });

    return (
        <ChatContext value={chat}>
            <OwnStrings value={client.strings}>
                <div
                    ref={chat.$ref('root')}
                    data-chat-context={chat.context}
                    className="relative flex h-full flex-col bg-(--surface-canvas-bg)"
                    onKeyDown={(event) => event.currentTarget.contains(event.target as Node) && chat.onChatRootKeydown(event)}
                >
                    <Transcript />
                    <div className="relative bg-(--surface-page-bg) px-4 pb-4 before:pointer-events-none before:absolute before:inset-x-0 before:-top-5 before:h-5 before:bg-linear-to-t before:from-(--surface-page-bg) before:to-transparent">
                        <div className="mx-auto max-w-3xl pt-2">
                            <Composer editorRef={editor} />
                        </div>
                    </div>
                    {page && <PageTools {...page} />}
                </div>
            </OwnStrings>
        </ChatContext>
    );
}
