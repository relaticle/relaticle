import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { dayAfter } from '../../lib/days';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { RELATED_CHANGED } from '../../lib/related';
import { tellFailure } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import type { Day } from './types';

const IMPORT_READ_EVERY = 15_000;

// The page brings today along. Another day is read when it is asked for, and the old one stays until it is here.
export function useDay(today: Day) {
    const { url } = useFrame();
    const [shown, setShown] = useState(today);
    const [isBusy, setIsBusy] = useState(false);
    const asked = useRef<string | null>(null);
    const load = useRef<AbortController | null>(null);

    const show = async (day: string | null) => {
        const { signal } = (load.current = (load.current?.abort(), new AbortController()));

        asked.current = day;
        setIsBusy(true);

        try {
            setShown(await request<Day>(`${url}/meetings${day ? `?day=${day}` : ''}`, { signal }));
        } catch {
            if (!signal.aborted) {
                asked.current = shown.day;
                tellFailure();
            }
        } finally {
            if (!signal.aborted) {
                setIsBusy(false);
            }
        }
    };

    const isImporting = shown.import !== null;

    useWindowEvent(RELATED_CHANGED, () => void show(asked.current));

    const readAgain = useEffectEvent(() => void show(asked.current));

    useEffect(() => {
        const timer = isImporting ? setInterval(() => !document.hidden && readAgain(), IMPORT_READ_EVERY) : undefined;

        return () => clearInterval(timer);
    }, [isImporting]);

    useEffect(() => () => load.current?.abort(), []);

    return { shown, isBusy, show, step: (days: number) => void show(dayAfter(asked.current ?? shown.day, days)) };
}
