import { useEffect, useRef } from 'react';

const HOLD_FOR = 500;
const MAY_MOVE = 10;
const SWALLOW_FOR = 400;

type Point = { x: number; y: number };

// Safari on a phone sends no contextmenu event, so a finger held on something is timed here.
export function useLongPress(find: (target: EventTarget | null) => HTMLElement | null, pressed: (found: HTMLElement, at: Point) => void) {
    const latest = useRef({ find, pressed });

    latest.current = { find, pressed };

    useEffect(() => {
        const listeners = new AbortController();
        const listen = { signal: listeners.signal };
        let timer: ReturnType<typeof setTimeout> | undefined;
        let from: Point = { x: 0, y: 0 };
        let isHeld = false;
        let swallowUntil = 0;

        const start = (event: PointerEvent) => {
            const found = event.pointerType === 'mouse' ? null : latest.current.find(event.target);

            isHeld = false;
            swallowUntil = 0;

            if (!found) {
                return;
            }

            from = { x: event.clientX, y: event.clientY };
            timer = setTimeout(() => {
                isHeld = true;
                latest.current.pressed(found, from);
            }, HOLD_FOR);
        };

        const move = (event: PointerEvent) => {
            if (Math.hypot(event.clientX - from.x, event.clientY - from.y) > MAY_MOVE) {
                clearTimeout(timer);
            }
        };

        const end = () => {
            clearTimeout(timer);

            if (isHeld) {
                isHeld = false;
                swallowUntil = performance.now() + SWALLOW_FOR;
            }
        };

        // Lifting the finger also clicks what lies under it, which would open the record.
        const click = (event: MouseEvent) => {
            if (performance.now() < swallowUntil) {
                swallowUntil = 0;
                event.preventDefault();
                event.stopPropagation();
            }
        };

        window.addEventListener('pointerdown', start, listen);
        window.addEventListener('pointermove', move, listen);
        window.addEventListener('pointerup', end, listen);
        window.addEventListener('pointercancel', end, listen);
        window.addEventListener('click', click, { ...listen, capture: true });

        return () => {
            clearTimeout(timer);
            listeners.abort();
        };
    }, []);
}
