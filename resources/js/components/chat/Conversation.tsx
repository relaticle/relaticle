import { useEffect, useRef } from 'react';
import { ChatContext, conversation, type Chat, type ChatClient, type ComposerEditor, type ConversationStart } from '../../lib/chat';
import { useScript } from '../../lib/script';
import { OwnStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';
import { Composer } from './Composer';
import { Transcript } from './Transcript';

export type PageRecord = { type: string | null; id: string | null; label: string | null };

export function Conversation({ client, start, record }: { client: ChatClient; start: ConversationStart; record: PageRecord }) {
    const editor = useRef<ComposerEditor | null>(null);
    const shownRecord = useRef(record.id);
    const chat: Chat & { $ref: Chat['$ref'] } = useScript(() =>
        Object.assign(conversation({ settings: client.settings, models: client.models, start: { ...start, pageContext: record }, findEditor: () => editor.current }), { client }),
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

    useEffect(() => editor.current?.focus(), []);

    useWindowEvent<{ context?: string } | null>('chat:focus-editor', (detail) => {
        if (detail?.context === chat.context) {
            editor.current?.focus();
        }
    });

    return (
        <ChatContext value={chat}>
            <OwnStrings value={client.strings}>
                <div ref={chat.$ref('root')} data-chat-context={chat.context} className="relative flex h-full flex-col bg-(--surface-canvas-bg)">
                    <Transcript />
                    <div className="relative bg-(--surface-page-bg) px-4 pb-4 before:pointer-events-none before:absolute before:inset-x-0 before:-top-5 before:h-5 before:bg-linear-to-t before:from-(--surface-page-bg) before:to-transparent">
                        <div className="mx-auto max-w-3xl pt-2">
                            <Composer editorRef={editor} />
                        </div>
                    </div>
                </div>
            </OwnStrings>
        </ChatContext>
    );
}
