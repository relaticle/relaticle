import { useRef, useState } from 'react';
import { request } from '../../lib/http';
import type { FormOption } from './types';

const TYPING_DELAY = 250;

// Finds records of some types while the member types. Only the answer to the newest words counts.
export function useRecordSearch(url: string, types: string[], limits: Record<string, string> = {}) {
    const [found, setFound] = useState<FormOption[]>([]);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
    const running = useRef<{ timer?: number; load?: AbortController }>({});

    const search = (text: string, delay = TYPING_DELAY) => {
        setStatus('loading');
        clearTimeout(running.current.timer);
        running.current.load?.abort();
        running.current.timer = window.setTimeout(async () => {
            const load = (running.current.load = new AbortController());
            const query = new URLSearchParams([...types.map((type) => ['types[]', type]), ...Object.entries({ search: text, ...limits })]);

            try {
                setFound(await request<FormOption[]>(`${url}?${query}`, { signal: load.signal }));
                setStatus('ready');
            } catch {
                if (!load.signal.aborted) {
                    setFound([]);
                    setStatus('failed');
                }
            }
        }, delay);
    };

    return { found, status, search, forget: () => setFound([]) };
}
