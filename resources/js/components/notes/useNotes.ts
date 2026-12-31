import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormOption } from '../form/types';
import type { DeletedMode } from '../table/types';
import { CARDS, useRecordTable } from '../table/useRecordTable';
import type { NotePage } from './types';

const SOURCE = 'creation_source';

export type NoteFilters = { sources: string[]; deleted: DeletedMode };
type Asked = NoteFilters & { search: string; page: number };
type NotesPage = { search: string; sources: FormOption[]; sizes: number[]; cards?: NotePage };

export type Notes = ReturnType<typeof useNotes>;

const queryOf = ({ search, sources, deleted, page }: Asked) => ({
    view: 'cards',
    ...(search !== '' && { search }),
    ...((sources.length > 0 || deleted !== null) && {
        filters: {
            ...(sources.length > 0 && { [SOURCE]: { values: sources } }),
            ...(deleted !== null && { trashed: { value: deleted === 'only' ? '0' : '1' } }),
        },
    }),
    ...(page > 1 && { page }),
});

// The notes the address asks for. Every change asks for a new address, so a link or a reload shows the same notes.
export function useNotes() {
    const table = useRecordTable(CARDS);
    const { search, sources, sizes, cards } = usePage<NotesPage>().props;
    const { state } = table;
    const { list } = table.page.urls;
    const [asked, setAsked] = useState<Asked>(() => ({
        search,
        sources: state.rules.flatMap(({ field, value }) => (field === SOURCE && Array.isArray(value) ? value : [])),
        deleted: state.deleted,
        page: Number(new URLSearchParams(window.location.search).get('page')) || 1,
    }));
    const [searchRound, setSearchRound] = useState(0);
    // The search box waits while the member types, and must not send the filters of before.
    const latest = useRef(asked);

    const ask = (changed: Partial<Asked>, perPage?: number) => {
        const next = { ...latest.current, page: 1, ...changed };

        latest.current = next;
        setAsked(next);
        table.write((visit) => router.get(list, { ...queryOf(next), ...(perPage !== undefined && { perPage }) }, visit));
    };

    return {
        table,
        asked,
        sources,
        sizes,
        cards,
        isFiltered: asked.search !== '' || asked.sources.length > 0 || asked.deleted !== null,
        ask,
        // Names the search box, so a cleared search also empties what was typed.
        searchKey: `search-${searchRound}`,
        clearSearch: (changed: Partial<NoteFilters> = {}) => {
            setSearchRound((round) => round + 1);
            ask({ ...changed, search: '' });
        },
    };
}
