import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useWindowEvent } from '../../lib/window-event';
import { hideColumn, labelColumn, moveColumn, pinColumn, showColumn, unpinColumn } from './columns';
import { formatSorts, parseSorts, type CompaniesPage, type Sort, type TableState } from './types';

const POLL_EVERY = 2000;
const PROPS = ['table', 'fields', 'views', 'rows'];

export type CompaniesTable = ReturnType<typeof useCompaniesTable>;

export function useCompaniesTable() {
    const page = usePage<CompaniesPage>().props;
    const [draft, setDraft] = useState<TableState | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const live = useRef({ page, state: page.table, sending: false, dirty: false, goTo: 1, next: null as (() => void) | null });

    live.current.page = page;

    if (!draft) {
        live.current.state = page.table;
    }

    const payload = useCallback(() => {
        const { columns, sort, rules, deleted, perPage, widths, labels, pinned } = live.current.state;

        return {
            view: live.current.page.views.active,
            state: {
                columns: columns.map(({ name, shown }) => ({ name, isToggled: shown })),
                rules: rules.map(({ field, condition, value }) => ({ field, condition, value })),
                sort,
                deleted,
                perPage,
                widths,
                labels,
                pinned,
            },
        };
    }, []);

    const visit = useMemo(
        () => ({
            only: PROPS,
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                setBusy(true);
                setFailed(false);
            },
            onNetworkError: () => {
                setFailed(true);

                return false;
            },
            onHttpException: () => {
                setFailed(true);

                return false;
            },
        }),
        [],
    );

    const send = useCallback(() => {
        const table = live.current;

        if (table.sending) {
            table.dirty = true;

            return;
        }

        table.sending = true;
        table.dirty = false;

        router.put(
            `${table.page.urls.list}/table`,
            { ...payload(), page: table.goTo },
            {
                ...visit,
                onFinish: () => {
                    const next = table.next;

                    table.sending = false;
                    table.next = null;

                    if (table.dirty) {
                        table.next = next;
                        send();

                        return;
                    }

                    setDraft(null);
                    setBusy(false);
                    next?.();
                },
            },
        );
    }, [payload, visit]);

    const change = useCallback(
        (patch: Partial<TableState>, { keepPage = false } = {}) => {
            const table = live.current;

            table.state = { ...table.state, ...patch };
            table.goTo = keepPage ? (table.page.rows?.page ?? 1) : 1;
            setDraft(table.state);
            send();
        },
        [send],
    );

    const afterSaving = useCallback((run: () => void) => {
        if (live.current.sending) {
            live.current.next = run;
        } else {
            run();
        }
    }, []);

    const reload = useCallback((data: Record<string, string | number> = {}) => {
        router.reload({ ...visit, data, onFinish: () => setBusy(false) });
    }, [visit]);

    const openView = useCallback(
        (key: string) => afterSaving(() => router.get(live.current.page.urls.list, { view: key === 'list' ? 'all' : key }, { ...visit, onFinish: () => setBusy(false) })),
        [afterSaving, visit],
    );

    const hasRows = page.rows !== undefined;

    useWindowEvent('companies-changed', () => reload());
    useWindowEvent('value-written', () => reload());
    useWindowEvent('value-action-started', () => reload());
    useWindowEvent('ai-write-completed', () => reload());

    const isWaiting = page.rows?.data.some((row) => Object.values(row.cells).some((cell) => cell.pending)) ?? false;

    useEffect(() => {
        if (!isWaiting) {
            return;
        }

        const timer = setInterval(() => router.reload({ only: ['rows'] }), POLL_EVERY);

        return () => clearInterval(timer);
    }, [isWaiting]);

    useEffect(() => {
        const fail = () => {
            if (!live.current.page.rows) {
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
        state,
        shown,
        sorts,
        busy,
        isSaving: draft !== null,
        failed,
        isLoading: !hasRows && !failed,
        change,
        payload,
        afterSaving,
        reload,
        openView,
        visit: { ...visit, onFinish: () => setBusy(false) },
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
