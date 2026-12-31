import { useState, type PointerEvent as ReactPointerEvent } from 'react';
import { liftCopy, startPointerDrag, type Point } from '../../lib/pointer-drag';
import { isSameSpot, type Move, type Spot } from './types';

const TOUCH_DELAY = 150;
// What has its own use inside a card.
const OWN_USE = 'button, a:not([data-card-title]), input';

// `height` is the room the card needs where it would land.
export type CardDrag = Move & { height: number };

const spotAt = ({ x, y }: Point, card: string) => {
    const cell = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-cell]');

    if (!cell) {
        return null;
    }

    const above = [...cell.querySelectorAll<HTMLElement>('[data-card]')].filter((other) => {
        const box = other.getBoundingClientRect();

        return other.dataset.card !== card && y > box.top + box.height / 2;
    });

    return { to: { lane: cell.dataset.lane ?? null, column: cell.dataset.cell ?? '' }, after: above.at(-1)?.dataset.card ?? null };
};

const isInside = ({ x, y }: Point, box: DOMRect) => x >= box.left && x <= box.right && y >= box.top && y <= box.bottom;

export function useCardDrag(onDrop: (move: Move) => void) {
    const [drag, setDrag] = useState<CardDrag | null>(null);

    const start = (card: string, from: Spot, above: string | null) => (event: ReactPointerEvent<HTMLElement>) => {
        const element = event.currentTarget;
        const board = element.closest('[data-board]');

        if (event.button !== 0 || !board || (event.target as Element).closest(OWN_USE)) {
            return;
        }

        const origin = { card, from, to: from, after: above, height: element.offsetHeight };
        const picked = { x: event.clientX, y: event.clientY };
        let copy: ReturnType<typeof liftCopy> | undefined;
        let latest: CardDrag = origin;

        const aim = (next: Pick<Move, 'to' | 'after'>) => {
            if (next.after !== latest.after || !isSameSpot(next.to, latest.to)) {
                latest = { ...origin, ...next };
                setDrag(latest);
            }
        };

        startPointerDrag(event.nativeEvent, {
            touchDelay: TOUCH_DELAY,
            onStart: () => {
                copy = liftCopy(element, picked, 'rotate-[2.5deg] scale-102 shadow-xl transition-none motion-reduce:rotate-0 motion-reduce:scale-100');
                setDrag(origin);
            },
            onMove: (point) => {
                copy?.follow(point);

                // Between two columns the card stays aimed at the last one. Beside the board it goes back.
                if (!isInside(point, board.getBoundingClientRect())) {
                    aim(origin);
                } else {
                    const spot = spotAt(point, card);

                    if (spot) {
                        aim(spot);
                    }
                }
            },
            onEnd: (isDropped) => {
                copy?.remove();
                setDrag(null);

                if (isDropped && (latest.after !== above || !isSameSpot(latest.to, from))) {
                    onDrop({ card, from, to: latest.to, after: latest.after });
                }
            },
        });
    };

    return { drag, start };
}
