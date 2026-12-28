import { swallowNextClick } from '../../lib/clicks';

const DRAG_THRESHOLD = 4;
const AUTO_SCROLL_EDGE = 48;
const AUTO_SCROLL_MAX_SPEED = 18;

type Slot = { th: HTMLElement; left: number; width: number; elements: HTMLElement[] };

const cellsOf = (table: HTMLTableElement, th: HTMLElement) => [...table.querySelectorAll<HTMLElement>(`td[data-resizable-column-id="${CSS.escape(th.dataset.resizableColumnId ?? '')}"]`)];

/** A copy of the real column follows the pointer, each cell at its own height and offset. */
const createGhost = ({ th, elements }: Slot, table: HTMLTableElement, box: HTMLElement) => {
    const cells = elements.slice(1);
    const { top } = th.getBoundingClientRect();
    const bottom = Math.min(window.innerHeight, box.getBoundingClientRect().bottom, (cells.at(-1) ?? th).getBoundingClientRect().bottom);
    const { font, color } = getComputedStyle(table);
    const ghost = document.createElement('div');

    ghost.className = 'fi-ta-column-drag-ghost';
    ghost.inert = true;
    Object.assign(ghost.style, { width: `${th.offsetWidth}px`, height: `${bottom - top}px`, font, color });
    ghost.append(
        ...[...cells, th].map((cell) => {
            const copy = document.createElement('div');

            copy.className = `${cell.className} fi-ta-column-drag-ghost-cell`;
            Object.assign(copy.style, { top: `${cell.getBoundingClientRect().top - top}px`, height: `${cell.offsetHeight}px`, padding: getComputedStyle(cell).padding });
            copy.append(...[...cell.children].filter((child) => !child.matches('.column-resize-handle-bar') && getComputedStyle(child).display !== 'none').map((child) => child.cloneNode(true)));

            return copy;
        }),
    );
    document.body.append(ghost);

    return ghost;
};

/** A neighbour swaps once the leading edge of the dragged column passes its middle. */
const dropIndex = (slots: Slot[], source: Slot, left: number) => {
    const start = slots.indexOf(source);
    const middle = (slot: Slot) => slot.left + slot.width / 2;
    const before = slots.slice(0, start).filter((slot) => middle(slot) < left).length;
    const after = slots.slice(start + 1).filter((slot) => middle(slot) < left + source.width).length;

    return Math.max(before + after, slots.filter((slot) => slot.th.dataset.columnPinned === '1').length);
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

/** Slides the pressed column with the pointer. `onDrop` gets the index of the header it now stands before. */
export const startColumnDrag = (event: PointerEvent, th: HTMLElement, { onStart, onDrop }: Drag) => {
    const table = th.closest('table');
    const box = th.closest<HTMLElement>('.fi-ta-content-ctn');

    if (!table?.tHead || !box) {
        return;
    }

    const head = table.tHead;
    const headers = [...head.querySelectorAll<HTMLElement>('th[data-resizable-column-id]')];
    const slots = headers.map((header): Slot => ({ th: header, left: header.offsetLeft, width: header.offsetWidth, elements: [header, ...cellsOf(table, header)] }));
    const source = slots[headers.indexOf(th)] as Slot;
    const startIndex = slots.indexOf(source);
    const grabOffset = event.clientX - th.getBoundingClientRect().left;
    let pointer = { x: event.clientX, y: event.clientY };
    let ghost: HTMLElement | null = null;
    let index = startIndex;
    let moveFrame = 0;
    let scrollFrame = 0;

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
            source.elements.forEach((element) => element.classList.add('fi-ta-column-dragging'));
            table.classList.add('fi-ta-reordering');
            document.body.classList.add('reordering-column');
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
        source.elements.forEach((element) => element.classList.remove('fi-ta-column-dragging'));
        table.classList.remove('fi-ta-reordering');
        document.body.classList.remove('reordering-column');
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
    const escape = (pressed: KeyboardEvent) => pressed.key === 'Escape' && finish(false);

    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', up);
    document.addEventListener('pointercancel', cancel);
    document.addEventListener('keydown', escape);
};
