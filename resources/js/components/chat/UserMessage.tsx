import { cn } from 'cn';
import { AtSign, Check, Copy, FileText, SquarePen, Table, TriangleAlert } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { useChat, type Message } from '../../lib/chat';
import { useStrings } from '../../lib/strings';
import { IconButton, Markup } from './parts';

export const MESSAGE_LENGTH = 5000;

const sentAt = (message: Message) => (message.created_at ? new Date(message.created_at).toLocaleString(document.documentElement.lang || undefined) : undefined);

export function UserMessage({ message, index, isGrouped }: { message: Message; index: number; isGrouped: boolean }) {
    const chat = useChat();
    const { attachment, page_context: record } = message;

    return (
        <div data-user-bubble="" data-grouped={isGrouped} data-send-state={message.sendState ?? 'sent'} className="flex justify-end">
            <div className={cn('flex flex-col items-end gap-1', message.editing ? 'w-full max-w-full' : 'max-w-[85%]')}>
                {message.editing ? (
                    <EditBox message={message} index={index} />
                ) : (
                    <>
                        {attachment && (
                            <div
                                data-user-attachment=""
                                title={sentAt(message)}
                                className={cn('flex max-w-full items-center gap-2.5 rounded-chat-bubble bg-gray-100 px-3 py-2 dark:bg-white/10', !chat.showsTextBubble(message) && 'rounded-br-md')}
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-chat-control bg-(--surface-elevated-bg) text-gray-500 ring-1 ring-(--border-default) dark:text-gray-300">
                                    {attachment.kind === 'text' ? <FileText className="size-4" aria-hidden="true" /> : <Table className="size-4" aria-hidden="true" />}
                                </span>
                                <span className="flex min-w-0 flex-col text-start">
                                    <span className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">{attachment.name}</span>
                                    {attachment.kind !== 'text' && <span className="text-xs text-gray-500 dark:text-gray-400">{chat.attachmentRowLabel(attachment.row_count)}</span>}
                                </span>
                            </div>
                        )}
                        {chat.showsTextBubble(message) && (
                            <div
                                data-user-text=""
                                title={sentAt(message)}
                                className="rounded-chat-bubble rounded-br-md bg-gray-100 px-4 py-2.5 text-sm [overflow-wrap:anywhere] break-words text-gray-900 dark:bg-white/10 dark:text-gray-100"
                            >
                                <Markup html={chat.renderMessageContent(message)} className="whitespace-pre-wrap" />
                            </div>
                        )}
                        {record && (
                            <a href={record.url || '#'} className={cn('chat-chip', !record.url && 'pointer-events-none')}>
                                <AtSign aria-hidden="true" />
                                <span className="chat-chip-label">{record.label}</span>
                            </a>
                        )}
                        {message.sendState === 'failed' && <NotSent message={message} />}
                        <Actions message={message} index={index} />
                    </>
                )}
            </div>
        </div>
    );
}

function NotSent({ message }: { message: Message }) {
    const chat = useChat();
    const t = useStrings();

    return (
        <div role="alert" className="flex items-center gap-1 text-[length:var(--text-micro)] text-red-500 dark:text-red-400">
            <TriangleAlert className="size-3 shrink-0" aria-hidden="true" />
            <span>{t('message.not_sent')}</span>
            <button
                type="button"
                data-resend-button=""
                disabled={chat.isStreaming}
                className="chat-link text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300"
                onClick={() => void chat.resendMessage(message)}
            >
                {t('message.resend')}
            </button>
        </div>
    );
}

export function CopyButton({ message }: { message: Message }) {
    const chat = useChat();

    return (
        <IconButton label={chat.copyButtonLabel(message)} data-copy-button="" onClick={() => void chat.copyMessage(message)}>
            {chat.copiedKey === message.clientKey ? <Check aria-hidden="true" className="text-green-600 dark:text-green-400" /> : <Copy aria-hidden="true" />}
        </IconButton>
    );
}

function Actions({ message, index }: { message: Message; index: number }) {
    const chat = useChat();
    const canEdit = chat.canEdit(index) && chat.rateLimit === null;

    return (
        <div className={cn('chat-actions chat-actions-end opacity-0 transition group-hover/message:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100', chat.isStreaming && 'invisible')}>
            <CopyButton message={message} />
            {!message.attachment && (
                <IconButton label={chat.editButtonLabel(index)} data-edit-button="" disabled={!canEdit} onClick={() => chat.startEdit(message, index)}>
                    <SquarePen aria-hidden="true" />
                </IconButton>
            )}
        </div>
    );
}

function EditBox({ message, index }: { message: Message; index: number }) {
    const chat = useChat();
    const t = useStrings();
    const box = useRef<HTMLTextAreaElement>(null);
    const [text, setText] = useState(message.editText ?? '');

    useLayoutEffect(() => {
        box.current!.focus();
        box.current!.setSelectionRange(text.length, text.length);
        // Only the first draw takes the focus.
    }, []);

    useLayoutEffect(() => chat.autosize(box.current!), [chat, text]);

    const isTooLong = text.length > MESSAGE_LENGTH;
    const canSave = text.trim() !== '' && !isTooLong && !chat.isStreaming && chat.rateLimit === null;

    return (
        <div className="w-full">
            <div className="chat-input-frame ms-auto grid w-fit max-w-full min-w-[12rem] rounded-chat-bubble">
                <textarea
                    ref={box}
                    id={`chat-edit-${index}`}
                    value={text}
                    rows={1}
                    cols={1}
                    maxLength={MESSAGE_LENGTH}
                    aria-label={t('message.edit')}
                    style={{ maxHeight: 200 }}
                    className="col-start-1 row-start-1 block min-h-[28px] w-full resize-none rounded-chat-bubble border-0 bg-transparent px-4 py-3 text-sm leading-6 text-gray-900 placeholder:text-gray-400 focus:ring-0 focus:outline-none dark:text-gray-100"
                    onChange={(event) => {
                        setText(event.target.value);
                        message.editText = event.target.value;
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            event.preventDefault();
                            chat.cancelEdit(message);
                        } else if (event.key === 'Enter' && !event.shiftKey) {
                            event.preventDefault();
                            void chat.saveEdit(message, index);
                        }
                    }}
                />
                <span aria-hidden="true" className="invisible col-start-1 row-start-1 max-h-0 overflow-hidden px-4 py-3 text-sm leading-6 [overflow-wrap:anywhere] whitespace-pre-wrap">
                    {`${text} `}
                </span>
            </div>
            <div className="mt-2 flex items-center justify-between gap-2">
                <TextLength length={text.length} />
                <div className="flex gap-2">
                    <button type="button" className="chat-button" onClick={() => chat.cancelEdit(message)}>
                        {t('message.cancel')}
                    </button>
                    <button type="button" disabled={!canSave} className="chat-button chat-button-primary" onClick={() => void chat.saveEdit(message, index)}>
                        {t('message.save')}
                    </button>
                </div>
            </div>
        </div>
    );
}

// Shows once the text nears its limit.
export function TextLength({ length }: { length: number }) {
    const isShown = length > MESSAGE_LENGTH - 1000;

    return (
        <span
            aria-live="polite"
            className={cn(
                'text-[length:var(--text-micro)] tabular-nums',
                length > MESSAGE_LENGTH ? 'text-red-600 dark:text-red-400' : length > MESSAGE_LENGTH - 100 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400',
            )}
        >
            {isShown && `${length.toLocaleString()} / ${MESSAGE_LENGTH.toLocaleString()}`}
        </span>
    );
}
