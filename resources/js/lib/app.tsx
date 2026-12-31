import { createInertiaApp, http, router } from '@inertiajs/react';
import type { ComponentType, ReactNode } from 'react';
import '../filament/phone-screen';
import '../filament/phone-typing';
import '../filament/sheet-drag';
import type { Frame } from './frame';
import { csrfToken, meta, renewToken } from './page-request';
import { nameOpeningPage, watchPageErrors } from './page-errors';
import { tellSessionOver } from './session';
import { showToast, tellFailure, type Toast } from './toast';
import { tellOutdated, tellOutdatedUnlessLeaving } from './version';
import { isUnasked } from './visits';

declare global {
    interface Window {
        relaticleAnalytics?: { refresh: () => void };
    }
}

export type Page = { default: ComponentType & { layout?: (page: ReactNode) => ReactNode } };

type Scripts = Record<string, () => Promise<Page>>;

// A page goes by its place in the folder of pages, its own or the one of a package.
export const byName = (scripts: Scripts): Scripts => Object.fromEntries(Object.entries(scripts).map(([path, load]) => [path.replace(/^.*?\/pages\/|\.tsx$/g, ''), load]));

const isOfAnotherWorkspace = (frame?: Frame) => frame !== undefined && frame.workspace.id !== meta('workspace')?.content;

// Starts the pages of one document. `layout` goes around every page that brings none of its own.
export function startApp(pages: Scripts, layout: (page: ReactNode) => ReactNode) {
    watchPageErrors();

    // After Back into this document Inertia draws its own copy of the page, which somebody else may have left in this tab.
    // The server just answered with what this member may see.
    window.history.replaceState({ ...window.history.state, page: undefined }, '');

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

    router.on('networkError', ({ detail: { error } }) => (isUnasked(error) ? false : tellFailure()));
    router.on('httpException', ({ detail: { response } }) => {
        if (response.status < 400) {
            window.location.reload();

            return false;
        }

        if (response.status === 419 || response.status === 410) {
            (response.status === 419 ? tellSessionOver : tellOutdated)();

            return false;
        }

        return tellFailure();
    });
    router.on('location', ({ detail: { versionChange } }) => void (versionChange && tellOutdatedUnlessLeaving()));
    // Without a network a script is missing for another reason, and the next request says so.
    window.addEventListener('vite:preloadError', () => navigator.onLine && tellOutdatedUnlessLeaving());

    const client = http.getClient();

    http.setClient({
        request: async (config) => {
            try {
                return await client.request(config);
            } catch (failure) {
                const refusal = (failure as { response?: { status: number; data: string } }).response;

                if (refusal?.status === 419 && renewToken(refusal.data, config.headers?.['X-CSRF-TOKEN'] as string | undefined)) {
                    return client.request({ ...config, headers: { ...config.headers, 'X-CSRF-TOKEN': csrfToken() } });
                }

                throw failure;
            }
        },
    });

    // A redirect may lead to a page of another document: the sign-in once the session has ended, or a record a chat cites from
    // another workspace. The chat panel and every request of this one keep to the workspace it began with.
    let isOpen = false;
    const opened = new Map<string, Page['default']>();

    void createInertiaApp({
        strictMode: true,
        title: (title) => `${title} - Relaticle`,
        defaults: {
            visitOptions: (_href, options) => ({
                headers: { ...options.headers, 'X-CSRF-TOKEN': csrfToken() },
            }),
        },
        // A page that is loaded is given at once. A click while an import settles would write an address that Inertia then loses.
        resolve: (name, answer) => {
            const load = pages[name];

            if (isOpen && answer && (!load || isOfAnotherWorkspace(answer.props.frame as Frame | undefined))) {
                window.location.assign(answer.url);

                return new Promise<never>(() => {});
            }

            if (!load) {
                throw new Error(`No React page named ${name}.`);
            }

            const open = (page: Page['default']) => {
                opened.set(name, page);
                isOpen = true;
                nameOpeningPage(name);

                page.layout ??= layout;

                return page;
            };

            const loaded = opened.get(name);

            return loaded ? open(loaded) : load().then((script) => open(script.default));
        },
    });
}
