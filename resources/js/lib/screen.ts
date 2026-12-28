import { useSyncExternalStore } from 'react';

declare global {
    interface Window {
        phoneScreen?: MediaQueryList;
        avoidsSearchFocus?: () => boolean;
    }
}

export const isPhone = () => window.phoneScreen?.matches ?? false;
export const avoidsSearchFocus = () => window.avoidsSearchFocus?.() ?? false;

export const focusSoon = (selector: string) => {
    requestAnimationFrame(() => document.querySelector<HTMLElement>(selector)?.focus());
};

const watchPhone = (changed: () => void) => {
    window.phoneScreen?.addEventListener('change', changed);

    return () => window.phoneScreen?.removeEventListener('change', changed);
};

export const useIsPhone = () => useSyncExternalStore(watchPhone, isPhone, () => false);
