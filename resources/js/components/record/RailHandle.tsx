import { useCallback, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { useStrings } from '../../lib/strings';

const KEY = 'record-rail-width';
const STEP = 16;

type Bounds = { property: string; min: number; max: number };

declare global {
    interface Window {
        resizableWidths: Record<string, Bounds>;
        resizableWidthStore: { read(key: string): number | null; write(key: string, width: number | null): void };
    }
}

/** Changes the width of the details rail, which every record page shares. */
export function RailHandle() {
    const t = useStrings();
    const handle = useRef<HTMLDivElement>(null);
    const bounds = window.resizableWidths[KEY]!;
    const [isResizing, setIsResizing] = useState(false);
    const [size, setSize] = useState({ width: bounds.min, max: bounds.max });

    const rail = () => handle.current!.closest('.fi-record-layout')!.firstElementChild as HTMLElement;

    const widest = () => {
        const target = rail();
        const reserve = parseFloat(getComputedStyle(target).getPropertyValue('--resize-reserve')) || 0;

        return reserve > 0 ? Math.min(bounds.max, target.parentElement!.clientWidth - reserve) : bounds.max;
    };

    const clamp = useCallback((width: number, max: number) => Math.round(Math.min(max, Math.max(bounds.min, width))), [bounds]);

    const measure = () => {
        const max = widest();

        setSize({ width: clamp(window.resizableWidthStore.read(KEY) ?? rail().offsetWidth, max), max });
    };

    useLayoutEffect(() => {
        measure();
        window.addEventListener('resize', measure);

        return () => window.removeEventListener('resize', measure);
        // The handle reads the page each time, so one listener serves its whole life.
    }, []);

    const apply = (wanted: number, max = widest()) => {
        const width = clamp(wanted, max);

        document.documentElement.style.setProperty(bounds.property, `${width}px`);
        setSize({ width, max });

        return width;
    };

    const start = (event: PointerEvent<HTMLDivElement>) => {
        if (event.button !== 0) {
            return;
        }

        const grip = event.currentTarget;
        const edge = rail().getBoundingClientRect();
        const max = widest();
        const isRtl = document.dir === 'rtl';
        let dragged: number | null = null;

        const move = (moved: globalThis.PointerEvent) => {
            dragged = apply(isRtl ? edge.right - moved.clientX : moved.clientX - edge.left, max);
        };

        grip.setPointerCapture(event.pointerId);
        setIsResizing(true);
        document.documentElement.classList.add('fi-resizing');
        grip.addEventListener('pointermove', move);
        grip.addEventListener(
            'lostpointercapture',
            () => {
                grip.removeEventListener('pointermove', move);
                setIsResizing(false);
                document.documentElement.classList.remove('fi-resizing');

                if (dragged !== null) {
                    window.resizableWidthStore.write(KEY, dragged);
                }
            },
            { once: true },
        );
    };

    const press = (event: KeyboardEvent) => {
        const step = document.dir === 'rtl' ? -STEP : STEP;
        const wanted = { ArrowLeft: size.width - step, ArrowRight: size.width + step, Home: bounds.min, End: bounds.max }[event.key];

        if (wanted !== undefined) {
            event.preventDefault();
            window.resizableWidthStore.write(KEY, apply(wanted));
        }
    };

    const reset = () => {
        document.documentElement.style.removeProperty(bounds.property);
        window.resizableWidthStore.write(KEY, null);
        measure();
    };

    return (
        <div
            ref={handle}
            role="separator"
            aria-orientation="vertical"
            aria-label={t('record.resize_details')}
            aria-valuenow={size.width}
            aria-valuemin={bounds.min}
            aria-valuemax={size.max}
            tabIndex={0}
            className={`fi-resize-handle fi-record-rail-resize-handle ${isResizing ? 'fi-resize-handle-active' : ''}`}
            onPointerDown={start}
            onDoubleClick={reset}
            onKeyDown={press}
        />
    );
}
