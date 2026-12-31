import { useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';
import { swallowNextClick } from './clicks';

const START_DISTANCE = 4;
const TOUCH_DELAY = 200;

export function useDragOrder(keys: string[], commit: (keys: string[]) => void) {
    const [order, setOrder] = useState<string[] | null>(null);
    const latest = useRef(keys);

    const start = (key: string) => (event: ReactPointerEvent<HTMLElement>) => {
        const list = event.currentTarget.closest('[data-drag-key]')?.parentElement;

        if (!list || event.button !== 0) {
            return;
        }

        const from = event.clientY;
        const armedAt = event.timeStamp + (event.pointerType === 'touch' ? TOUCH_DELAY : 0);
        let dragging = false;

        const move = (moved: PointerEvent) => {
            if (!dragging && Math.abs(moved.clientY - from) < START_DISTANCE) {
                return;
            }

            if (!dragging && moved.timeStamp < armedAt) {
                stop();

                return;
            }

            dragging = true;
            moved.preventDefault();

            const others = [...list.querySelectorAll<HTMLElement>(':scope > [data-drag-key]')].filter((row) => row.dataset.dragKey !== key);
            const above = others.filter((row) => {
                const box = row.getBoundingClientRect();

                return moved.clientY > box.top + box.height / 2;
            }).length;
            const next = others.map((row) => row.dataset.dragKey as string);

            next.splice(above, 0, key);
            latest.current = next;
            setOrder(next);
        };

        const stop = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', drop);
            window.removeEventListener('pointercancel', stop);
            setOrder(null);
        };

        const drop = () => {
            stop();

            if (dragging) {
                swallowNextClick();

                if (latest.current.join() !== keys.join()) {
                    commit(latest.current);
                }
            }
        };

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', drop);
        window.addEventListener('pointercancel', stop);
    };

    return { order: order ?? keys, start };
}
