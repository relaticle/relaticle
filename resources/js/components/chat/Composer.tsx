import { X } from 'lucide-react';
import type { RefObject } from 'react';
import { chatEditor } from '../../../../packages/Chat/resources/js/chat-editor';
import { useChat, type ComposerEditor } from '../../lib/chat';
import { useScript } from '../../lib/script';
import { useStrings } from '../../lib/strings';
import { MessageBar } from './MessageBar';
import { PathIcon } from '../PathIcon';
import { IconButton, Notice } from './parts';
import { Proposal } from './Proposal';

export function Composer({ editorRef }: { editorRef: RefObject<ComposerEditor | null> }) {
    const chat = useChat();
    const editor = useScript(() =>
        chatEditor({
            ...chat.client.messageEditor,
            onSubmit: () => void chat.sendMessage(),
            onArrowUp: () => chat.maybeEditLastUserMessage(),
            onChange: (change) => {
                chat.input = change.text;
                chat.saveDraft(change);
            },
        }),
    );

    editorRef.current = editor;

    return (
        <>
            <Proposal />
            <TooFast />
            {!chat.hasPendingProposal && <AboutRecord />}
            <form
                hidden={chat.hasPendingProposal}
                onSubmit={(event) => {
                    event.preventDefault();
                    void chat.sendMessage();
                }}
            >
                <MessageBar chat={chat} editor={editor} mount={editor.$ref('editor')} isBlocked={chat.rateLimit !== null} onStop={chat.isStreaming ? () => void chat.cancelStream() : undefined} />
            </form>
        </>
    );
}

function TooFast() {
    const chat = useChat();
    const t = useStrings();

    if (!chat.rateLimit) {
        return null;
    }

    return (
        <Notice icon={false} className="mb-2 items-center justify-between gap-3 py-1 pe-1">
            <span role="status" className="sr-only">
                {t('composer.too_fast')}
            </span>
            <span aria-hidden="true">
                <span>{t('composer.too_fast_wait', { seconds: `${chat.rateLimit.secondsLeft}s` })}</span>
                {chat.currentPlanLabel && <span className="text-amber-700/70 dark:text-amber-300/70">{` · ${t('composer.plan', { plan: chat.currentPlanLabel })}`}</span>}
            </span>
            <button
                type="button"
                className="chat-button text-current hover:bg-amber-100 hover:text-current dark:text-current dark:hover:bg-amber-400/20"
                onClick={() => chat.clearRateLimit()}
            >
                {t('message.cancel')}
            </button>
        </Notice>
    );
}

// The record the assistant takes as "this". It goes along only while this shows.
function AboutRecord() {
    const chat = useChat();
    const t = useStrings();
    const label = chat.pageContextLabel;

    if (!chat.pageContext || !label || chat.pageContextDismissed || chat.pageContextConsumed) {
        return null;
    }

    return (
        <div className="mb-2 flex items-center gap-1.5 text-xs">
            <span data-page-context="" className="chat-chip">
                <PathIcon d={chat.pageContextIconPath()} className="size-3 shrink-0 text-gray-400 dark:text-gray-500" />
                <span title={label} className="chat-chip-label">
                    {label}
                </span>
                <IconButton label={t('composer.forget', { label })} title={undefined} className="-my-1 -me-1 size-5 rounded-full [&>svg]:size-3" onClick={() => (chat.pageContextDismissed = true)}>
                    <X aria-hidden="true" />
                </IconButton>
            </span>
        </div>
    );
}
