import { swallowNextClick } from './clicks';

const START_DISTANCE = 5;
const SCROLL_EDGE = 48;
const SCROLL_SPEED = 18;

export type Point = { x: number; y: number };

// Below zero towards the start of the box, above zero towards its end, and faster closer to the edge.
const pull = (at: number, start: number, end: number) => {
    const [before, after] = [SCROLL_EDGE - (at - start), SCROLL_EDGE - (end - at)];
    const pressure = Math.max(before, after);

    return pressure > 0 && at >= start && at <= end ? Math.sign(after - before) * Math.ceil((SCROLL_SPEED * pressure) / SCROLL_EDGE) : 0;
};

const scrollNear = ({ x, y }: Point) => {
    let box = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-drag-scroll]');

    while (box) {
        const edges = box.getBoundingClientRect();

        box.scrollBy(pull(x, edges.left, edges.right), pull(y, edges.top, edges.bottom));
        box = box.parentElement?.closest<HTMLElement>('[data-drag-scroll]');
    }
};

// A copy of an element that follows the pointer from where it was picked up.
export const liftCopy = (element: HTMLElement, from: Point, className: string) => {
    const box = element.getBoundingClientRect();
    const copy = element.cloneNode(true) as HTMLElement;

    copy.inert = true;
    copy.className = `${element.className} pointer-events-none ${className}`;
    Object.assign(copy.style, { position: 'fixed', zIndex: '61', margin: '0', left: `${box.left}px`, top: `${box.top}px`, width: `${box.width}px`, height: `${box.height}px` });
    document.body.append(copy);

    return {
        follow: ({ x, y }: Point) => copy.style.setProperty('translate', `${x - from.x}px ${y - from.y}px`),
        remove: () => copy.remove(),
    };
};

// `onMove` runs on every frame, so the drag keeps up with a box that scrolls under a resting pointer.
type Drag = { touchDelay: number; onStart: () => void; onMove: (point: Point) => void; onEnd: (isDropped: boolean) => void };

// A mouse drags once it moves. A finger drags after it rests, because until then it scrolls.
export const startPointerDrag = (event: PointerEvent, { touchDelay, onStart, onMove, onEnd }: Drag) => {
    const isTouch = event.pointerType === 'touch';
    const from = { x: event.clientX, y: event.clientY };
    let point = from;
    let isDragging = false;
    let frame = 0;

    const follow = () => {
        scrollNear(point);
        onMove(point);
        frame = requestAnimationFrame(follow);
    };

    const begin = () => {
        isDragging = true;
        window.getSelection()?.removeAllRanges();
        document.body.classList.add('cursor-grabbing', 'select-none');
        onStart();
        follow();
    };

    const move = (moved: PointerEvent) => {
        point = { x: moved.clientX, y: moved.clientY };

        if (isDragging || Math.hypot(point.x - from.x, point.y - from.y) < START_DISTANCE) {
            return;
        }

        if (isTouch) {
            finish(false);
        } else {
            begin();
        }
    };

    const finish = (isDropped: boolean) => {
        window.clearTimeout(hold);
        cancelAnimationFrame(frame);
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', drop);
        window.removeEventListener('pointercancel', cancel);
        window.removeEventListener('keydown', escape);
        window.removeEventListener('touchmove', keepStill);
        window.removeEventListener('contextmenu', keepStill);

        if (isDragging) {
            isDragging = false;
            document.body.classList.remove('cursor-grabbing', 'select-none');
            swallowNextClick();
            onEnd(isDropped);
        }
    };

    // A quick drag can end before the next frame, so the drop aims once more.
    const drop = ({ clientX: x, clientY: y }: PointerEvent) => {
        if (isDragging) {
            onMove({ x, y });
        }

        finish(true);
    };
    const cancel = () => finish(false);
    const escape = (pressed: KeyboardEvent) => {
        if (pressed.key !== 'Escape') {
            return;
        }

        // The pointer is still down, and letting go of it over the same card would click that card.
        if (isDragging) {
            window.addEventListener('pointerup', swallowNextClick, { once: true });
        }

        finish(false);
    };
    const keepStill = (moved: Event) => isDragging && moved.cancelable && moved.preventDefault();
    const hold = isTouch ? window.setTimeout(begin, touchDelay) : 0;

    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', drop);
    window.addEventListener('pointercancel', cancel);
    window.addEventListener('keydown', escape);
    window.addEventListener('touchmove', keepStill, { passive: false });
    window.addEventListener('contextmenu', keepStill);
};
