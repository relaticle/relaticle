import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useWindowEvent } from '../../lib/window-event';

export type Selection = ReturnType<typeof useSelection>;

/** The ticked rows. They stay ticked on another page or in another order, and a new filter clears them. */
export function useSelection(pageIds: string[], filters: string) {
    const [ids, setIds] = useState<ReadonlySet<string>>(new Set());
    const [filteredBy, setFilteredBy] = useState(filters);
    const [isPhoneSelecting, setIsPhoneSelecting] = useState(false);
    const last = useRef<string | null>(null);
    const page = useRef(pageIds);

    page.current = pageIds;

    if (filteredBy !== filters) {
        setFilteredBy(filters);
        setIds(new Set());
    }

    const change = useCallback((changed: string[], isTicked: boolean) => {
        setIds((current) => {
            const next = new Set(current);

            changed.forEach((id) => (isTicked ? next.add(id) : next.delete(id)));

            return next;
        });
    }, []);

    const toggle = useCallback(
        (id: string, isTicked: boolean, isRange: boolean) => {
            const from = isRange && last.current ? page.current.indexOf(last.current) : -1;
            const to = page.current.indexOf(id);

            change(from < 0 ? [id] : page.current.slice(Math.min(from, to), Math.max(from, to) + 1), isTicked);
            last.current = id;
        },
        [change],
    );

    const clear = useCallback(() => setIds(new Set()), []);
    const ticked = pageIds.filter((id) => ids.has(id)).length;
    const isPageTicked = pageIds.length > 0 && ticked === pageIds.length;

    useWindowEvent('companies-deselected', clear);

    useEffect(() => {
        document.documentElement.toggleAttribute('data-selecting', isPhoneSelecting);

        return () => document.documentElement.removeAttribute('data-selecting');
    }, [isPhoneSelecting]);

    return {
        ids: useMemo(() => [...ids], [ids]),
        has: (id: string) => ids.has(id),
        toggle,
        clear,
        isPageTicked,
        isPagePartlyTicked: ticked > 0 && !isPageTicked,
        togglePage: () => change(pageIds, !isPageTicked),
        startOnPhone: () => setIsPhoneSelecting(true),
        stopOnPhone: () => {
            setIsPhoneSelecting(false);
            clear();
        },
    };
}
