import { swallowNextClick } from '../../lib/clicks';
import { columnSelector } from './columns';

const DRAG_THRESHOLD = 4;
const AUTO_SCROLL_EDGE = 48;
const AUTO_SCROLL_MAX_SPEED = 18;

type Slot = { th: HTMLElement; left: number; width: number; elements: HTMLElement[] };

const cellsOf = (table: HTMLTableElement, th: HTMLElement) => [...table.querySelectorAll<HTMLElement>(columnSelector('td', th.dataset.column))];

const createGhost = ({ th, elements }: Slot, table: HTMLTableElement, box: HTMLElement) => {
    const cells = elements.slice(1);
    const { top } = th.getBoundingClientRect();
    const bottom = Math.min(window.innerHeight, box.getBoundingClientRect().bottom, (cells.at(-1) ?? th).getBoundingClientRect().bottom);
    const ghost = document.createElement('div');

    ghost.className = 'pointer-events-none fixed z-61 overflow-hidden rounded-lg popover-surface';
    ghost.inert = true;
    Object.assign(ghost.style, { width: `${th.offsetWidth}px`, height: `${bottom - top}px` });
    ghost.append(
        ...[...cells, th].map((cell) => {
            const copy = document.createElement('div');
            const { font, color, padding } = getComputedStyle(cell);

            copy.className = 'absolute inset-x-0 box-border flex flex-col justify-center overflow-hidden border-b border-gray-200/60 bg-background dark:border-white/5';
            Object.assign(copy.style, { top: `${cell.getBoundingClientRect().top - top}px`, height: `${cell.offsetHeight}px`, font, color, padding });
            copy.append(...[...cell.children].filter((child) => !child.matches('[data-column-resize]')).map((child) => child.cloneNode(true)));

            return copy;
        }),
    );
    document.body.append(ghost);

    return ghost;
};

const dropIndex = (slots: Slot[], source: Slot, left: number) => {
    const start = slots.indexOf(source);
    const middle = (slot: Slot) => slot.left + slot.width / 2;
    const before = slots.slice(0, start).filter((slot) => middle(slot) < left).length;
    const after = slots.slice(start + 1).filter((slot) => middle(slot) < left + source.width).length;

    return Math.max(before + after, slots.filter((slot) => slot.th.dataset.pinned !== undefined).length);
};

const shiftColumns = (slots: Slot[], source: Slot, index: number) => {
    const order = slots.filter((slot) => slot !== source);
    let left = slots[0]?.left ?? 0;

    order.splice(index, 0, source);
    order.forEach((slot) => {
        const shift = left - slot.left;

        slot.elements.forEach((element) => {
            element.style.transform = shift ? `translateX(${shift}px)` : '';
        });
        left += slot.width;
    });
};

type Drag = { onStart: () => void; onDrop: (before: number | null) => void };

export const startColumnDrag = (event: PointerEvent, th: HTMLElement, { onStart, onDrop }: Drag) => {
    const table = th.closest('table');
    const box = th.closest<HTMLElement>('[data-table-box]');

    if (!table?.tHead || !box) {
        return;
    }

    const head = table.tHead;
    const headers = [...head.querySelectorAll<HTMLElement>('th[data-column]')];
    const slots = headers.map((header): Slot => ({ th: header, left: header.offsetLeft, width: header.offsetWidth, elements: [header, ...cellsOf(table, header)] }));
    const source = slots[headers.indexOf(th)] as Slot;
    const startIndex = slots.indexOf(source);
    const grabOffset = event.clientX - th.getBoundingClientRect().left;
    let pointer = { x: event.clientX, y: event.clientY };
    let ghost: HTMLElement | null = null;
    let index = startIndex;
    let moveFrame = 0;
    let scrollFrame = 0;

    const mark = (isDragged: boolean) => {
        source.elements.forEach((element) => element.toggleAttribute('data-dragged', isDragged));
        table.toggleAttribute('data-reordering', isDragged);
    };

    const update = () => {
        moveFrame = 0;

        if (!ghost) {
            return;
        }

        Object.assign(ghost.style, { left: `${pointer.x - grabOffset}px`, top: `${head.getBoundingClientRect().top}px` });

        const next = dropIndex(slots, source, pointer.x - grabOffset - table.getBoundingClientRect().left);

        if (next !== index) {
            index = next;
            shiftColumns(slots, source, index);
        }
    };

    const autoScroll = () => {
        const edges = box.getBoundingClientRect();
        const towardsLeft = AUTO_SCROLL_EDGE - (pointer.x - edges.left);
        const towardsRight = AUTO_SCROLL_EDGE - (edges.right - pointer.x);
        const pressure = Math.max(towardsLeft, towardsRight);
        const before = box.scrollLeft;

        scrollFrame = 0;

        if (pressure > 0) {
            box.scrollLeft += Math.sign(towardsRight - towardsLeft) * Math.ceil(AUTO_SCROLL_MAX_SPEED * Math.min(1, pressure / AUTO_SCROLL_EDGE));
        }

        if (box.scrollLeft !== before) {
            update();
            scrollFrame = requestAnimationFrame(autoScroll);
        }
    };

    const move = (moved: PointerEvent) => {
        pointer = { x: moved.clientX, y: moved.clientY };

        if (!ghost) {
            if (Math.abs(moved.clientX - event.clientX) < DRAG_THRESHOLD) {
                return;
            }

            onStart();
            window.getSelection()?.removeAllRanges();
            ghost = createGhost(source, table, box);
            mark(true);
            // The header that holds the pointer keeps its cursor wherever the pointer goes.
            th.setPointerCapture(event.pointerId);
        }

        moveFrame ||= requestAnimationFrame(update);
        scrollFrame ||= requestAnimationFrame(autoScroll);
    };

    const finish = (shouldDrop: boolean) => {
        document.removeEventListener('pointermove', move);
        document.removeEventListener('pointerup', up);
        document.removeEventListener('pointercancel', cancel);
        document.removeEventListener('keydown', escape);
        cancelAnimationFrame(moveFrame);
        cancelAnimationFrame(scrollFrame);

        if (!ghost) {
            return;
        }

        update();
        swallowNextClick();
        ghost.remove();
        mark(false);
        slots.forEach((slot) => slot.elements.forEach((element) => element.style.removeProperty('transform')));

        const edges = box.getBoundingClientRect();
        const isInside = pointer.x >= edges.left && pointer.x <= edges.right && pointer.y >= edges.top && pointer.y <= table.getBoundingClientRect().bottom;

        if (shouldDrop && isInside && index !== startIndex) {
            const next = slots.filter((slot) => slot !== source)[index];

            onDrop(next ? slots.indexOf(next) : null);
        }
    };

    const up = (released: PointerEvent) => {
        pointer = { x: released.clientX, y: released.clientY };
        finish(true);
    };
    const cancel = () => finish(false);
    const escape = (pressed: KeyboardEvent) => {
        if (pressed.key !== 'Escape') {
            return;
        }

        // The pointer is still down, and letting go of it over a header would open its menu.
        if (ghost) {
            window.addEventListener('pointerup', swallowNextClick, { once: true });
        }

        finish(false);
    };

    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', up);
    document.addEventListener('pointercancel', cancel);
    document.addEventListener('keydown', escape);
};
