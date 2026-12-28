import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { showToast, type Toast } from './lib/toast';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

router.on('flash', ({ detail }) => {
    const { toast } = detail.flash as { toast?: Toast };

    if (toast) {
        showToast(toast);
    }
});

const tellFailure = () => {
    const failure = window.filamentErrorNotifications?.[''];

    if (failure) {
        showToast({ status: 'danger', title: failure.title, body: failure.body });

        return false;
    }
};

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
            headers: { ...options.headers, 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
        }),
    },
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];

        if (!load) {
            throw new Error(`No React page named ${name}.`);
        }

        return (await load()).default;
    },
});
