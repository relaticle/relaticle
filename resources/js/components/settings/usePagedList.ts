import type { router } from '@inertiajs/react';
import { useAskedList } from '../table/useAskedList';

type Query = Extract<Parameters<typeof router.get>[1], Record<string, unknown>>;
type Asked = { search: string; perPage: number };
type Listed = { data: unknown[]; page: number; lastPage: number };

// `only` names the props that belong to the rows, and `queryOf` says what else than the search and the page stands in the address.
type Options<Asks> = { asked: Asks; list: Listed; only: string[]; queryOf?: (asked: Asks) => Query };

export function usePagedList<Asks extends Asked>({ asked, list, only, queryOf = () => ({}) }: Options<Asks>) {
    return useAskedList<Asks & { page: number }>({
        url: window.location.pathname,
        only,
        shown: { ...asked, page: list.page },
        lastPage: list.lastPage,
        isEmpty: list.data.length === 0,
        queryOf: (next, perPage) => ({
            ...queryOf(next),
            ...(next.search !== '' && { search: next.search }),
            ...(next.page > 1 && { page: next.page }),
            ...(perPage !== undefined && { perPage }),
        }),
    });
}
