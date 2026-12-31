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

// The server sorts the query of the address it answers with.
const plain = (address: string) => {
    const url = new URL(address, window.location.origin);

    url.hash = '';
    url.searchParams.sort();

    return url.href;
};

// The link that was followed, until its page is there.
let followed: { id: string; address: string } | null = null;
// What the open page reads again by itself, such as its slow parts, by the address it had when it asked.
const reads = new Map<string, string>();

router.on('start', ({ detail: { visit } }) => {
    const address = plain(visit.url.href);

    if (visit.async) {
        if (!visit.prefetch && address === plain(window.location.href)) {
            reads.set(visit.id, address);
        }
    } else if (visit.method === 'get' && visit.only.length === 0) {
        followed = { id: visit.id, address };
    }
});

router.on('finish', ({ detail: { visit } }) => {
    reads.delete(visit.id);

    if (visit.id === followed?.id) {
        followed = null;
    }
});

// The member may have opened a tab since the page asked. Under its old address the answer would be one more step back.
router.on('beforeUpdate', ({ detail: { page } }) => {
    const address = plain(page.url);

    if (address !== followed?.address && [...reads.values()].includes(address)) {
        const { pathname, search, hash } = window.location;

        if (new URL(address).pathname === pathname) {
            page.url = `${pathname}${search}${hash}`;
        }
    }
});

// Corrects the address of every other answer for the open page. The page behind a link that was followed keeps its own.
export const correctAnswers = (correct: (answered: URL) => URL) =>
    router.on('beforeUpdate', ({ detail: { page } }) => {
        const answered = new URL(page.url, window.location.origin);

        if (followed === null && answered.pathname === window.location.pathname) {
            const { pathname, search, hash } = correct(answered);

            page.url = `${pathname}${search}${hash}`;
        }
    });
