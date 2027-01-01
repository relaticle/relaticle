import { useEffect, useEffectEvent } from 'react';

export function useWindowEvent<Detail>(name: string, heard: (detail: Detail) => void) {
    const onEvent = useEffectEvent(heard);

    useEffect(() => {
        const listen = (event: Event) => onEvent((event as CustomEvent<Detail>).detail);

        window.addEventListener(name, listen);

        return () => window.removeEventListener(name, listen);
    }, [name]);
}

export function useWindowKey(pressed: (event: KeyboardEvent) => void) {
    const onKey = useEffectEvent(pressed);

    useEffect(() => {
        const press = (event: KeyboardEvent) => onKey(event);

        window.addEventListener('keydown', press);

        return () => window.removeEventListener('keydown', press);
    }, []);
}

// An editor claims every Escape as its own, also when it has nothing to close.
export const isEscape = (event: KeyboardEvent, editor: string) => event.key === 'Escape' && (!event.defaultPrevented || (event.target instanceof Element && event.target.matches(editor)));

export const isWriting = (target: EventTarget | null) => target instanceof HTMLElement && (target.isContentEditable || target.closest('input, textarea, select') !== null);
