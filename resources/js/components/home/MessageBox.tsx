import { useEffect, useState } from 'react';
import { chatEditor } from '../../../../packages/Chat/resources/js/chat-editor';
import { modelPickerModule } from '../../../../packages/Chat/resources/js/chat/model-picker';
import { handOver, type Attachment, type ChatClient } from '../../lib/chat';
import { useFrame } from '../../lib/frame';
import { useScript } from '../../lib/script';
import { OwnStrings, useStrings } from '../../lib/strings';
import { goTo } from '../../lib/visits';
import { MessageBar } from '../chat/MessageBar';
import { MESSAGE_LENGTH } from '../chat/TextLength';

const CONTEXT = 'dashboard';

// The first message of a new chat. The page of the chat takes it over and sends it, so nobody waits for the server here.
export function MessageBox({ client, chatUrl }: { client: ChatClient; chatUrl: string }) {
    const t = useStrings();
    const { reactPages } = useFrame();
    const [hasFailed, setHasFailed] = useState(false);

    const chat = useScript(() => {
        const picker = modelPickerModule(client.models);

        return Object.assign(picker, {
            client,
            context: CONTEXT,
            conversationId: null,
            pendingAttachment: null as Attachment | null,
            selectedModel: picker.allowedModels.includes(client.model) && picker.modelOptions.some(({ value }) => value === client.model) ? client.model : 'auto',
        });
    });

    const editor = useScript(() => chatEditor({ ...client.messageEditor, onSubmit: () => send() }));

    useEffect(() => editor.refocus(), [editor]);

    const send = () => {
        const length = editor.text.trim().length;

        if ((length === 0 && !chat.pendingAttachment) || editor.text.length > MESSAGE_LENGTH) {
            return;
        }

        try {
            handOver({ document: editor.getDocument(), model: chat.selectedModel, attachment: chat.pendingAttachment });
        } catch {
            setHasFailed(true);

            return;
        }

        goTo(chatUrl, reactPages);
    };

    return (
        <form
            data-chat-context={CONTEXT}
            onSubmit={(event) => {
                event.preventDefault();
                send();
            }}
        >
            <OwnStrings value={client.strings}>
                <MessageBar chat={chat} editor={editor} mount={editor.$ref('editor')} />
            </OwnStrings>
            {hasFailed && (
                <p role="alert" className="mt-2 text-xs text-red-600 dark:text-red-400">
                    {t('home.not_saved')}
                </p>
            )}
        </form>
    );
}
