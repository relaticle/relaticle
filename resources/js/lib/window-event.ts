import { useEffect, useRef } from 'react';

export function useWindowEvent<Detail>(name: string, heard: (detail: Detail) => void) {
    const latest = useRef(heard);

    latest.current = heard;

    useEffect(() => {
        const listen = (event: Event) => latest.current((event as CustomEvent<Detail>).detail);

        window.addEventListener(name, listen);

        return () => window.removeEventListener(name, listen);
    }, [name]);
}

export function useWindowKey(pressed: (event: KeyboardEvent) => void) {
    const latest = useRef(pressed);

    latest.current = pressed;

    useEffect(() => {
        const press = (event: KeyboardEvent) => latest.current(event);

        window.addEventListener('keydown', press);

        return () => window.removeEventListener('keydown', press);
    }, []);
}

// An editor claims every Escape as its own, also when it has nothing to close.
export const isEscape = (event: KeyboardEvent, editor: string) => event.key === 'Escape' && (!event.defaultPrevented || (event.target instanceof Element && event.target.matches(editor)));
