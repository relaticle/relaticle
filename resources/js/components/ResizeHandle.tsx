import { useEffect, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { cn } from 'cn';

const STEP = 16;

type Bounds = { property: string; min: number; max: number };

declare global {
    interface Window {
        resizableWidths: Record<string, Bounds>;
        resizableWidthStore: { read(key: string): number | null; write(key: string, width: number | null): void };
    }
}

type Props = {
    storageKey: string;
    label: string;
    className?: string;
    // The edge it stands on: the leading one of a panel at the end of the page.
    edge?: 'start' | 'end';
    // The most the panel may take on this page.
    room?: (panel: HTMLElement) => number;
    // For a panel that shuts when it is dragged narrower than this.
    shut?: { below: number; onChange: (isShut: boolean) => void };
};

export function ResizeHandle({ storageKey, label, className, edge = 'end', room, shut }: Props) {
    const handle = useRef<HTMLDivElement>(null);
    const bounds = window.resizableWidths[storageKey]!;
    const [isResizing, setIsResizing] = useState(false);
    const [size, setSize] = useState({ width: bounds.min, max: bounds.max });

    const panel = () => handle.current!.parentElement!;
    const widest = () => Math.min(bounds.max, room?.(panel()) ?? bounds.max);
    const clamp = (width: number, max: number) => Math.round(Math.min(max, Math.max(bounds.min, width)));
    const growsLeft = () => (document.dir === 'rtl') !== (edge === 'start');
    const isShut = () => shut !== undefined && panel().offsetWidth < bounds.min;

    const measure = () => {
        const max = widest();

        setSize({ width: clamp(window.resizableWidthStore.read(storageKey) ?? panel().offsetWidth, max), max });
    };

    useLayoutEffect(measure, []);

    useEffect(() => {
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
        const box = panel().getBoundingClientRect();
        const max = widest();
        const isLeft = growsLeft();
        let closed = isShut();
        let dragged: number | null = null;

        const move = (moved: globalThis.PointerEvent) => {
            const wanted = isLeft ? box.right - moved.clientX : moved.clientX - box.left;

            if (shut && wanted < shut.below !== closed) {
                closed = !closed;
                shut.onChange(closed);
            }

            dragged = closed ? null : apply(wanted, max);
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
                    window.resizableWidthStore.write(storageKey, dragged);
                }
            },
            { once: true },
        );
    };

    const press = (event: KeyboardEvent) => {
        const step = growsLeft() ? -STEP : STEP;
        const wanted = { ArrowLeft: size.width - step, ArrowRight: size.width + step, Home: bounds.min, End: bounds.max }[event.key];

        if (wanted === undefined) {
            return;
        }

        event.preventDefault();

        if (shut && isShut()) {
            return wanted > size.width && shut.onChange(false);
        }

        if (shut && wanted < bounds.min) {
            return shut.onChange(true);
        }

        window.resizableWidthStore.write(storageKey, apply(wanted));
    };

    const reset = () => {
        document.documentElement.style.removeProperty(bounds.property);
        window.resizableWidthStore.write(storageKey, null);
        void Promise.all(
            panel()
                .getAnimations()
                .map(({ finished }) => finished),
        ).then(measure, () => {});
    };

    return (
        <div
            ref={handle}
            role="separator"
            aria-orientation="vertical"
            aria-label={label}
            aria-valuenow={size.width}
            aria-valuemin={bounds.min}
            aria-valuemax={size.max}
            tabIndex={0}
            data-resizing={isResizing || undefined}
            className={cn(
                'absolute inset-y-0 z-10 hidden w-2 cursor-col-resize touch-none outline-none select-none after:absolute after:inset-y-0 after:left-1/2 after:w-px after:-translate-x-1/2 after:transition-colors hover:after:bg-primary-500 hover:after:delay-300 focus-visible:after:bg-primary-500 focus-visible:after:delay-0 data-resizing:after:bg-primary-500 data-resizing:after:delay-0 pointer-coarse:w-5',
                edge === 'start' ? '-left-1 pointer-coarse:-left-2.5' : '-right-1 pointer-coarse:-right-2.5',
                className,
            )}
            onPointerDown={start}
            onDoubleClick={reset}
            onKeyDown={press}
        />
    );
}
