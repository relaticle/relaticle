import { useState } from 'react';

const KEY = 'phone-board-folds';

type Folds = Record<string, boolean>;

const saved = (): Folds => {
    try {
        return (JSON.parse(localStorage.getItem(KEY) ?? '{}') as Folds | null) ?? {};
    } catch {
        return {};
    }
};

// Which stages are open on this phone. It never changes the board other people see.
export function useFolds() {
    const [open, setOpen] = useState(saved);

    const set = (keys: string[], isOpen: boolean) => {
        const next = { ...open, ...Object.fromEntries(keys.map((key) => [key, isOpen])) };

        setOpen(next);

        try {
            localStorage.setItem(KEY, JSON.stringify(next));
        } catch {
            // Private browsing can refuse storage. The stage still folds until the page is left.
        }
    };

    return { isOpen: (key: string, startsFolded: boolean) => open[key] ?? !startsFolded, set };
}
