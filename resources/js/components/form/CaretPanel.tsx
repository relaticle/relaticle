import { useEffect, useLayoutEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { cn } from 'cn';

const GAP = 8;
const MIN_HEIGHT = 160;
const MAX_HEIGHT = 448;

type Props = { id?: string; near: Element; anchor: () => DOMRect | null; label: string; active: unknown; className?: string; children: ReactNode };

// A list that hangs from the caret or from a field, while the keys still go to the text.
export function CaretPanel({ id, near, anchor, label, active, className, children }: Props) {
    const panel = useRef<HTMLDivElement>(null);
    const caretBox = useRef(anchor);

    caretBox.current = anchor;

    const place = useRef(() => {
        const element = panel.current;
        const caret = caretBox.current();

        if (!element || !caret) {
            return;
        }

        const { offsetTop = 0, height = window.innerHeight } = window.visualViewport ?? {};
        const below = offsetTop + height - caret.bottom - GAP * 2;
        const above = caret.top - offsetTop - GAP * 2;

        element.style.maxHeight = '';

        const isAbove = element.offsetHeight > below && above > below;

        element.style.maxHeight = `${Math.max(Math.min(isAbove ? above : below, MAX_HEIGHT), MIN_HEIGHT)}px`;

        // The dialog holds the panel, outside the part that scrolls, so its place is measured against the dialog.
        const origin = element.offsetParent?.getBoundingClientRect() ?? new DOMRect();
        const top = isAbove ? caret.top - element.offsetHeight - GAP : caret.bottom + GAP;
        const left = Math.min(caret.left, window.innerWidth - element.offsetWidth - GAP);

        element.style.top = `${top - origin.top}px`;
        element.style.left = `${Math.max(left, GAP) - origin.left}px`;
    }).current;

    useLayoutEffect(place);

    useEffect(() => {
        document.addEventListener('scroll', place, { capture: true, passive: true });
        window.addEventListener('resize', place);
        window.visualViewport?.addEventListener('resize', place);

        return () => {
            document.removeEventListener('scroll', place, { capture: true });
            window.removeEventListener('resize', place);
            window.visualViewport?.removeEventListener('resize', place);
        };
    }, [place]);

    // New Chrome versions answer a scroll with a promise, which React would take for a cleanup.
    useEffect(() => void panel.current?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }), [active]);

    return createPortal(
        <div ref={panel} id={id} role="listbox" aria-label={label} className={cn('absolute z-50 w-72 overflow-y-auto overscroll-contain rounded-lg bg-popover p-1 text-popover-foreground shadow-md ring-1 ring-foreground/10', className)}>
            {children}
        </div>,
        near.closest('[role=dialog]') ?? document.body,
    );
}
