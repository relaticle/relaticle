import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

type Strings = { [key: string]: string | Strings };
export type Translate = (key: string, replace?: Record<string, string | number>) => string;

export function useStrings(): Translate {
    const { strings } = usePage<{ strings: Strings }>().props;

    return useCallback(
        (key, replace = {}) => {
            const found = key.split('.').reduce<string | Strings | undefined>((node, part) => (typeof node === 'object' ? node[part] : undefined), strings);
            const text = typeof found === 'string' ? found : key;

            return text.replace(/:([a-z_]+)/gi, (match, name: string) => String(replace[name] ?? match));
        },
        [strings],
    );
}
