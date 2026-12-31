import type { Attachment } from './conversation';

export type ChatAttachment = {
    attachment: Attachment | null;
    uploading: boolean;
    attachError: string | null;
    pick(): void;
    remove(): Promise<void>;
    onFileChosen(event: { target: HTMLInputElement }): void;
};

export function chatAttachment(options: { context: string; findConversation?: () => { conversationId: string | null } | null; [option: string]: unknown }): ChatAttachment;
