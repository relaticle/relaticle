import type { Strings } from '../../../lib/strings';
import type { Rows, Sort } from '../../table/types';
import type { Tone } from '../../ToneBadge';
import type { MailProvider } from '../ConnectButtons';

export type TabName = 'drafts' | 'outbox' | 'templates';
export type Tab = { name: TabName; label: string; select: string; icon: string; count: string };
type Mark = { label: string; tone: Tone };

export type DraftRow = { id: string; subject: string; text: string; to: string; edited: { text: string; phone: string; full: string } };
export type OutboxRow = {
    id: string;
    subject: string;
    recipients: string;
    status: Mark;
    type: Mark;
    // `value` is what the date field starts with. A time that is over cannot be picked again.
    scheduled: { text: string | null; phone: string | null; value: string | null };
    error: string | null;
    can: { cancel: boolean; reschedule: boolean; retry: boolean };
};
export type TemplateRow = { id: string; name: string; subject: string; isShared: boolean; creator: string | null; created: { text: string; phone: string }; can: { update: boolean; delete: boolean } };

export type ListPage<Row> = Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'> & { data: Row[] };
export type Asked = { tab: TabName; search: string; sort: Sort | null; status: string; perPage: number };

export type ConnectPage = { icon: string; urls: { page: string; back: string }; connect: MailProvider[] };
export type ListsPage = {
    icon: string;
    urls: { page: string; back: string };
    connect: null;
    tabs: Tab[];
    asked: Asked;
    sizes: number[];
    statuses: { id: string; label: string }[];
    variables: Record<string, string>;
    list: ListPage<DraftRow | OutboxRow | TemplateRow>;
    strings: { form: Strings };
};
