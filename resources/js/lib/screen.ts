import { useEffect, useEffectEvent, useLayoutEffect, useRef, useState, useSyncExternalStore, type RefObject } from 'react';

declare global {
    interface Window {
        phoneScreen: MediaQueryList;
        avoidsSearchFocus: () => boolean;
    }
}

export const isPhone = () => window.phoneScreen.matches;
export const avoidsSearchFocus = () => window.avoidsSearchFocus();

// Safari before 17.4 has no checkVisibility().
export const isDrawn = (element: Element) => element.getClientRects().length > 0;

export const focusSoon = (selector: string) => {
    requestAnimationFrame(() => document.querySelector<HTMLElement>(selector)?.focus());
};

const watchPhone = (changed: () => void) => {
    window.phoneScreen.addEventListener('change', changed);

    return () => window.phoneScreen.removeEventListener('change', changed);
};

export const useIsPhone = () => useSyncExternalStore(watchPhone, isPhone, () => false);

// A menu leaves together with its button, once a list scrolls the button out of sight. On a phone it is a sheet of its own.
export function useLeaveWith(button: RefObject<Element | null>, isOpen: boolean, leave: () => void) {
    const onLeave = useEffectEvent(leave);

    useEffect(() => {
        if (!isOpen || !button.current || isPhone()) {
            return;
        }

        const observer = new IntersectionObserver(([seen]) => !seen?.isIntersecting && onLeave());

        observer.observe(button.current);

        return () => observer.disconnect();
    }, [button, isOpen]);
}

// Whether the place has less room than what should stand in it. The first picture already knows it.
export function useIsNarrow<Place extends HTMLElement>(needed: number) {
    const place = useRef<Place>(null);
    const [isNarrow, setIsNarrow] = useState(false);

    useLayoutEffect(() => {
        const shown = place.current;

        if (!shown) {
            return;
        }

        const look = () => setIsNarrow(shown.clientWidth < needed);
        const observer = new ResizeObserver(look);

        look();
        observer.observe(shown);

        return () => observer.disconnect();
    }, [needed]);

    return { place, isNarrow };
}
