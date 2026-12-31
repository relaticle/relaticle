import { cn } from 'cn';
import { ArrowUp, Mic, Paperclip, RefreshCw, Square, X } from 'lucide-react';
import '../../../../packages/Chat/resources/css/chat-editor.css';
import type { ChatEditor } from '../../../../packages/Chat/resources/js/chat-editor';
import { chatAttachment } from '../../../../packages/Chat/resources/js/chat/attachment';
import type { ModelPicker as ModelPickerState } from '../../../../packages/Chat/resources/js/chat/model-picker';
import { voiceRecorder } from '../../../../packages/Chat/resources/js/chat/voice';
import type { Attachment, ChatClient } from '../../lib/chat';
import { useScript } from '../../lib/script';
import { useCounted, useStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';
import { ModelPicker } from './ModelPicker';
import { IconButton, Notice } from './parts';
import { MESSAGE_LENGTH, TextLength } from './TextLength';

type Box = ModelPickerState & { client: ChatClient; context: string; conversationId: string | null; pendingAttachment: Attachment | null };
type Props = { chat: Box; editor: ChatEditor; mount: (element: HTMLElement | null) => void; isBlocked?: boolean; onStop?: () => void };

// Where a message is typed: the editor over the file, the model, the microphone and the button that sends or stops.
export function MessageBar({ chat, editor, mount, isBlocked = false, onStop }: Props) {
    const t = useStrings();
    const { voice } = chat.client;
    const recorder = useScript(() => voiceRecorder({ ...voice, findEditor: () => editor }));
    const { recording, transcribing } = recorder;
    const length = editor.text.length;
    const isBlank = editor.text.trim() === '' && !chat.pendingAttachment;
    const makesRoomForMic = voice !== null && isBlank;

    return (
        <div data-chat-composer="" className="chat-input-frame relative rounded-chat-bubble">
            <div ref={mount} className="relative" />
            <div className="flex items-center gap-2 px-3 pb-2">
                <Attach chat={chat} />
                <div className="ms-auto flex items-center gap-1.5">
                    <TextLength length={length} />
                    <ModelPicker picker={chat} />
                    {recording && (
                        <span aria-hidden="true" className="text-[length:var(--text-micro)] font-medium text-red-600 tabular-nums dark:text-red-400">
                            {recorder.recordingElapsed()}
                        </span>
                    )}
                    {voice && (!onStop || recording || transcribing) && (
                        <button
                            type="button"
                            disabled={transcribing}
                            aria-pressed={recording}
                            aria-busy={transcribing}
                            aria-label={t(recording ? 'composer.stop_recording' : 'composer.record')}
                            title={t(recording ? 'composer.stop_recording' : 'composer.record')}
                            className={cn(
                                'chat-composer-button disabled:cursor-progress',
                                recording && 'bg-red-100 text-red-600 hover:bg-red-200 dark:bg-red-500/20 dark:text-red-400 dark:hover:bg-red-500/30',
                                !recording && isBlank && 'bg-primary-600 text-white hover:bg-primary-700',
                                !recording && !isBlank && 'text-gray-500 hover:bg-(--surface-control-hover-bg) hover:text-gray-900 dark:text-gray-400 dark:hover:text-white',
                            )}
                            onClick={() => void recorder.toggleRecording()}
                        >
                            {transcribing ? <RefreshCw className="size-4 motion-safe:animate-spin" aria-hidden="true" /> : <Mic className={cn('size-4', recording && 'motion-safe:animate-pulse')} aria-hidden="true" />}
                        </button>
                    )}
                    {recorder.voiceError && <Problem text={recorder.voiceError} className="start-0" onDismiss={() => (recorder.voiceError = null)} />}
                    {onStop ? (
                        <button
                            type="button"
                            aria-label={t('composer.stop')}
                            className="chat-composer-button bg-gray-900 text-white hover:bg-gray-700 dark:bg-gray-200 dark:text-gray-900 dark:hover:bg-gray-300"
                            onClick={onStop}
                        >
                            <Square className="size-3 fill-current" aria-hidden="true" />
                        </button>
                    ) : (
                        <div className={cn('flex shrink-0 justify-end transition-[width,margin] duration-200 ease-out motion-reduce:transition-none', makesRoomForMic ? 'invisible -ms-1.5 w-0' : 'w-7 max-sm:w-10')}>
                            <button
                                type="submit"
                                aria-label={t('composer.send')}
                                disabled={isBlank || length > MESSAGE_LENGTH || isBlocked || recording || transcribing}
                                className={cn(
                                    'chat-composer-button origin-right bg-primary-600 text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:bg-gray-200 disabled:text-gray-400 dark:disabled:bg-gray-700 dark:disabled:text-gray-500',
                                    makesRoomForMic ? 'scale-0 opacity-0' : 'scale-100 opacity-100 transition duration-200 ease-out motion-reduce:transition-none',
                                )}
                            >
                                <ArrowUp className="size-4" />
                            </button>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

function Attach({ chat }: Pick<Props, 'chat'>) {
    const t = useStrings();
    const counted = useCounted();
    const file = useScript(() => chatAttachment({ ...chat.client.attachments, context: chat.context, findConversation: () => chat }));
    const { attachment, uploading, attachError } = file;

    useWindowEvent<{ context: string; attachment: Attachment | null }>('chat:attachment-changed', (changed) => {
        if (changed.context === chat.context) {
            chat.pendingAttachment = changed.attachment;
        }
    });

    return (
        <div ref={file.$ref('root')} data-chat-attachment="" className="flex items-center gap-1.5">
            <input
                ref={file.$ref('fileInput')}
                type="file"
                accept=".csv,.txt,.md,text/csv,text/plain,text/markdown"
                tabIndex={-1}
                aria-hidden="true"
                data-chat-attachment-input=""
                className="sr-only"
                onChange={(event) => file.onFileChosen(event)}
            />
            <button
                type="button"
                disabled={uploading}
                aria-busy={uploading}
                aria-label={t('composer.attach')}
                title={t('composer.attach')}
                className="chat-composer-button text-gray-500 hover:bg-(--surface-control-hover-bg) hover:text-gray-900 disabled:cursor-progress dark:text-gray-400 dark:hover:text-white"
                onClick={() => file.pick()}
            >
                {uploading ? <RefreshCw className="size-4 motion-safe:animate-spin" aria-hidden="true" /> : <Paperclip className="size-4" aria-hidden="true" />}
            </button>
            {attachment && (
                <div data-chat-attachment-chip="" className="chat-chip absolute start-0 bottom-full mb-2">
                    <Paperclip aria-hidden="true" />
                    <span className="chat-chip-label">{attachment.name}</span>
                    {attachment.kind !== 'text' && <span className="shrink-0 text-gray-500 dark:text-gray-400">{counted('composer.rows', attachment.row_count)}</span>}
                    <IconButton label={t('composer.detach')} data-chat-attachment-remove="" className="-my-2 -me-1.5 size-8 rounded-full [&>svg]:size-3" onClick={() => void file.remove()}>
                        <X aria-hidden="true" />
                    </IconButton>
                </div>
            )}
            {attachError && <Problem text={attachError} className="end-0" onDismiss={() => (file.attachError = null)} />}
        </div>
    );
}

function Problem({ text, className, onDismiss }: { text: string; className: string; onDismiss: () => void }) {
    const t = useStrings();

    return (
        <Notice tone="error" icon={false} role="alert" className={cn('absolute bottom-full mb-2 items-center py-1 pe-1', className)}>
            <span>{text}</span>
            <IconButton label={t('composer.dismiss')} className="text-current hover:text-current" onClick={onDismiss}>
                <X aria-hidden="true" />
            </IconButton>
        </Notice>
    );
}
