import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { EMAILS_CHANGED } from '../../../lib/composer';
import { useFrame } from '../../../lib/frame';
import { request } from '../../../lib/http';
import { showToast, type Toast } from '../../../lib/toast';
import { useWindowEvent } from '../../../lib/window-event';
import { useSelection } from '../../table/useSelection';
import type { Asked, ListsPage } from './types';

const LIST = ['list', 'asked', 'tabs'];
const FIRST_TAB = 'drafts';

type VisitOptions = NonNullable<Parameters<typeof router.get>[2]>;
type Wanted = Asked & { page: number };
type Change = Partial<Omit<Wanted, 'tab'>>;

export type EmailLists = ReturnType<typeof useEmailLists>;

const queryOf = ({ tab, search, sort, status, page }: Wanted, first: string, perPage?: number) => ({
    ...(tab !== FIRST_TAB && { tab }),
    ...(search !== '' && { search }),
    ...(sort && { sort: `${sort.column}:${sort.direction}` }),
    ...(tab === 'outbox' && status !== first && { tableFilters: { status_tab: { value: status } } }),
    ...(page > 1 && { page }),
    ...(perPage !== undefined && { perPage }),
});

// The list the address asks for. Every change asks for a new address, so a link or a reload shows the same rows.
export function useEmailLists() {
    const page = usePage<ListsPage>().props;
    const { url } = useFrame();
    const { list, statuses, urls } = page;
    const firstStatus = statuses[0]!.id;
    const shown: Wanted = { ...page.asked, page: list.page };
    const [wanted, setWanted] = useState<Wanted | null>(null);
    const [failed, setFailed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [searchRound, setSearchRound] = useState(0);
    const asked = wanted ?? shown;
    // The search box waits while the member types, and must not send the list of before.
    const latest = useRef(asked);
    const round = useRef(0);
    const isAsking = useRef(false);
    const isStale = useRef(false);

    latest.current = asked;

    const selection = useSelection(
        list.data.map(({ id }) => id),
        JSON.stringify([shown.tab, shown.search, shown.status]),
    );

    // Ticking is for what the member may do to many at once: deleting drafts and templates, and cancelling what still waits.
    const canSelect = list.data.some((row) => !('can' in row) || ('cancel' in row.can ? row.can.cancel : row.can.delete));

    useEffect(() => {
        if (!canSelect) {
            selection.stopOnPhone();
        }
    }, [canSelect]);

    // Only the newest request may say how it went, and it drops the ones before it.
    const visit = (send: (options: VisitOptions) => void) => {
        const mine = ++round.current;
        const isNewest = () => mine === round.current;

        router.cancelAll({ sync: false });
        setBusy(true);
        setFailed(false);
        send({
            only: LIST,
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => isNewest() && setWanted(null),
            onNetworkError: () => isNewest() && setFailed(true),
            onHttpException: () => isNewest() && setFailed(true),
            onFinish: () => {
                if (!isNewest()) {
                    return;
                }

                isAsking.current = false;
                setBusy(false);

                if (isStale.current) {
                    isStale.current = false;
                    refresh();
                }
            },
        });
    };

    const send = (next: Wanted, perPage?: number) => {
        latest.current = next;
        isAsking.current = true;
        setWanted(next);
        // Another page of the list starts at its top.
        visit((options) => router.get(urls.page, queryOf(next, firstStatus, perPage), { ...options, preserveScroll: next.page === list.page }));
    };

    const ask = (change: Change, perPage?: number) => send({ ...latest.current, page: 1, ...change }, perPage);

    // Reads the rows again. A list still on its way may have been read before the change, so it is read once more.
    const refresh = () => {
        if (isAsking.current) {
            isStale.current = true;
        } else {
            visit((options) => router.reload(options));
        }
    };

    const clearSearch = (change: Change = {}) => {
        setSearchRound((count) => count + 1);
        ask({ ...change, search: '' });
    };

    const openTab = (tab: Asked['tab']) => {
        if (tab !== latest.current.tab || failed) {
            setSearchRound((count) => count + 1);
            selection.stopOnPhone();
            send({ ...latest.current, tab, search: '', sort: null, status: firstStatus, page: 1 });
        }
    };

    // Runs a change on the server, says what came of it and shows the rows that are left.
    const change = async (ids: string[], path: string, options: Parameters<typeof request>[1]) => {
        showToast(await request<Toast>(`${url}/${path}`, options));
        selection.toggleAll(ids, false);
        refresh();
    };

    const selectAll = () =>
        router.reload({
            only: ['ids'],
            onSuccess: ({ props }) => selection.select(props.ids as string[]),
        });

    useWindowEvent(EMAILS_CHANGED, refresh);
    useWindowEvent('ai-write-completed', refresh);

    // The last row of a page can be gone, and the page with it.
    const isPastTheEnd = list.data.length === 0 && list.page > list.lastPage;

    useEffect(() => {
        if (isPastTheEnd) {
            ask({ page: list.lastPage });
        }
    }, [isPastTheEnd]);

    return {
        page,
        // `asked` is what the member chose last, and `shown` what the rows on the page belong to.
        asked,
        shown,
        list,
        selection,
        canSelect,
        busy,
        failed,
        firstStatus,
        ask,
        retry: () => send(latest.current),
        refresh,
        openTab,
        change,
        selectAll,
        clearSearch,
        // Names the search box, so a cleared search also empties what was typed.
        searchKey: `search-${searchRound}`,
    };
}
