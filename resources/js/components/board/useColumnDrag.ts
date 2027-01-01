import { useState, type PointerEvent as ReactPointerEvent } from 'react';
import { flushSync } from 'react-dom';
import { liftCopy, startPointerDrag } from '../../lib/pointer-drag';

const TOUCH_DELAY = 200;
const OWN_USE = 'button:not([data-column-handle]), a, input, [data-card]';

// Columns change places while one is dragged by its heading or by its empty room.
export function useColumnDrag(ids: string[], onDrop: (ids: string[]) => void) {
    const [dragged, setDragged] = useState<{ id: string; order: string[] } | null>(null);

    const start = (id: string) => (event: ReactPointerEvent<HTMLElement>) => {
        const column = event.currentTarget.closest<HTMLElement>('[data-column]');
        const row = column?.parentElement;

        if (event.button !== 0 || !column || !row || (event.target as Element).closest(OWN_USE)) {
            return;
        }

        const picked = { x: event.clientX, y: event.clientY };
        const grabbed = event.clientX - column.getBoundingClientRect().left;
        let copy: ReturnType<typeof liftCopy> | undefined;
        let latest = ids;

        startPointerDrag(event.nativeEvent, {
            touchDelay: TOUCH_DELAY,
            onStart: () => {
                copy = liftCopy(column, picked, 'opacity-95 transition-none');
                setDragged({ id, order: ids });
            },
            onMove: (point) => {
                copy?.follow(point);

                const left = point.x - grabbed;
                const width = column.offsetWidth;
                const at = latest.indexOf(id);
                const before = latest.filter((other, index) => {
                    const box = other === id ? null : row.querySelector<HTMLElement>(`:scope > [data-column="${CSS.escape(other)}"]`)?.getBoundingClientRect();

                    return box && box.left + box.width / 2 < (index < at ? left : left + width);
                });
                const rest = latest.filter((other) => other !== id);
                const order = [...rest.slice(0, before.length), id, ...rest.slice(before.length)];

                if (order.join() !== latest.join()) {
                    latest = order;
                    // The next move measures the columns, and a quick drop comes before React would draw them.
                    flushSync(() => setDragged({ id, order }));
                }
            },
            onEnd: (isDropped) => {
                copy?.remove();
                setDragged(null);

                if (isDropped && latest.join() !== ids.join()) {
                    onDrop(latest);
                }
            },
        });
    };

    return { dragged: dragged?.id ?? null, order: dragged?.order ?? ids, start };
}
