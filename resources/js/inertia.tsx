import { router } from '@inertiajs/react';
import { AppLayout } from './components/AppLayout';
import { byName, startApp, type Page } from './lib/app';
import './lib/echo';
import { forgetPagesAhead } from './lib/http';
import { whenAtRest } from './lib/rest';

const pages = byName(import.meta.glob<Page>(['./pages/**/*.tsx', '!./pages/{Auth,Onboarding,Steps}/*.tsx', '@hosted/pages/**/*.tsx', '!@hosted/pages/Standalone/*.tsx']));

const LIKELY_NEXT = ['Home/Index', 'Records/Index', 'Records/Show', 'Boards/Index', 'Notes/Index', 'Chats/Show'];

// So the next page waits for the server only.
whenAtRest(() => void Promise.allSettled(LIKELY_NEXT.map((name) => pages[name]?.())));

window.addEventListener('ai-write-completed', forgetPagesAhead);

router.on('finish', ({ detail: { visit } }) => {
    if (visit.method !== 'get') {
        forgetPagesAhead();
    }
});

// The script of a page is read together with what the page shows.
router.on('prefetched', ({ detail: { response } }) => {
    if (response.status === 200 && 'x-inertia' in response.headers) {
        void pages[(JSON.parse(response.data) as { component: string }).component]?.().catch(() => {});
    }
});

startApp(pages, (page) => <AppLayout>{page}</AppLayout>);
