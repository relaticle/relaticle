import { swallowNextClick } from '../../lib/clicks';
import { MAX_WIDTH, MIN_WIDTH } from './columns';

const DRAG_THRESHOLD = 4;

export const clampWidth = (width: number) => Math.round(Math.min(MAX_WIDTH, Math.max(MIN_WIDTH, width)));

const inset = (element: Element) => {
    const style = getComputedStyle(element);

    return (['paddingLeft', 'paddingRight', 'borderLeftWidth', 'borderRightWidth'] as const).reduce((total, property) => total + parseFloat(style[property]), 0);
};

/** The width the widest value and the header ask for. */
export const contentWidth = (th: HTMLElement) => {
    const cells = [...(th.closest('table')?.querySelectorAll<HTMLElement>(`td[data-resizable-column-id="${CSS.escape(th.dataset.resizableColumnId ?? '')}"]`) ?? [])];
    const measured = [
        { box: th, content: th.querySelector<HTMLElement>('.fi-ta-resizable-label') },
        ...cells.map((cell) => ({ box: cell, content: cell.querySelector<HTMLElement>('.fi-ta-cell-content > *') })),
    ].flatMap(({ box, content }) => (content ? [{ box, content }] : []));

    // Every write comes before the first read, because a read between writes lays the whole table out again.
    measured.forEach(({ content }) => Object.assign(content.style, { width: 'max-content', maxWidth: 'none' }));

    const widths = measured.map(({ box, content }) => content.getBoundingClientRect().width + inset(box));

    measured.forEach(({ content }) => Object.assign(content.style, { width: '', maxWidth: '' }));

    return clampWidth(Math.ceil(Math.max(0, ...widths)));
};

type Resize = { onMove: (width: number) => void; onDone: (width: number) => void };

export const startColumnResize = (event: PointerEvent, th: HTMLElement, { onMove, onDone }: Resize) => {
    const handle = event.currentTarget as HTMLElement;
    const box = th.closest<HTMLElement>('.fi-ta-content-ctn');

    if (event.button !== 0 || !box) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    if (document.activeElement instanceof HTMLElement && document.activeElement.closest('thead')) {
        document.activeElement.blur();
    }

    const startWidth = th.offsetWidth;
    const left = th.getBoundingClientRect().left - box.getBoundingClientRect().left + box.scrollLeft;
    const guide = document.createElement('div');
    let width = startWidth;
    let frame = 0;

    guide.className = 'column-resize-guideline';
    guide.style.height = `${th.closest('table')?.offsetHeight ?? 0}px`;
    box.append(guide);
    handle.classList.add('active');
    document.body.classList.add('resizing-column');

    const draw = () => {
        frame = 0;
        onMove(width);
    };

    const move = (moved: PointerEvent) => {
        if (moved.pointerId !== event.pointerId || moved.pageX === event.pageX) {
            return;
        }

        width = clampWidth(startWidth + moved.pageX - event.pageX);
        frame ||= requestAnimationFrame(draw);
        Object.assign(guide.style, { display: 'block', left: `${left + width}px` });
    };

    const stop = (released: PointerEvent) => {
        if (released.pointerId !== event.pointerId) {
            return;
        }

        document.removeEventListener('pointermove', move);
        document.removeEventListener('pointerup', stop);
        document.removeEventListener('pointercancel', stop);
        cancelAnimationFrame(frame);
        guide.remove();
        handle.classList.remove('active');
        document.body.classList.remove('resizing-column');

        if (Math.abs(released.pageX - event.pageX) >= DRAG_THRESHOLD) {
            swallowNextClick();
        }

        if (width !== startWidth) {
            onDone(width);
        }
    };

    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', stop);
    document.addEventListener('pointercancel', stop);
};
