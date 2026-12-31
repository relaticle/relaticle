import { router } from '@inertiajs/react';

// Changes the address without a visit, also in the copy of the page that Back draws. An empty value takes the name out of it.
export const writeAddress = (changed: Record<string, string | null>) => {
    const url = new URL(window.location.href);

    Object.entries(changed).forEach(([name, value]) => (value === null ? url.searchParams.delete(name) : url.searchParams.set(name, value)));

    if (url.href !== window.location.href) {
        const { state } = window.history;
        const page = state?.page && { ...state.page, url: `${url.pathname}${url.search}${url.hash}` };

        window.history.replaceState({ ...state, page }, '', url);
    }
};

// An answer for the open page may have been asked for under the address of before. The page behind a link that was
// followed keeps its own address.
export const correctAnswers = (correct: (answered: URL) => URL) => {
    let followed: string | null = null;

    const stops = [
        router.on('start', ({ detail: { visit } }) => {
            if (visit.method === 'get' && visit.only.length === 0 && !visit.prefetch) {
                followed = visit.id;
            }
        }),
        router.on('finish', ({ detail: { visit } }) => {
            if (visit.id === followed) {
                followed = null;
            }
        }),
        router.on('beforeUpdate', ({ detail: { page } }) => {
            const answered = new URL(page.url, window.location.origin);

            if (followed === null && answered.pathname === window.location.pathname) {
                const { pathname, search, hash } = correct(answered);

                page.url = `${pathname}${search}${hash}`;
            }
        }),
    ];

    return () => stops.forEach((stop) => stop());
};
