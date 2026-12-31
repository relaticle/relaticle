import type { Rows } from '../table/types';
import type { MailProvider } from './ConnectButtons';

export type Sender = { name: string; image: string | null };
export type Level = { value: string; label: string; description: string; icon: string; badge?: string | null };

export type AccessForm = { owner: string; subject: string | null; context: string; levels: Level[]; request: { id: string; level: string; question: string } | null };

export type EmailRow = {
    id: string;
    sender: Sender;
    subject: string;
    people: string;
    snippet: string;
    isReply: boolean;
    category: string | null;
    hasFiles: boolean;
    time: string | null;
    fullTime: string | null;
    via: string | null;
    mailboxes: { name: string; mailbox_email: string }[];
    canRead: boolean;
    ask: AccessForm | null;
};

export type EmailRows = Omit<Rows, 'data' | 'palettes'> & {
    data: EmailRow[];
    hidden: { heading: string; description: string } | null;
    canCompose: boolean;
    // Given when the reader has no mailbox and nothing to read here.
    connect: MailProvider[] | null;
};

export type EmailPerson = { name: string | null; email: string | null };
export type EmailFile = { name: string; size: string | null; url: string | null };
export type AccessRequest = { id: string; name: string; level: string; canShare: boolean; share: string; shareWith: string; denyFrom: string; question: string };

export type Email = {
    id: string;
    sender: Sender;
    subject: string;
    snippet: string;
    isReply: boolean;
    isInternal: boolean;
    category: string | null;
    to: string | null;
    people: { label: string; people: EmailPerson[] }[];
    time: string | null;
    files: EmailFile[];
    html: string | null;
    text: string | null;
    canShare: boolean;
    sharingBlocked: string | null;
    requests: { heading: string; items: AccessRequest[] } | null;
};

export type Share = { tier: string | null; shared_with: string[] };
export type Sharing = { tier: string; shares: Share[]; tiers: Level[]; teammates: { id: string; label: string }[] };
export type Summary = { text: string | null; note: string; isFailed: boolean };
