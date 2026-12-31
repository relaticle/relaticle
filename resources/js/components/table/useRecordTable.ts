import { router, usePage, usePoll } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AUTOFILL_STARTED } from '../../lib/autofill';
import { RELATED_CHANGED } from '../../lib/related';
import { tellFailure } from '../../lib/toast';
import { VALUE_WRITTEN } from '../../lib/values';
import { useWindowEvent } from '../../lib/window-event';
import { hideColumn, labelColumn, moveColumn, pinColumn, showColumn, unpinColumn } from './columns';
import { formatSorts, parseSorts, type Layout, type RecordListPage, type Sort, type TableState, type ViewEntry } from './types';

const POLL_EVERY = 2000;

type Visit = { only: string[]; headers: Record<string, string>; preserveState: boolean; preserveScroll: boolean; replace: boolean } & Record<'onStart' | 'onError' | 'onNetworkError' | 'onHttpException' | 'onFinish', () => void>;
type Write = (visit: Visit) => void;

// Where a page saves what the member changes, and which part of its answer holds the records.
// Cards save nothing: their address says what they show.
type Kind = { layout: Layout; saveTo?: 'table' | 'board'; records: 'rows' | 'cards'; props: string[] };

const LIST: Kind = { layout: 'list', saveTo: 'table', records: 'rows', props: ['table', 'fields', 'views', 'rows'] };
export const BOARD: Kind = { layout: 'board', saveTo: 'board', records: 'cards', props: ['table', 'fields', 'views', 'board', 'cards'] };
export const CARDS: Kind = { layout: 'cards', records: 'cards', props: ['table', 'views', 'exportQuery', 'cards'] };

const savedViewOf = ({ views }: RecordListPage) => (views.entries.find((entry) => entry.key === views.active)?.created ? views.active : null);

export type RecordTable = ReturnType<typeof useRecordTable>;

// `headers` go with every request of the page.
export function useRecordTable(kind = LIST, headers: () => Record<string, string> = () => ({})) {
    const page = usePage<RecordListPage & { cards?: unknown }>().props;
    const [draft, setDraft] = useState<TableState | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const live = useRef({ page, headers, state: page.table, view: savedViewOf(page), goTo: 1 });
    const queue = useRef({ writes: [] as Write[], read: null as Record<string, number> | null, isRunning: false, isSaveWaiting: false });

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

    // One request at a time: an answer that arrives late would show the table from before the last change.
    const startNext = useCallback(() => {
        const { writes, read, isRunning } = queue.current;

        if (isRunning || (writes.length === 0 && !read)) {
            return;
        }

        const visit: Visit = {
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
            onFinish: () => {
                queue.current.isRunning = false;

                if (writes.length === 0) {
                    setDraft(null);
                    setBusy(false);
                }

                startNext();
            },
        };
        const write = writes.shift();

        queue.current.isRunning = true;

        if (write) {
            write(visit);

            return;
        }

        queue.current.read = null;
        router.reload({ ...visit, data: read ?? {} });
    }, []);

    const read = useCallback(
        (data: Record<string, number> = {}) => {
            queue.current.read = { ...queue.current.read, ...data };
            startNext();
        },
        [startNext],
    );

    // The answer to a write holds the whole table, so a read still on its way is dropped.
    const write = useCallback(
        (send: Write) => {
            queue.current.writes.push(send);
            router.cancelAll({ sync: false });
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
            write((visit) => {
                queue.current.isSaveWaiting = false;
                router.put(`${table.page.urls.list}/${kind.saveTo}`, { ...payload(), page: table.goTo }, visit);
            });
        },
        [payload, write],
    );

    const openView = useCallback(
        ({ url, layout }: ViewEntry) => {
            if (kind.saveTo && layout === kind.layout) {
                write((visit) => router.get(url, {}, visit));
            } else {
                router.visit(url);
            }
        },
        [write],
    );

    const hasRecords = page[kind.records] !== undefined;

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

    useEffect(() => {
        const fail = () => {
            if (live.current.page[kind.records] === undefined) {
                setFailed(true);

                return false;
            }
        };
        const stops = [router.on('networkError', fail), router.on('httpException', fail)];

        return () => stops.forEach((stop) => stop());
    }, []);

    const state = draft ?? page.table;
    const shown = state.columns.filter((column) => column.shown);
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
        isLoading: !hasRecords && !failed,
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
