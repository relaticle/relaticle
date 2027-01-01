import { useEffect, useRef, useState } from 'react';
import { cn } from 'cn';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { errorOf } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { EmailFields, Problem } from './EmailFields';
import { EmailFiles } from './EmailFiles';
import { EmailText } from './EmailText';
import { EmailTools } from './EmailTools';
import { MassRecipients } from './MassRecipients';
import { SendMissing } from './SendMissing';

type Props = { state: EmailState; email: OpenEmail; isInline?: boolean; canMassSend?: boolean; onDiscard: () => void };

// The email from its first field to Send. In the window the text scrolls. Under a message all of it is as tall as it needs.
export default function EmailForm({ state, email, isInline = false, canMassSend = false, onDiscard }: Props) {
    const t = useStrings();
    const form = useRef<HTMLDivElement>(null);
    const [isFormatting, setIsFormatting] = useState(false);
    const [isPicking, setIsPicking] = useState(false);
    const [isUploading, setIsUploading] = useState(false);
    const { draft, choices, client, errors, text } = email;
    const mailbox = choices.mailboxes.find(({ id }) => id === draft.accountId);
    const isMassSend = canMassSend && draft.isMassSend;
    const [startsAt] = useState(() => (draft.to.length === 0 && !draft.isMassSend ? '[data-composer-to] input' : draft.subject ? null : '#email-composer-subject'));

    useEffect(() => {
        if (startsAt) {
            form.current?.querySelector<HTMLElement>(startsAt)?.focus();
        }
    }, [startsAt]);

    if (mailbox?.grantUrl) {
        return <SendMissing email={mailbox.email} grantUrl={mailbox.grantUrl} />;
    }

    return (
        <div
            ref={form}
            data-formatting={isFormatting}
            data-picking-recipients={isPicking}
            className={isInline ? undefined : 'flex min-h-0 flex-1 flex-col in-data-[composer-window=minimized]:hidden'}
        >
            <div className={cn(!isInline && 'flex min-h-0 flex-1 overflow-hidden', isMassSend && 'max-md:flex-col max-md:overflow-y-auto')}>
                <div className={cn(!isInline && 'flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden', isMassSend && 'max-md:flex-none max-md:overflow-visible')}>
                    <EmailFields state={state} email={email} className={isInline ? 'px-4 sm:px-6' : 'px-4'} onPickRecipients={() => setIsPicking(true)} />
                    <div className={cn('email-composer-body-ctn px-4', isInline ? 'pb-2 sm:px-6' : 'min-h-0 flex-1 overflow-y-auto pb-3')}>
                        <EmailText
                            label={t('composer.fields.message')}
                            placeholder={t('composer.fields.body_placeholder')}
                            value={draft.bodyHtml}
                            round={text}
                            variables={client.variables}
                            signatures={choices.signatures}
                            imagesUrl={`${state.url}/images`}
                            autoFocus={startsAt === null}
                            onChange={(bodyHtml) => state.change({ bodyHtml })}
                            onUploading={setIsUploading}
                        />
                    </div>
                    <Problem className="px-4">{errors.bodyHtml}</Problem>
                    <EmailFiles state={state} email={email} />
                    <Problem className="px-4">{errorOf(errors, 'attachments') ?? errorOf(errors, 'files')}</Problem>
                </div>
                {isMassSend && <MassRecipients state={state} email={email} onBack={() => setIsPicking(false)} />}
            </div>
            <EmailTools
                state={state}
                email={email}
                canMassSend={canMassSend}
                isWaiting={isUploading}
                isFormatting={isFormatting}
                onFormat={() => setIsFormatting(!isFormatting)}
                onDiscard={onDiscard}
            />
        </div>
    );
}
