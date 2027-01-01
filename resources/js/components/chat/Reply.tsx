import { cn } from 'cn';
import { Globe, ListChecks, RefreshCw, ThumbsDown, ThumbsUp } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import { useChat, type Message } from '../../lib/chat';
import { useStrings } from '../../lib/strings';
import { DisplayBlock } from './Blocks';
import { IconButton, Notice, Working } from './parts';
import { Receipt } from './Receipts';
import { CopyButton } from './UserMessage';

type Props = { message: Message; index: number };

export function Reply({ message, index, isGrouped }: Props & { isGrouped: boolean }) {
    const chat = useChat();
    const t = useStrings();
    const isWorking = index === chat.messages.length - 1 && chat.isStreaming && chat.currentToolStatus !== null;

    if (!message.rendered && !message.content && !message.streamError && !isWorking) {
        return null;
    }

    const tools = message.rendered ? chat.toolTrace(message) : [];
    const sources = message.sources ?? [];
    const receipts = chat.proposalGroups(message).filter((group) => group.actions.some((action) => action.status !== 'pending' || chat.hasItemResults(action)));
    const isDrawn = message.content || !message.rendered || chat.displayBlocks(message).length > 0 || isWorking;

    return (
        <div data-assistant-bubble="" data-grouped={isGrouped ? '' : undefined} className="flex flex-col items-start gap-chat-part">
            {tools.length > 0 && (
                <p data-tool-trace="" className="chat-caption">
                    <ListChecks aria-hidden="true" />
                    <span className="truncate">{tools.join(' · ')}</span>
                </p>
            )}
            {isDrawn && (
                <div
                    title={message.created_at ? t('message.completed', { time: new Date(message.created_at).toLocaleString(document.documentElement.lang || undefined) }) : undefined}
                    className="w-full min-w-0"
                >
                    {message.rendered ? (
                        <div className="flex flex-col gap-3">
                            {chat.messageSegments(message).map((segment, place) => (segment.type === 'html' ? <Prose key={place} html={segment.html} isSettled /> : <DisplayBlock key={place} message={message} block={segment.block} />))}
                        </div>
                    ) : (
                        <>
                            {message.content && <Prose html={chat.streamingHtml(message)} />}
                            {isWorking && (
                                <div role="status">
                                    <Working className={cn('py-1', message.content && 'mt-2')} />
                                </div>
                            )}
                        </>
                    )}
                </div>
            )}
            {sources.length > 0 && (
                <div data-web-sources="" role="group" aria-label={t('message.sources')} className="flex w-full flex-wrap items-center gap-1.5">
                    <span className="chat-caption">{t('message.sources')}</span>
                    {sources.map((source) => {
                        const label = chat.sourceLabel(sources, source);

                        return (
                            <a key={source.url} data-web-source="" href={source.url} target="_blank" rel="noopener noreferrer" title={source.title || source.url} aria-label={label} className="chat-chip">
                                <Globe aria-hidden="true" />
                                <span className="chat-chip-label">{label}</span>
                            </a>
                        );
                    })}
                </div>
            )}
            {message.streamError && <Failure message={message} index={index} />}
            {receipts.length > 0 && (
                <div className="w-full space-y-3">
                    {receipts.map((group) => (
                        <Receipt key={group.key} group={group} />
                    ))}
                </div>
            )}
            {message.content && <Actions message={message} index={index} />}
            {message.feedbackPanelOpen && <Feedback message={message} />}
        </div>
    );
}

function Prose({ html, isSettled = false }: { html: string; isSettled?: boolean }) {
    const chat = useChat();
    const text = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        if (isSettled) {
            chat.decorateReply(text.current!);
        }
    }, [chat, html, isSettled]);

    return <div ref={text} className={chat.client.prose} dangerouslySetInnerHTML={{ __html: html }} />;
}

function Failure({ message, index }: Props) {
    const chat = useChat();
    const t = useStrings();
    const canRetry = message.retryable && !chat.isStreaming && !chat.rateLimit && chat.canRetryTurn(index);

    return (
        <Notice role="alert" className="items-center max-sm:w-full max-sm:flex-wrap sm:max-w-[85%]">
            <span className="flex-1 [overflow-wrap:anywhere] max-sm:basis-[calc(100%-2rem)]">{message.streamError}</span>
            {canRetry && (
                <button type="button" data-retry-button="" className="chat-button chat-button-primary -my-0.5" onClick={() => void chat.retryTurn(message)}>
                    {t('message.retry')}
                </button>
            )}
            {canRetry && message.retryOnAuto && (
                <button
                    type="button"
                    data-retry-on-auto-button=""
                    className="chat-button -my-0.5 whitespace-nowrap"
                    onClick={() => {
                        chat.selectModel('auto');
                        void chat.retryTurn(message);
                    }}
                >
                    {t('message.retry_auto')}
                </button>
            )}
        </Notice>
    );
}

function Actions({ message, index }: Props) {
    const chat = useChat();
    const t = useStrings();
    const rating = message.feedback?.rating;

    return (
        <div className={cn('chat-actions opacity-0 transition group-hover/message:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100', !message.rendered && 'invisible')}>
            <CopyButton message={message} />
            {!chat.isStreaming && chat.hasUserPrompt(index) && !chat.precedingPromptHasAttachment(index) && (
                <IconButton
                    label={chat.regenerateButtonLabel(index)}
                    data-regenerate-button=""
                    disabled={!chat.canRegenerate(index) || chat.rateLimit !== null}
                    onClick={() => void chat.regenerateMessage(index)}
                >
                    <RefreshCw aria-hidden="true" />
                </IconButton>
            )}
            {message.id && (
                <span className="flex items-center gap-0.5">
                    <IconButton label={t('message.good')} aria-pressed={rating === 'up'} className={cn(rating === 'up' && 'text-green-600 dark:text-green-400')} onClick={() => void chat.rateMessage(message, 'up')}>
                        <ThumbsUp aria-hidden="true" />
                    </IconButton>
                    <IconButton label={t('message.bad')} aria-pressed={rating === 'down'} className={cn(rating === 'down' && 'text-red-600 dark:text-red-400')} onClick={() => void chat.rateMessage(message, 'down')}>
                        <ThumbsDown aria-hidden="true" />
                    </IconButton>
                </span>
            )}
        </div>
    );
}

function Feedback({ message }: { message: Message }) {
    const chat = useChat();
    const t = useStrings();

    return (
        <div className="chat-block w-full max-w-[85%] p-3">
            <p className="text-xs font-medium text-gray-700 dark:text-gray-300">{t('feedback.title')}</p>
            <div className="mt-2 flex flex-wrap gap-1.5">
                {chat.feedbackCategories.map(({ value, label }) => {
                    const isPicked = message.feedbackCategory === value;

                    return (
                        <button key={value} type="button" aria-pressed={isPicked} className="chat-chip" onClick={() => (message.feedbackCategory = isPicked ? null : value)}>
                            {label}
                        </button>
                    );
                })}
            </div>
            <textarea
                defaultValue={message.feedbackComment}
                rows={2}
                maxLength={1000}
                placeholder={t('feedback.placeholder')}
                aria-label={t('feedback.details')}
                className="chat-input-frame mt-2 block w-full resize-none rounded-chat-control px-2.5 py-1.5 text-xs text-gray-900 placeholder:text-gray-400 focus:ring-0 focus:outline-none dark:text-gray-100"
                onChange={(event) => (message.feedbackComment = event.target.value)}
            />
            <div className="mt-2 flex justify-end gap-2">
                <button type="button" className="chat-button" onClick={() => (message.feedbackPanelOpen = false)}>
                    {t('feedback.skip')}
                </button>
                <button type="button" className="chat-button chat-button-primary" onClick={() => void chat.submitFeedbackDetail(message)}>
                    {t('feedback.submit')}
                </button>
            </div>
        </div>
    );
}
