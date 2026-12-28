import { swallowNextClick } from '../../lib/clicks';
import type { CompaniesPage } from './types';

type Bounds = CompaniesPage['limits']['width'];

const DRAG_THRESHOLD = 4;

const clampWidth = (width: number, { min, max }: Bounds) => Math.round(Math.min(max, Math.max(min, width)));

const inset = (element: Element) => {
    const style = getComputedStyle(element);

    return (['paddingLeft', 'paddingRight', 'borderLeftWidth', 'borderRightWidth'] as const).reduce((total, property) => total + parseFloat(style[property]), 0);
};

export const contentWidth = (th: HTMLElement, bounds: Bounds) => {
    const cells = [...(th.closest('table')?.querySelectorAll<HTMLElement>(`td[data-resizable-column-id="${CSS.escape(th.dataset.resizableColumnId ?? '')}"]`) ?? [])];
    const measured = [
        { box: th, content: th.querySelector<HTMLElement>('.fi-ta-resizable-label') },
        ...cells.map((cell) => ({ box: cell, content: cell.querySelector<HTMLElement>('.fi-ta-cell-content > *') })),
    ].flatMap(({ box, content }) => (content ? [{ box, content }] : []));

    // Every write comes before the first read, because a read between writes lays the whole table out again.
    measured.forEach(({ content }) => Object.assign(content.style, { width: 'max-content', maxWidth: 'none' }));

    const widths = measured.map(({ box, content }) => content.getBoundingClientRect().width + inset(box));

    measured.forEach(({ content }) => Object.assign(content.style, { width: '', maxWidth: '' }));

    return clampWidth(Math.ceil(Math.max(0, ...widths)), bounds);
};

type Resize = { bounds: Bounds; onMove: (width: number) => void; onDone: (width: number) => void };

export const startColumnResize = (event: PointerEvent, th: HTMLElement, { bounds, onMove, onDone }: Resize) => {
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

        width = clampWidth(startWidth + moved.pageX - event.pageX, bounds);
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
