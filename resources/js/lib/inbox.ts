import { useCallback, useEffect, useRef, useState } from 'react';
import type { Tone } from '../components/ToneBadge';
import { useFrame } from './frame';
import { request } from './http';
import { tellFailure } from './toast';
import { useWindowEvent } from './window-event';

const READ_EVERY = 120_000;
const SENT = '.database-notifications.sent';

export type InboxAction = { label: string; url: string | null; isNewTab: boolean; event: string | null; data: object; to: string | null; marksRead: boolean };
export type InboxNotification = {
    id: string;
    title: string;
    body: string | null;
    at: string | null;
    age: string | null;
    image: string | null;
    icon: string;
    tone: Tone;
    isUnread: boolean;
    main: InboxAction | null;
    isHint: boolean;
    actions: InboxAction[];
};
export type InboxRequest = {
    id: string;
    kind: string;
    title: string;
    body: string | null;
    image: string | null;
    at: string;
    age: string;
    expires: string | null;
    detail: string;
    primary: string | null;
    reviewEvent: string | null;
    outcome: { label: string; icon: string; isGood: boolean } | null;
};
type Panel = {
    unread: number;
    pending: number;
    newest: string | null;
    label: string;
    announcement: string | null;
    days: { name: string; label: string; rows: InboxNotification[] }[];
    older: string | null;
    requests: InboxRequest[];
    history: { url: string; label: string }[];
    settingsUrl: string;
    channel: string;
};
type Channel = { listen(event: string, heard: () => void): void; stopListening(event: string, heard: () => void): void };
type Decided = { row: InboxRequest; at: number };

declare global {
    interface Window {
        Echo?: { private(name: string): Channel };
    }
}

export type Inbox = ReturnType<typeof useInbox>;

export function useInbox() {
    const { url } = useFrame();
    const [panel, setPanel] = useState<Panel | null>(null);
    const [decided, setDecided] = useState<Decided[]>([]);
    const [isOpen, setIsOpen] = useState(false);
    const newest = useRef<string | null>(null);

    const take = useCallback((next: Panel) => {
        newest.current = next.newest;
        setPanel(next);
    }, []);

    // A read that fails is made good by the next one.
    const read = useCallback(async () => {
        try {
            take(await request<Panel>(`${url}/inbox${newest.current ? `?since=${encodeURIComponent(newest.current)}` : ''}`));
        } catch {}
    }, [url, take]);

    useEffect(() => {
        void read();

        const timer = setInterval(() => !document.hidden && void read(), READ_EVERY);

        return () => clearInterval(timer);
    }, [read]);

    useWindowEvent('databaseNotificationsSent', () => void read());
    useBroadcast(panel?.channel, read);

    const change = (path: string, method: 'PUT' | 'DELETE', body?: object) =>
        request<Panel>(`${url}/inbox${path}`, { method, body }).then(take, (failure: unknown) => {
            tellFailure();
            throw failure;
        });

    const close = () => {
        setIsOpen(false);
        setDecided([]);
    };

    const requests = decided.reduce<InboxRequest[]>((rows, { row, at }) => [...rows.slice(0, at), row, ...rows.slice(at)], panel?.requests ?? []);

    const decide = async (row: InboxRequest, approve: boolean) => {
        const at = requests.findIndex(({ id }) => id === row.id);

        try {
            const answer = await request<{ inbox: Panel; decided: InboxRequest | null }>(`${url}/requests/${row.kind}/${row.id}`, { method: 'PUT', body: { approve } });

            setDecided((rows) => (answer.decided ? [...rows, { row: answer.decided, at }].toSorted((one, other) => one.at - other.at) : rows));
            take(answer.inbox);
            window.Livewire?.dispatch('inbox-requests:changed');
        } catch (failure) {
            tellFailure();
            throw failure;
        }
    };

    return {
        panel,
        requests,
        count: (panel?.unread ?? 0) + (panel?.pending ?? 0),
        isOpen,
        open: () => setIsOpen(true),
        close,
        markAllRead: () => change('', 'PUT'),
        mark: (id: string, isRead: boolean) => change(`/${id}`, 'PUT', { read: isRead }),
        archive: (id: string) => change(`/${id}`, 'DELETE'),
        decide,
    };
}

function useBroadcast(name: string | undefined, heard: () => void) {
    useEffect(() => {
        if (!name) {
            return;
        }

        let channel: Channel | undefined;
        const listen = () => {
            channel = window.Echo?.private(name);
            channel?.listen(SENT, heard);
        };

        if (window.Echo) {
            listen();
        } else {
            window.addEventListener('EchoLoaded', listen, { once: true });
        }

        return () => {
            window.removeEventListener('EchoLoaded', listen);
            channel?.stopListening(SENT, heard);
        };
    }, [name, heard]);
}
