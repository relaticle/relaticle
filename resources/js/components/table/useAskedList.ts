import { router } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';

type VisitOptions = NonNullable<Parameters<typeof router.get>[2]>;
type Query = NonNullable<Parameters<typeof router.get>[1]>;
type Options<Asked> = {
    url: string;
    // The parts of the page that belong to the list.
    only: string[];
    shown: Asked;
    lastPage: number;
    isEmpty: boolean;
    queryOf: (asked: Asked, perPage?: number) => Query;
};

// A list whose search, sort, filters and page stand in the address, so a link or a reload shows the same rows.
export function useAskedList<Asked extends { search: string; page: number }>({ url, only, shown, lastPage, isEmpty, queryOf }: Options<Asked>) {
    const [wanted, setWanted] = useState<Asked | null>(null);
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

    // Only the newest request may say how it went, and it drops the ones before it.
    const visit = (send: (options: VisitOptions) => void) => {
        const mine = ++round.current;
        const isNewest = () => mine === round.current;

        router.cancelAll({ sync: false });
        setBusy(true);
        setFailed(false);
        send({
            only,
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

    const send = (next: Asked, perPage?: number) => {
        latest.current = next;
        isAsking.current = true;
        setWanted(next);
        // Another page of the list starts at its top.
        visit((options) => router.get(url, queryOf(next, perPage), { ...options, preserveScroll: next.page === shown.page }));
    };

    const ask = (change: Partial<Asked>, perPage?: number) => send({ ...latest.current, page: 1, ...change }, perPage);

    // Reads the rows again. A list still on its way may have been read before the change, so it is read once more.
    const refresh = () => {
        if (isAsking.current) {
            isStale.current = true;
        } else {
            visit((options) => router.reload(options));
        }
    };

    const emptySearchBox = () => setSearchRound((count) => count + 1);

    const clearSearch = (change: Partial<Asked> = {}) => {
        emptySearchBox();
        ask({ ...change, search: '' } as Partial<Asked>);
    };

    // The last row of a page can be gone, and the page with it.
    const isPastTheEnd = isEmpty && shown.page > lastPage;

    const openLastPage = useEffectEvent(() => ask({ page: lastPage } as Partial<Asked>));

    useEffect(() => {
        if (isPastTheEnd) {
            openLastPage();
        }
    }, [isPastTheEnd]);

    return {
        // `asked` is what the member chose last, and `shown` what the rows on the page belong to.
        asked,
        shown,
        busy,
        failed,
        ask,
        send: (change: Partial<Asked>) => send({ ...latest.current, ...change }),
        retry: () => send(latest.current),
        refresh,
        clearSearch,
        emptySearchBox,
        // Names the search box, so a cleared search also empties what was typed.
        searchKey: `search-${searchRound}`,
    };
}
