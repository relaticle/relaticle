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

export function RailHandle() {
    const t = useStrings();
    const handle = useRef<HTMLDivElement>(null);
    const bounds = window.resizableWidths[KEY]!;
    const [isResizing, setIsResizing] = useState(false);
    const [size, setSize] = useState({ width: bounds.min, max: bounds.max });

    const rail = () => handle.current!.parentElement!;
    const widest = () => Math.min(bounds.max, rail().parentElement!.clientWidth - parseFloat(getComputedStyle(rail()).getPropertyValue('--record-pane-min-width')));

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
        grip.addEventListener('pointermove', move);
        grip.addEventListener(
            'lostpointercapture',
            () => {
                grip.removeEventListener('pointermove', move);
                setIsResizing(false);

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
            data-resizing={isResizing || undefined}
            className="absolute inset-y-0 -right-1 z-10 hidden w-2 cursor-col-resize touch-none outline-none select-none after:absolute after:inset-y-0 after:left-1/2 after:w-px after:-translate-x-1/2 after:transition-colors hover:after:bg-primary-500 hover:after:delay-300 focus-visible:after:bg-primary-500 focus-visible:after:delay-0 data-resizing:after:bg-primary-500 data-resizing:after:delay-0 record-split:block pointer-coarse:-right-2.5 pointer-coarse:w-5"
            onPointerDown={start}
            onDoubleClick={reset}
            onKeyDown={press}
        />
    );
}
