import { useEffect, useRef } from 'react';

/** Hears an event that Alpine or Livewire sends to the window. */
export function useWindowEvent<Detail>(name: string, heard: (detail: Detail) => void) {
    const latest = useRef(heard);

    latest.current = heard;

    useEffect(() => {
        const listen = (event: Event) => latest.current((event as CustomEvent<Detail>).detail);

        window.addEventListener(name, listen);

        return () => window.removeEventListener(name, listen);
    }, [name]);
}
