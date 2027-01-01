import { usePage } from '@inertiajs/react';
import { Suspense, useEffect, useEffectEvent, useState } from 'react';
import { writeAddress } from '../../lib/address';
import { NOTIFICATIONS_CHANGED, tellRequestsChanged } from '../../lib/emails';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { part } from '../../lib/part';
import { OwnStrings, type Strings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import type { AccessForm } from './types';

const Reader = part(async () => ({ default: (await import('./Reader')).Reader }));
const RequestDialog = part(async () => ({ default: (await import('./RequestDialog')).RequestDialog }));

type Opened = { id: string; request?: string; form?: AccessForm; strings: Strings };

const EMAIL = 'email';
const REVIEWED = 'reviewEmail';

const tellNotificationsChanged = () => window.dispatchEvent(new CustomEvent(NOTIFICATIONS_CHANGED));

// What the rows of the Inbox open and do. They name their wishes with an event, as the notifications store it.
export function InboxEmails() {
    const { url, strings } = useFrame();
    const { url: address } = usePage();
    const [opened, setOpened] = useState<Opened | null>(null);

    const close = () => {
        setOpened(null);
        writeAddress({ [EMAIL]: null, [REVIEWED]: null });
    };

    const open = async (about: 'email' | 'request' | 'access', id: string) => {
        try {
            const answer = await request<Opened | { notice: Toast }>(`${url}/inbox-emails/${about}/${id}`);

            if ('notice' in answer) {
                close();
                showToast(answer.notice);
                tellRequestsChanged();
            } else {
                setOpened(answer);
            }
        } catch {
            tellFailure();
        }
    };

    const change = async (path: string, method: 'POST' | 'DELETE', body?: object) => {
        try {
            showToast(await request<Toast>(`${url}/${path}`, { method, body }));
            tellNotificationsChanged();
        } catch {
            tellFailure();
        }
    };

    const openAsked = useEffectEvent((about: 'email' | 'request', id: string) => void open(about, id));

    // The mail about a request links here.
    useEffect(() => {
        const { searchParams } = new URL(address, window.location.origin);
        const request = searchParams.get(REVIEWED);
        const email = searchParams.get(EMAIL);

        if (request) {
            openAsked('request', request);
        } else if (email) {
            openAsked('email', email);
        } else {
            setOpened(null);
        }
    }, [address]);

    useWindowEvent<{ emailId: string }>('open-email-from-access-request', ({ emailId }) => void open('email', emailId));
    useWindowEvent<{ requestId: string }>('review-email-access', ({ requestId }) => void open('request', requestId));
    useWindowEvent<{ emailId: string }>('request-email-access', ({ emailId }) => void open('access', emailId));
    useWindowEvent<{ emailId: string }>('undo-queued-send', ({ emailId }) => void change(`composer/emails/${emailId}`, 'DELETE'));
    useWindowEvent<{ accountId: string; batchId: string }>('retry-mailbox-history-import', ({ accountId, batchId }) => void change(`mailboxes/${accountId}/retry`, 'POST', { batchId }));

    if (!opened) {
        return null;
    }

    const { id, form, request: reviewed } = opened;
    const email = `${url}/emails/${id}`;

    return (
        <OwnStrings value={{ ...strings, ...opened.strings }}>
            <Suspense>{form ? <RequestDialog url={email} form={form} onSent={tellRequestsChanged} onClose={close} /> : <Reader key={id} url={email} id={id} request={reviewed} onClose={close} />}</Suspense>
        </OwnStrings>
    );
}
