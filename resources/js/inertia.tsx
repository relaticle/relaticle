import { router } from '@inertiajs/react';
import { AppLayout } from './components/AppLayout';
import { startApp, type Page } from './lib/app';
import './lib/echo';
import { forgetPagesAhead } from './lib/http';
import { whenAtRest } from './lib/rest';

const pages = import.meta.glob<Page>(['./pages/**/*.tsx', '!./pages/{Auth,Onboarding}/*.tsx']);

const LIKELY_NEXT = ['Home/Index', 'Records/Index', 'Records/Show', 'Boards/Index', 'Notes/Index', 'Chats/Show'];

// So the next page waits for the server only.
whenAtRest(() => void Promise.allSettled(LIKELY_NEXT.map((name) => pages[`./pages/${name}.tsx`]?.())));

window.addEventListener('ai-write-completed', forgetPagesAhead);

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

startApp(pages, (page) => <AppLayout>{page}</AppLayout>);
