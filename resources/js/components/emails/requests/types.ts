import type { Trail } from '../../PageHeading';
import type { Sort } from '../../table/types';
import type { Tone } from '../../ToneBadge';
import type { ListPage } from '../lists/types';

export type RequestRow = {
    id: string;
    emailId: string;
    person: string;
    subject: string;
    context: string | null;
    access: string;
    warning: string | null;
    status: { label: string; tone: Tone };
    requested: { text: string; phone: string };
    can: Record<'open' | 'review' | 'share' | 'deny' | 'cancel' | 'askAgain', boolean>;
    approval: string;
    question: string | null;
};

export type AskedRequests = { isSent: boolean; search: string; status: string | null; sort: Sort | null; perPage: number };

export type RequestsPage = {
    accounts: Trail;
    url: string;
    asked: AskedRequests;
    // Given when one request stands alone, without the tools of the list.
    allSentUrl: string | null;
    sizes: number[];
    statuses: { id: string; label: string }[];
    list: ListPage<RequestRow>;
};
