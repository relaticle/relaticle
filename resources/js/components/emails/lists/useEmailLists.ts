import { router, usePage } from '@inertiajs/react';
import { useEffect, useEffectEvent } from 'react';
import { EMAILS_CHANGED } from '../../../lib/composer';
import { useFrame } from '../../../lib/frame';
import { request } from '../../../lib/http';
import { showToast, type Toast } from '../../../lib/toast';
import { useWindowEvent } from '../../../lib/window-event';
import { useAskedList } from '../../table/useAskedList';
import { useSelection } from '../../table/useSelection';
import type { Asked, ListsPage } from './types';

const LIST = ['list', 'asked', 'tabs'];
const FIRST_TAB = 'drafts';

type Wanted = Asked & { page: number };

export type EmailLists = ReturnType<typeof useEmailLists>;

const queryOf = ({ tab, search, sort, status, page }: Wanted, first: string, perPage?: number) => ({
    ...(tab !== FIRST_TAB && { tab }),
    ...(search !== '' && { search }),
    ...(sort && { sort: `${sort.column}:${sort.direction}` }),
    ...(tab === 'outbox' && status !== first && { tableFilters: { status_tab: { value: status } } }),
    ...(page > 1 && { page }),
    ...(perPage !== undefined && { perPage }),
});

// The three lists of the email page, one behind each tab.
export function useEmailLists() {
    const page = usePage<ListsPage>().props;
    const { url } = useFrame();
    const { list, statuses, urls } = page;
    const firstStatus = statuses[0]!.id;
    const lists = useAskedList<Wanted>({
        url: urls.page,
        only: LIST,
        shown: { ...page.asked, page: list.page },
        lastPage: list.lastPage,
        isEmpty: list.data.length === 0,
        queryOf: (asked, perPage) => queryOf(asked, firstStatus, perPage),
    });
    const { shown, asked, failed, refresh } = lists;

    const selection = useSelection(
        list.data.map(({ id }) => id),
        JSON.stringify([shown.tab, shown.search, shown.status]),
    );

    // Ticking is for what the member may do to many at once: deleting drafts and templates, and cancelling what still waits.
    const canSelect = list.data.some((row) => !('can' in row) || ('cancel' in row.can ? row.can.cancel : row.can.delete));

    const stopSelecting = useEffectEvent(selection.stopOnPhone);

    useEffect(() => {
        if (!canSelect) {
            stopSelecting();
        }
    }, [canSelect]);

    const openTab = (tab: Asked['tab']) => {
        if (tab !== asked.tab || failed) {
            lists.emptySearchBox();
            selection.stopOnPhone();
            lists.send({ tab, search: '', sort: null, status: firstStatus, page: 1 });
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

    return { ...lists, page, list, selection, canSelect, firstStatus, openTab, change, selectAll };
}
