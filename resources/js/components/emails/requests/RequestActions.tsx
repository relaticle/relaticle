import { cn } from 'cn';
import { useState, type ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { ask } from '../../../lib/ask';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import type { RequestRow } from './types';
import type { AccessRequests } from './useAccessRequests';

// The reader of the Inbox opens the email, wherever it is asked from.
const tellInbox = (event: string, detail: object) => window.dispatchEvent(new CustomEvent(event, { detail }));

export function RequestActions({ row, change, className }: { row: RequestRow; change: AccessRequests['change']; className?: string }) {
    const t = useStrings();
    const text = (key: string) => t(`requests.actions.${key}`);
    const [isSharing, setIsSharing] = useState(false);
    const { id, emailId, can, approval, question } = row;

    const share = async () => {
        setIsSharing(true);

        try {
            await change(row, { method: 'PUT', body: { decision: 'approved' } });
        } catch {
            tellFailure();
        } finally {
            setIsSharing(false);
        }
    };

    const askToDeny = () =>
        ask({
            title: text('deny.modal_heading'),
            body: question ?? undefined,
            submit: text('deny.modal_submit_label'),
            run: () => change(row, { method: 'PUT', body: { decision: 'denied' } }),
        });

    const askToCancel = () =>
        ask({
            title: text('cancel.modal_heading'),
            body: question ?? undefined,
            submit: text('cancel.modal_submit_label'),
            keep: text('cancel.keep'),
            tone: 'danger',
            run: () => change(row, { method: 'DELETE' }),
        });

    return (
        <div className={cn('flex flex-wrap items-center gap-x-3', className)}>
            {can.open && (can.review ? <Action onClick={() => tellInbox('review-email-access', { requestId: id })}>{approval}</Action> : <Action onClick={() => tellInbox('open-email-from-access-request', { emailId })}>{text('open_email')}</Action>)}
            {can.askAgain && <Action onClick={() => tellInbox('request-email-access', { emailId })}>{t('retry')}</Action>}
            {can.share && (
                <Action disabled={isSharing} focusableWhenDisabled onClick={() => void share()}>
                    {approval}
                </Action>
            )}
            {can.deny && (
                <Action className="text-gray-700 dark:text-gray-200" onClick={askToDeny}>
                    {text('deny.label')}
                </Action>
            )}
            {can.cancel && (
                <Action className="text-danger-600 dark:text-danger-400" onClick={askToCancel}>
                    {text('cancel.label')}
                </Action>
            )}
        </div>
    );
}

const Action = ({ className, ...props }: ComponentProps<typeof Button>) => <Button variant="link" className={cn('h-8 px-0 max-sm:relative max-sm:z-1 max-sm:h-11', className as string)} {...props} />;
