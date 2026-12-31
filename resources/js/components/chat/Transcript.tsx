import { cn } from 'cn';
import { ArrowDown, CornerDownRight, RefreshCw, Sparkles } from 'lucide-react';
import { useChat, type NextStep } from '../../lib/chat';
import { useStrings } from '../../lib/strings';
import { UserMessage } from './UserMessage';
import { Reply } from './Reply';
import { Markup, Notice, Working } from './parts';

export function Transcript() {
    const chat = useChat();
    const t = useStrings();
    const { messages, isStreaming } = chat;
    const isEmpty = messages.length === 0 && !isStreaming;
    const offersNextSteps = !chat.hasPendingProposal && !isStreaming && chat.nextSteps.length > 0;

    return (
        <div
            ref={chat.$ref('messages')}
            role="log"
            aria-live={isStreaming ? 'off' : 'polite'}
            aria-relevant="additions text"
            aria-atomic="false"
            className="relative flex-1 overflow-y-auto px-4 pt-6 pb-7"
            onScroll={() => chat.trackScrollPosition()}
        >
            {isEmpty && (
                <div className="flex h-full items-center justify-center px-6">
                    <div className="mx-auto max-w-md text-center">
                        <div className="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-primary-50 text-primary-600 dark:bg-primary-900/20 dark:text-primary-400">
                            <Sparkles className="size-6" />
                        </div>
                        <h2 className="text-base font-semibold text-gray-900 dark:text-white">{t('transcript.empty')}</h2>
                        <p data-chat-empty-greeting="" className="mt-1 text-sm text-balance text-gray-500 dark:text-gray-400">
                            {t(chat.pageContext ? 'transcript.greeting_record' : 'transcript.greeting')}
                        </p>
                    </div>
                </div>
            )}

            <div aria-hidden="true" className="sticky top-2 z-20 flex h-0 items-start justify-center">
                {chat.stickyDateLabel && (
                    <span className="inline-flex h-7 items-center rounded-full border border-(--border-default) bg-(--surface-elevated-bg) px-3 text-xs font-medium text-gray-700 shadow-(--shadow-popover) motion-safe:animate-in motion-safe:fade-in-0 dark:text-gray-200">
                        {chat.stickyDateLabel}
                    </span>
                )}
            </div>
            <div ref={chat.$ref('topSentinel')} aria-hidden="true" className="-mb-px h-px" />

            <div ref={chat.$ref('messageColumn')} className={cn('mx-auto flex max-w-3xl flex-col space-y-chat-turn', !chat.anchorKey && !isEmpty && 'min-h-full', !isEmpty && !offersNextSteps && 'pb-chat-turn')}>
                {chat.hasMoreMessages && (
                    <div className="flex justify-center py-2">
                        <button
                            type="button"
                            disabled={chat.loadingEarlier}
                            className="chat-button chat-button-secondary rounded-full disabled:cursor-wait"
                            onClick={() => void chat.loadEarlier()}
                        >
                            {chat.loadingEarlier && <RefreshCw className="size-3 motion-safe:animate-spin" aria-hidden="true" />}
                            <span>{t(chat.loadingEarlier ? 'transcript.loading_earlier' : 'transcript.load_earlier')}</span>
                        </button>
                    </div>
                )}
                {messages.map((message, index) => (
                    <Turn key={message.clientKey} index={index} />
                ))}
                {chat.showThinkingIndicator() && (
                    <div role="status" aria-label={t('transcript.is_thinking')} className="flex justify-start">
                        <Working className="py-2 text-gray-600 dark:text-gray-300" />
                    </div>
                )}
                {offersNextSteps && <NextSteps />}
            </div>

            <div ref={chat.$ref('anchorReserve')} aria-hidden="true" className="[overflow-anchor:none]" />

            <div className="sticky bottom-3 z-20 flex h-0 items-end justify-center">
                {!chat.pinnedToBottom && (
                    <button
                        type="button"
                        aria-label={t('transcript.to_latest')}
                        title={t('transcript.to_latest')}
                        className="chat-icon-button size-8 rounded-full border border-(--border-default) bg-(--surface-elevated-bg) text-gray-600 shadow-(--shadow-popover) hover:border-(--border-strong) hover:bg-(--surface-elevated-bg) hover:text-gray-900 motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-bottom-1 dark:text-gray-300 dark:hover:text-white [&>svg]:size-4"
                        onClick={() => chat.jumpToLatest()}
                    >
                        <ArrowDown aria-hidden="true" />
                    </button>
                )}
            </div>
        </div>
    );
}

function Turn({ index }: { index: number }) {
    const chat = useChat();
    const message = chat.messages[index]!;
    const { daySeparator, grouped } = chat.decorations(index);
    const isNextGrouped = index + 1 < chat.messages.length && chat.decorations(index + 1).grouped;

    return (
        <div data-message-id={message.id} data-client-key={message.clientKey} className={cn('group/message -mx-3 rounded-xl px-3', isNextGrouped && 'mb-1', message.id && message.id === chat.highlightedMessageId && 'bg-primary-50 dark:bg-primary-500/10')}>
            {daySeparator && (
                <div data-day-separator="" className="mb-4 flex justify-center">
                    <span className="rounded-full border border-(--surface-card-border) bg-(--surface-card-bg) px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300">{daySeparator}</span>
                </div>
            )}
            {message.role === 'user' && <UserMessage message={message} index={index} isGrouped={grouped} />}
            {message.role === 'assistant' && <Reply message={message} index={index} isGrouped={grouped} />}
            {message.paywall && (
                <div className="flex justify-start">
                    <Notice icon={false} className="max-w-[85%]">
                        <Sparkles aria-hidden="true" />
                        <div className="flex min-w-0 flex-col gap-1.5">
                            <h4 className="font-semibold">{message.paywall.heading}</h4>
                            <p>{message.paywall.body}</p>
                            {message.paywall.action_url && (
                                <a href={message.paywall.action_url} className="chat-button chat-button-primary mt-1 self-start">
                                    {message.paywall.action_label}
                                </a>
                            )}
                        </div>
                    </Notice>
                </div>
            )}
        </div>
    );
}

const STEP = 'group/step chat-line text-gray-500 dark:text-gray-400';
const STEP_ICON = 'text-gray-400 transition group-hover/step:text-primary-500 dark:text-gray-500';

function NextSteps() {
    const chat = useChat();
    const t = useStrings();
    const isSetup = chat.showsSetupButtons();

    return (
        <div
            role="group"
            aria-label={t('transcript.next_steps')}
            style={isSetup ? undefined : { marginTop: 'auto' }}
            className={cn(
                'flex flex-col items-start gap-0.5 motion-safe:animate-in motion-safe:duration-(--duration-base) motion-safe:ease-(--ease-out-expo) motion-safe:fade-in-0 motion-safe:slide-in-from-bottom-1',
                isSetup ? 'pt-0' : 'pt-5',
            )}
        >
            {chat.nextSteps.map((step) => (
                <Step key={step.id ?? step.prompt ?? step.url} step={step} isSetup={isSetup} />
            ))}
        </div>
    );
}

function Step({ step, isSetup }: { step: NextStep; isSetup: boolean }) {
    const chat = useChat();
    const t = useStrings();
    const icon = isSetup ? <Markup html={chat.setupButtonIcons[step.icon ?? ''] ?? ''} aria-hidden="true" className={cn('contents', STEP_ICON)} /> : <CornerDownRight aria-hidden="true" className={cn('size-4 shrink-0', STEP_ICON)} />;
    const label = <span className="truncate">{step.label}</span>;

    if (!isSetup || step.kind !== 'link') {
        return (
            <button type="button" data-next-step="" className={STEP} onClick={() => chat.sendNextStep(step)}>
                {icon}
                {label}
            </button>
        );
    }

    const link = chat.nextStepLink(step);

    return (
        link && (
            <a data-next-step="" href={link.href} className={STEP} {...(link.external && { target: '_blank', rel: 'noopener noreferrer' })}>
                {icon}
                {label}
                {link.external && <span className="sr-only">{t('transcript.new_tab')}</span>}
            </a>
        )
    );
}
