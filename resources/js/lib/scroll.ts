import { router } from '@inertiajs/react';
import { useEffect, type RefObject } from 'react';
import { isPhone } from './screen';

// Inertia puts every scroll region back where it was after an update, so a new page of a list goes to its top just before one.
export function useTopOfNewPage(box: RefObject<HTMLElement | null>, records: 'rows' | 'cards', page?: number) {
    useEffect(
        () =>
            router.on('beforeUpdate', ({ detail }) => {
                const next = detail.page.props[records] as { page: number } | undefined;

                if (page === undefined || next === undefined || next.page === page) {
                    return;
                }

                box.current?.scrollTo({ top: 0 });

                if (isPhone()) {
                    window.scrollTo({ top: 0 });
                }
            }),
        [box, records, page],
    );
}
