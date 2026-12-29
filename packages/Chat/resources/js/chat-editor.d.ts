import type { ComposerEditor } from './chat/conversation';

export type ChatEditor = ComposerEditor & { text: string; dictating: boolean; insertText(text: string): void };

export function chatEditor(options: { onSubmit?: () => void; onChange?: (change: { document: unknown; text: string }) => void; onArrowUp?: () => void; [option: string]: unknown }): ChatEditor;
