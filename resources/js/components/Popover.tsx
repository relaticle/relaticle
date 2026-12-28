import { useCallback, useEffect, useLayoutEffect, useRef, type AriaRole, type CSSProperties, type KeyboardEvent, type ReactNode } from 'react';
import { avoidsSearchFocus, isPhone } from '../lib/screen';
import { SheetBar } from './SheetBar';

const EDGE = 16;
const FIRST_STOP = 'input:not([type=hidden]), select';
const CHOSEN = '[aria-selected=true], [aria-checked=true]';

type Props = {
    children: ReactNode;
    /** Names the sheet a phone shows instead of a popover. */
    title: string;
    onClose: () => void;
    onBack?: () => void;
    className?: string;
    align?: 'start' | 'end' | 'side';
    gap?: number;
    role?: AriaRole;
    label?: string;
    /** What the popover hangs from. It is the element around the popover unless this names another. */
    anchor?: HTMLElement | null;
    trapsArrows?: boolean;
    /** Opens on the side with room for it, and closes when the page moves under it. */
    detached?: boolean;
};

export function Popover({ children, title, onClose, onBack, className = '', align = 'start', gap = 6, role, label, anchor, trapsArrows = true, detached = false }: Props) {
    const root = useRef<HTMLDivElement>(null);
    const handlers = useRef({ onClose, onBack });

    handlers.current = { onClose, onBack };

    const place = useCallback(() => {
        const pop = root.current;
        const from = (anchor ?? pop?.parentElement)?.getBoundingClientRect();

        if (!pop || !from) {
            return;
        }

        const roomBelow = window.innerHeight - from.bottom - gap - EDGE;
        const roomAbove = from.top - gap - EDGE;

        pop.style.removeProperty('--menu-room');

        const opensAbove = detached && pop.offsetHeight > roomBelow && roomAbove > roomBelow;

        pop.style.setProperty('--menu-room', `${align === 'side' ? window.innerHeight - EDGE * 2 : opensAbove ? roomAbove : roomBelow}px`);

        const { width, height } = pop.getBoundingClientRect();
        const start = align === 'side' ? from.right + gap : align === 'end' ? from.right - width : from.left;
        const top = align === 'side' ? from.top : opensAbove ? from.top - gap - height : from.bottom + gap;
        // The sidebar beside a table never covers what hangs from the table.
        const minLeft = Math.max(EDGE / 2, ((detached && anchor?.closest('.fi-ta')?.getBoundingClientRect().left) || 0) + EDGE / 2);

        pop.style.left = `${Math.max(minLeft, Math.min(start, document.documentElement.clientWidth - width - EDGE / 2))}px`;
        pop.style.top = `${align === 'side' ? Math.max(EDGE, Math.min(top, window.innerHeight - height - EDGE)) : top}px`;
    }, [align, anchor, detached, gap]);

    useLayoutEffect(place);

    useEffect(() => {
        const pop = root.current;
        const trigger = anchor ?? pop?.parentElement;

        if (!pop || !trigger) {
            return;
        }

        const isInside = (target: EventTarget | null) => {
            const all = [...document.querySelectorAll('[data-popover]')];
            const from = target instanceof Element ? target.closest('[data-popover]') : null;

            // A menu opened from inside this one is drawn after it, at the end of the page.
            return target instanceof Node && (pop.contains(target) || trigger.contains(target) || (from !== null && all.indexOf(from) > all.indexOf(pop)));
        };
        const close = () => handlers.current.onClose();
        const pressed = (event: MouseEvent) => !isInside(event.target) && !isPhone() && close();
        const focusLeft = (event: FocusEvent) => event.relatedTarget && !isInside(event.relatedTarget) && !isPhone() && close();
        const escaped = (event: globalThis.KeyboardEvent) => {
            if (event.key !== 'Escape' || [...document.querySelectorAll('[data-popover]')].at(-1) !== pop) {
                return;
            }

            event.stopPropagation();

            if (handlers.current.onBack) {
                handlers.current.onBack();

                return;
            }

            close();
            (trigger.matches('button, [tabindex]') ? trigger : trigger.querySelector<HTMLElement>('[data-pop-trigger]'))?.focus();
        };

        const opened = trigger.getBoundingClientRect();
        const moved = () => {
            const { left, top } = trigger.getBoundingClientRect();

            if (!detached) {
                place();
            } else if ((left !== opened.left || top !== opened.top) && !isPhone()) {
                close();
            }
        };

        document.addEventListener('mousedown', pressed, true);
        document.addEventListener('keydown', escaped, true);
        window.addEventListener('resize', moved);
        window.addEventListener('scroll', moved, true);
        pop.addEventListener('focusout', focusLeft);
        pop.addEventListener('sheet-close', close);

        const stop = avoidsSearchFocus() ? null : pop.querySelector<HTMLElement>(FIRST_STOP);

        (stop ?? pop.querySelector<HTMLElement>(CHOSEN) ?? pop.querySelector<HTMLElement>('[data-pop-item]:not(:disabled)'))?.focus({ preventScroll: true });

        return () => {
            document.removeEventListener('mousedown', pressed, true);
            document.removeEventListener('keydown', escaped, true);
            window.removeEventListener('resize', moved);
            window.removeEventListener('scroll', moved, true);
            pop.removeEventListener('focusout', focusLeft);
            pop.removeEventListener('sheet-close', close);
        };
    }, [anchor, detached, place]);

    const navigate = (event: KeyboardEvent<HTMLDivElement>) => {
        const focused = document.activeElement;
        const isTyping = focused instanceof HTMLInputElement;

        if (!trapsArrows || event.defaultPrevented || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key) || (isTyping && (focused.type !== 'search' || ['Home', 'End'].includes(event.key)))) {
            return;
        }

        const stops = [...event.currentTarget.querySelectorAll<HTMLElement>('input[type=search], [data-pop-item]')].filter(
            (stop) => stop.checkVisibility() && !stop.matches(':disabled') && stop.closest('[data-popover]') === event.currentTarget,
        );
        const at = stops.indexOf(focused as HTMLElement);
        const next = { ArrowDown: at + 1, ArrowUp: at < 0 ? stops.length - 1 : at - 1, Home: 0, End: stops.length - 1 }[event.key] ?? 0;

        event.preventDefault();
        event.stopPropagation();
        stops[(next + stops.length) % stops.length]?.focus();
    };

    return (
        <div ref={root} role={role} aria-label={label} className={className} style={{ position: 'fixed' } as CSSProperties} data-popover data-sheet="react" data-open="true" onKeyDown={navigate}>
            <SheetBar title={title} onClose={onClose} onBack={onBack} />
            {children}
        </div>
    );
}
