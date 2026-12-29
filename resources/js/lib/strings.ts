import { usePage } from '@inertiajs/react';
import { createContext, useCallback, useContext, useMemo } from 'react';

export type Strings = { [key: string]: string | string[] | Strings };
export type Translate = (key: string, replace?: Record<string, string | number>) => string;

// The words of a part that brings its own, such as a record over the list.
export const OwnStrings = createContext<Strings | null>(null);

const find = (strings: Strings, key: string) =>
    key.split('.').reduce<string | string[] | Strings | undefined>((node, part) => (typeof node === 'object' && !Array.isArray(node) ? node[part] : undefined), strings);

const fill = (text: string, replace: Record<string, string | number>) => text.replace(/:([a-z_]+)/gi, (match, name: string) => String(replace[name] ?? match));

export const translator =
    (strings: Strings): Translate =>
    (key, replace = {}) => {
        const found = find(strings, key);

        return fill(typeof found === 'string' ? found : key, replace);
    };

const useWords = () => {
    const own = useContext(OwnStrings);
    const { strings: shared } = usePage<{ strings: Strings }>().props;

    return own ?? shared;
};

export function useStrings(): Translate {
    const strings = useWords();

    return useMemo(() => translator(strings), [strings]);
}

// A text that depends on a number comes as a list: the one for none, for one and for many.
export function useCounted() {
    const strings = useWords();

    return useCallback(
        (key: string, count: number) => {
            const texts = find(strings, key);

            return Array.isArray(texts) ? fill(texts[Math.min(count, texts.length - 1)] ?? '', { count }) : key;
        },
        [strings],
    );
}
