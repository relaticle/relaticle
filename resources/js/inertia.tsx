import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType, ReactNode } from 'react';
import './filament/phone-screen';
import './filament/phone-typing';
import './filament/sheet-drag';
import { AppLayout } from './components/AppLayout';
import './lib/echo';
import { csrfToken, forgetPagesAhead } from './lib/http';
import { whenAtRest } from './lib/rest';
import { showToast, tellFailure, type Toast } from './lib/toast';
import { isUnasked } from './lib/visits';

declare global {
    interface Window {
        relaticleAnalytics?: { refresh: () => void };
    }
}

window.addEventListener('ai-write-completed', forgetPagesAhead);

const pages = import.meta.glob<{ default: ComponentType & { layout?: (page: ReactNode) => ReactNode } }>('./pages/**/*.tsx');

const LIKELY_NEXT = ['Home/Index', 'Records/Index', 'Records/Show', 'Boards/Index', 'Notes/Index', 'Chats/Show'];

// So the next page waits for the server only.
whenAtRest(() => void Promise.allSettled(LIKELY_NEXT.map((name) => pages[`./pages/${name}.tsx`]?.())));

// `waiting` holds what an earlier page left to say.
router.on('flash', ({ detail }) => {
    const { toast, waiting = [] } = detail.flash as { toast?: Toast; waiting?: Toast[] };

    [...waiting, ...(toast ? [toast] : [])].forEach(showToast);
});

// A filter or a sort changes the address too, but it is no new page.
let countedPath = window.location.pathname;

router.on('navigate', () => {
    if (countedPath !== window.location.pathname) {
        countedPath = window.location.pathname;
        window.relaticleAnalytics?.refresh();
    }
});

router.on('finish', ({ detail: { visit } }) => {
    if (visit.method !== 'get') {
        forgetPagesAhead();
    }
});

// The script of a page is read together with what the page shows.
router.on('prefetched', ({ detail: { response } }) => {
    if (response.status === 200 && 'x-inertia' in response.headers) {
        void pages[`./pages/${(JSON.parse(response.data) as { component: string }).component}.tsx`]?.().catch(() => {});
    }
});

router.on('networkError', ({ detail: { error } }) => (isUnasked(error) ? false : tellFailure()));
router.on('httpException', ({ detail: { response } }) => {
    const hasLeftReact = response.status === 419 || response.status < 400;

    if (hasLeftReact) {
        window.location.reload();

        return false;
    }

    return tellFailure();
});

void createInertiaApp({
    title: (title) => `${title} - Relaticle`,
    defaults: {
        visitOptions: (_href, options) => ({
            headers: { ...options.headers, 'X-CSRF-TOKEN': csrfToken() },
        }),
    },
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];

        if (!load) {
            throw new Error(`No React page named ${name}.`);
        }

        const page = (await load()).default;

        page.layout ??= (children) => <AppLayout>{children}</AppLayout>;

        return page;
    },
});
