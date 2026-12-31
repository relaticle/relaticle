import { usePage } from '@inertiajs/react';
import { REQUESTS_CHANGED, tellRequestsChanged } from '../../../lib/emails';
import { useFrame } from '../../../lib/frame';
import { request } from '../../../lib/http';
import { showToast, type Toast } from '../../../lib/toast';
import { useWindowEvent } from '../../../lib/window-event';
import { useAskedList } from '../../table/useAskedList';
import { useSelection } from '../../table/useSelection';
import type { AskedRequests, RequestRow, RequestsPage } from './types';

const LIST = ['list', 'asked'];

type Wanted = AskedRequests & { page: number };

export type AccessRequests = ReturnType<typeof useAccessRequests>;

// Links in notifications name the two filters this way.
const queryOf = ({ isSent, search, status, sort, page }: Wanted, perPage?: number) => ({
    ...((isSent || status) && { tableFilters: { ...(isSent && { direction: { value: 'outgoing' } }), ...(status && { status: { value: status } }) } }),
    ...(search !== '' && { search }),
    ...(sort && { sort: `${sort.column}:${sort.direction}` }),
    ...(page > 1 && { page }),
    ...(perPage !== undefined && { perPage }),
});

export function useAccessRequests() {
    const page = usePage<RequestsPage>().props;
    const { url } = useFrame();
    const { list } = page;
    const requests = useAskedList<Wanted>({ url: page.url, only: LIST, shown: { ...page.asked, page: list.page }, lastPage: list.lastPage, isEmpty: list.data.length === 0, queryOf });
    const selection = useSelection([], '');

    // The Inbox and the bell count these requests as well, and this list hears that something changed like they do.
    const change = async ({ id, emailId }: RequestRow, options: Parameters<typeof request>[1]) => {
        showToast(await request<Toast>(`${url}/emails/${emailId}/requests/${id}`, options));
        tellRequestsChanged();
    };

    useWindowEvent(REQUESTS_CHANGED, requests.refresh);

    return { ...requests, page, list, selection, canSelect: false, change };
}
