import { createContext, useContext } from 'react';
import type { Attachment, Conversation, ConversationSettings, ConversationStart as Start } from '../../../packages/Chat/resources/js/chat/conversation';
import type { Models } from '../../../packages/Chat/resources/js/chat/model-picker';
import type { ProposalAnswer } from './proposal';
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

// The card that waits for a decision comes with the chat, so it stands there from the first look.
export type ConversationStart = Start & { proposal: ProposalAnswer | null };

export type Chat = Conversation & Pick<Host, '$ref' | '$refs'> & { client: ChatClient; proposal: ProposalAnswer | null };

const HANDED_OVER = 'chat:bootstrap';

// A message written on Home waits here for the page of the chat, which sends it.
export const handOver = (message: { document: unknown; model: string; attachment: Attachment | null }) => sessionStorage.setItem(HANDED_OVER, JSON.stringify(message));

export const hasHandedOver = () => {
    try {
        return sessionStorage.getItem(HANDED_OVER) !== null;
    } catch {
        return false;
    }
};

export const ChatContext = createContext<Chat | null>(null);

export function useChat() {
    const chat = useContext(ChatContext);

    if (!chat) {
        throw new Error('A part of a chat stands outside one.');
    }

    return chat;
}
