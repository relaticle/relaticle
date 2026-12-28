import { usePage } from '@inertiajs/react';
import { createContext, useCallback, useContext } from 'react';

export type Strings = { [key: string]: string | Strings };
export type Translate = (key: string, replace?: Record<string, string | number>) => string;

// The words of a part that brings its own, such as a record over the list.
export const OwnStrings = createContext<Strings | null>(null);

export function useStrings(): Translate {
    const own = useContext(OwnStrings);
    const { strings: shared } = usePage<{ strings: Strings }>().props;
    const strings = own ?? shared;

    return useCallback(
        (key, replace = {}) => {
            const found = key.split('.').reduce<string | Strings | undefined>((node, part) => (typeof node === 'object' ? node[part] : undefined), strings);
            const text = typeof found === 'string' ? found : key;

            return text.replace(/:([a-z_]+)/gi, (match, name: string) => String(replace[name] ?? match));
        },
        [strings],
    );
}
