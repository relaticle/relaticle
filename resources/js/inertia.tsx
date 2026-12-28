import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType, ReactNode } from 'react';
import { AppLayout } from './components/AppLayout';
import { csrfToken } from './lib/http';
import { showToast, tellFailure, type Toast } from './lib/toast';

const pages = import.meta.glob<{ default: ComponentType & { layout?: (page: ReactNode) => ReactNode } }>('./pages/**/*.tsx');

router.on('flash', ({ detail }) => {
    const { toast } = detail.flash as { toast?: Toast };

    if (toast) {
        showToast(toast);
    }
});

router.on('networkError', tellFailure);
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
