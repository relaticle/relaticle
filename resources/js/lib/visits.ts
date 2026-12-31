import { router } from '@inertiajs/react';
import { useRef, type MouseEvent, type PointerEvent } from 'react';
import { isReactPage, useFrame, type Frame } from './frame';

const HOVERED_FOR = 75;
const KEPT_FOR = 5_000;
const SERVER_ERROR = 500;
// The answer to a page asked for ahead of the click, when opening it would change what the member kept.
const TOO_EARLY = 425;

let opening: string | null = null;
const unasked = new WeakSet<Error>();

// Nobody asked for a page read ahead yet, so its failure stays quiet until the click asks again.
export const isUnasked = (failure: Error) => unasked.has(failure);

// A page that refuses the member still shows its own document, and one that is out of order leaves the open page standing.
export const openPage = (url: string) =>
    router.visit(url, {
        onStart: () => (opening = url),
        onFinish: () => (opening = null),
        onHttpException: ({ status }) => {
            if (status >= SERVER_ERROR) {
                return;
            }

            router.flushAll();

            if (status === TOO_EARLY) {
                openPage(url);
            } else {
                window.location.assign(url);
            }

            return false;
        },
    });

export const goTo = (url: string, patterns: Frame['reactPages']) => (isReactPage(url, patterns) ? openPage(url) : window.location.assign(url));

const readAhead = (url: string) =>
    router.prefetch(
        url,
        {
            onNetworkError: (failure) => {
                unasked.add(failure);
                router.flushAll();

                if (opening === url) {
                    openPage(url);
                }
            },
        },
        { cacheFor: KEPT_FOR },
    );

const linkAt = ({ target }: { target: EventTarget }) => (target instanceof Element ? target.closest<HTMLAnchorElement>('a[href]') : null);

// A chat cites a record by an address that leads on to its page.
const isCited = (link: HTMLAnchorElement) => link.origin === window.location.origin && link.pathname.startsWith('/r/');

// Every link inside the frame, also one in a text the server wrote, opens a React page without a new document. Resting the
// mouse on a link reads its page ahead. A link with a query only waits for the click: it may change what the page keeps. So
// does a link that opens a form.
export function useVisits() {
    const { reactPages } = useFrame();
    const hovered = useRef<{ link: HTMLAnchorElement | null; timer?: number }>({ link: null });

    const onClick = (event: MouseEvent) => {
        const link = linkAt(event);
        const asksForTab = event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;

        if (!link || asksForTab || event.defaultPrevented || link.target || link.hash || link.hasAttribute('download')) {
            return;
        }

        if (isReactPage(link.href, reactPages) || isCited(link)) {
            clearTimeout(hovered.current.timer);
            event.preventDefault();
            openPage(link.href);
        }
    };

    const onPointerOver = (event: PointerEvent) => {
        const link = event.pointerType === 'mouse' ? linkAt(event) : null;

        if (link === hovered.current.link) {
            return;
        }

        clearTimeout(hovered.current.timer);

        const isVisit = link && !link.target && !link.search && !link.dataset.form && link.pathname !== window.location.pathname;
        const isAhead = isVisit && isReactPage(link.href, reactPages);

        hovered.current = { link, timer: isAhead ? window.setTimeout(() => readAhead(link.href), HOVERED_FOR) : undefined };
    };

    return { onClick, onPointerOver };
}
