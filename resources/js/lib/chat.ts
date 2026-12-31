import { createContext, useContext } from 'react';
import type { Conversation, ConversationSettings } from '../../../packages/Chat/resources/js/chat/conversation';
import type { Models } from '../../../packages/Chat/resources/js/chat/model-picker';
import type { Host } from './script';
import type { Strings } from './strings';

export { conversation } from '../../../packages/Chat/resources/js/chat/conversation';
export { attributeIcon, recordChipIcon } from '../../../packages/Chat/resources/js/chat/icons';
export type * from '../../../packages/Chat/resources/js/chat/conversation';

// What every chat on the page starts from, read once when the first one opens.
export type ChatClient = {
    settings: ConversationSettings;
    models: Models;
    attachments: Record<string, unknown>;
    voice: Record<string, string> | null;
    messageEditor: Record<string, unknown>;
    prose: string;
    model: string;
    newChatUrl: string;
    proposalsUrl: string;
    imagesUrl: string;
    strings: Strings;
};

export type Chat = Conversation & Pick<Host, '$ref'> & { client: ChatClient };

export const ChatContext = createContext<Chat | null>(null);

export function useChat() {
    const chat = useContext(ChatContext);

    if (!chat) {
        throw new Error('A part of a chat stands outside one.');
    }

    return chat;
}
