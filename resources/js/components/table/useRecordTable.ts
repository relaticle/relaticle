import { router, usePage, usePoll } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { AUTOFILL_STARTED } from '../../lib/autofill';
import { request } from '../../lib/http';
import { RELATED_CHANGED } from '../../lib/related';
import { tellFailure, tellProblem } from '../../lib/toast';
import { VALUE_WRITTEN } from '../../lib/values';
import { useWindowEvent } from '../../lib/window-event';
import { hideColumn, labelColumn, moveColumn, pinColumn, showColumn, unpinColumn } from './columns';
import { formatSorts, parseSorts, type Layout, type RecordListPage, type Sort, type TableState, type ViewEntry } from './types';

const POLL_EVERY = 2000;

type Answered = { onSuccess?: () => void; onError?: (errors: Record<string, string>) => void; onFinish?: () => void };
export type Send = (method: 'get' | 'post' | 'put' | 'delete', url: string, data: object, answered?: Answered) => void;
type Write = (send: Send) => void;

// Where a page saves what the member changes, and what it reads again after that.
// Cards save nothing: their address says what they show.
type Kind = { layout: Layout; saveTo?: 'table' | 'board'; props: string[] };

const LIST: Kind = { layout: 'list', saveTo: 'table', props: ['table', 'fields', 'views', 'rows'] };
export const BOARD: Kind = { layout: 'board', saveTo: 'board', props: ['table', 'fields', 'views', 'board', 'cards'] };
export const CARDS: Kind = { layout: 'cards', props: ['table', 'views', 'exportQuery', 'cards'] };

const savedViewOf = ({ views }: RecordListPage) => (views.entries.find((entry) => entry.key === views.active)?.created ? views.active : null);

export type RecordTable = ReturnType<typeof useRecordTable>;

// `headers` go with every request of the page.
export function useRecordTable(kind = LIST, headers: () => Record<string, string> = () => ({})) {
    const page = usePage<RecordListPage>().props;
    const [draft, setDraft] = useState<TableState | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const live = useRef({ page, headers, state: page.table, view: savedViewOf(page), goTo: 1 });
    const queue = useRef({ writes: [] as Write[], read: null as Record<string, number> | null, undrawn: [] as (() => void)[], isRunning: false, isSaveWaiting: false });
    const isOpen = useRef(false);

    useLayoutEffect(() => {
        isOpen.current = true;

        return () => void (isOpen.current = false);
    }, []);

    live.current.page = page;
    live.current.headers = headers;

    if (!draft) {
        live.current.state = page.table;
        live.current.view = savedViewOf(page);
    }

    const payload = useCallback(() => {
        const { columns, sort, rules, deleted, grouping, perPage, widths, labels, pinned } = live.current.state;

        return {
            view: live.current.view,
            state: {
                columns: columns.map(({ name, shown }) => ({ name, isToggled: shown })),
                rules: rules.map(({ field, condition, value }) => ({ field, condition, value })),
                sort,
                deleted,
                grouping,
                perPage,
                widths,
                labels,
                pinned,
            },
        };
    }, []);

    // One request at a time: an answer that arrives late would show the table from before the last change. A click on a link
    // interrupts the one that runs. What still waits then goes out `aside`, where no answer can bring this page back over the
    // one that opens.
    const startNext = useCallback((aside = false) => {
        const { current } = queue;
        const { writes } = current;

        if (!isOpen.current) {
            current.read = null;
        }

        if (current.isRunning || (writes.length === 0 && !current.read)) {
            return;
        }

        const finish = (isAside: boolean, onFinish?: () => void) => {
            current.isRunning = false;

            if (onFinish) {
                current.undrawn.push(onFinish);
            }

            // The page still shows what it did not read, in case the link does not open.
            if (isAside && isOpen.current) {
                current.read ??= {};
            } else {
                current.undrawn.splice(0).forEach((drawn) => drawn());

                if (writes.length === 0) {
                    setDraft(null);
                    setBusy(false);
                }
            }

            startNext(isAside);
        };

        const visit = {
            only: kind.props,
            headers: live.current.headers(),
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                setBusy(true);
                setFailed(false);
            },
            onError: () => void tellFailure(),
            onNetworkError: () => setFailed(true),
            onHttpException: () => setFailed(true),
        };

        const sendAside: Send = async (method, url, data, { onSuccess, onFinish } = {}) => {
            // A page that was asked for before the link is not wanted anymore.
            if (method !== 'get') {
                try {
                    await request(url, { method: method === 'post' ? 'POST' : method === 'put' ? 'PUT' : 'DELETE', body: data, redirect: 'manual' });
                    onSuccess?.();
                } catch (failure) {
                    tellProblem(failure);
                }
            }

            finish(true, onFinish);
        };

        const send: Send = (method, url, data, answered) =>
            router.visit(url, {
                ...visit,
                method,
                data: data as Record<string, never>,
                ...answered,
                onFinish: ({ interrupted }) => finish(interrupted, answered?.onFinish),
            });

        const write = writes.shift();
        const { read } = current;

        current.isRunning = true;

        if (write) {
            write(aside || !isOpen.current ? sendAside : send);

            return;
        }

        current.read = null;
        router.reload({ ...visit, data: read ?? {}, onFinish: () => finish(false) });
    }, [kind]);

    const read = useCallback(
        (data: Record<string, number> = {}) => {
            queue.current.read = { ...queue.current.read, ...data };
            startNext();
        },
        [startNext],
    );

    // The answer to a write holds the whole table, so a read still on its way is dropped.
    const write = useCallback(
        (next: Write) => {
            queue.current.writes.push(next);

            // Undo in a message still works after its page closed.
            if (isOpen.current) {
                router.cancelAll({ sync: false });
            }

            startNext();
        },
        [startNext],
    );

    const change = useCallback(
        (patch: Partial<TableState>, { keepPage = false } = {}) => {
            const table = live.current;

            table.state = { ...table.state, ...patch };
            table.goTo = keepPage ? (table.page.rows?.page ?? 1) : 1;
            setDraft(table.state);

            if (queue.current.isSaveWaiting) {
                return;
            }

            queue.current.isSaveWaiting = true;
            write((send) => {
                queue.current.isSaveWaiting = false;
                send('put', `${table.page.urls.list}/${kind.saveTo}`, { ...payload(), page: table.goTo });
            });
        },
        [kind, payload, write],
    );

    const openView = useCallback(
        ({ url, layout }: ViewEntry) => {
            if (kind.saveTo && layout === kind.layout) {
                write((send) => send('get', url, {}));
            } else {
                router.visit(url);
            }
        },
        [kind, write],
    );

    useWindowEvent(RELATED_CHANGED, () => read());
    useWindowEvent(VALUE_WRITTEN, () => read());
    useWindowEvent(AUTOFILL_STARTED, () => read());
    useWindowEvent('ai-write-completed', () => read());

    const isWaiting = page.rows?.data.some((row) => Object.values(row.cells).some((cell) => cell.pending)) ?? false;
    const isPolling = isWaiting && !busy;
    const { start, stop } = usePoll(POLL_EVERY, { only: ['rows'], onNetworkError: () => false, onHttpException: () => false }, { autoStart: false });

    useEffect(() => {
        if (isPolling) {
            start();
        }

        return stop;
    }, [isPolling, start, stop]);

    const state = draft ?? page.table;
    const shown = useMemo(() => state.columns.filter((column) => column.shown), [state.columns]);
    const sorts = parseSorts(state.sort).filter((sort) => shown.some((column) => column.name === sort.column && column.sortable));

    return {
        page,
        layout: kind.layout,
        state,
        shown,
        sorts,
        busy,
        isSaving: draft !== null,
        failed,
        change,
        payload,
        read,
        write,
        openView,
        sortBy: (next: Sort[]) => change({ sort: formatSorts(next) }),
        columns: {
            move: (name: string, before: string | null) => change(moveColumn(live.current.state, name, before), { keepPage: true }),
            pin: (name: string) => change(pinColumn(live.current.state, name), { keepPage: true }),
            unpin: (name: string) => change(unpinColumn(live.current.state, name), { keepPage: true }),
            hide: (name: string) => change(hideColumn(live.current.state, name), { keepPage: true }),
            show: (name: string) => change(showColumn(live.current.state, name), { keepPage: true }),
            label: (name: string, label: string) => change(labelColumn(live.current.state, name, label), { keepPage: true }),
            resize: (name: string, width: number) => change({ widths: { ...live.current.state.widths, [name]: width } }, { keepPage: true }),
        },
    };
}
