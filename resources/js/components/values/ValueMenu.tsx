import { usePage } from '@inertiajs/react';
import { ClipboardPaste, Copy, Eraser, History, Info, Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent } from '@/components/ui/popover';
import { fillValue } from '../../lib/autofill';
import { useLongPress } from '../../lib/long-press';
import { useStrings } from '../../lib/strings';
import { showToast } from '../../lib/toast';
import { frameOf, valueAt, valueUrl, writeValue } from '../../lib/values';
import { useWindowEvent } from '../../lib/window-event';
import { Confidence, marksOf } from './Confidence';
import { ValueHistory } from './ValueHistory';

type Opened = { value: HTMLElement; view: 'menu' | 'history' | 'confidence'; x: number; y: number; opener: HTMLElement | null };

const ACTIVE = 'data-value-menu-active';

const point = (x: number, y: number) => ({ getBoundingClientRect: () => DOMRect.fromRect({ x, y }) });

const spotOf = (value: HTMLElement) => {
    const { left, top } = frameOf(value).getBoundingClientRect();

    return value.isConnected ? `${Math.round(left)}:${Math.round(top)}` : '';
};

export function ValueMenu() {
    const { urls } = usePage<{ urls: { list: string } }>().props;
    const [opened, setOpened] = useState<Opened | null>(null);
    const value = opened?.value ?? null;

    const open = (value: HTMLElement, { x, y }: { x: number; y: number }) => {
        const focused = document.activeElement;

        setOpened({ value, view: 'menu', x, y, opener: focused instanceof HTMLElement && frameOf(value).contains(focused) ? focused : null });
    };

    const close = (returnsFocus = false) => {
        setOpened(null);

        if (!opened || !returnsFocus) {
            return;
        }

        const target = opened.opener ?? frameOf(opened.value);

        if (!opened.opener && !target.hasAttribute('tabindex')) {
            target.tabIndex = -1;
        }

        requestAnimationFrame(() => target.focus({ preventScroll: true }));
    };

    useLongPress(valueAt, open);
    useWindowEvent('resize', () => close());
    useClosesWhenMoved(value, close);
    useMarked(value);

    useEffect(() => {
        window.dispatchEvent(new CustomEvent('value-menu', { detail: value !== null }));
    }, [value]);

    useEffect(() => {
        const asked = (event: MouseEvent) => {
            const value = valueAt(event.target);

            if (!value) {
                return;
            }

            const { left, bottom } = frameOf(value).getBoundingClientRect();
            const isFromKeyboard = event.clientX === 0 && event.clientY === 0;

            event.preventDefault();
            open(value, isFromKeyboard ? { x: left, y: bottom } : { x: event.clientX, y: event.clientY });
        };

        window.addEventListener('contextmenu', asked);

        return () => window.removeEventListener('contextmenu', asked);
    }, []);

    if (!opened) {
        return null;
    }

    const show = (view: Opened['view']) => setOpened({ ...opened, view });
    const frame = frameOf(opened.value);

    if (opened.view === 'history') {
        return <ValueHistory url={valueUrl(urls.list, opened.value)} anchor={frame} onClose={close} />;
    }

    if (opened.view === 'confidence') {
        return (
            <Popover open onOpenChange={(_isOpen, { reason }) => close(reason === 'escape-key')}>
                <PopoverContent anchor={frame} align="start" data-value-menu-root="" className="rounded-menu p-3">
                    <Confidence marks={marksOf(ratedAt(opened.value))} isTitled />
                </PopoverContent>
            </Popover>
        );
    }

    return <Menu opened={opened} listUrl={urls.list} onShow={show} onClose={close} />;
}

const ratedAt = (value: HTMLElement) => value.closest('[data-confidence]');

type MenuProps = { opened: Opened; listUrl: string; onShow: (view: Opened['view']) => void; onClose: (returnsFocus?: boolean) => void };

function Menu({ opened: { value, x, y }, listUrl, onShow, onClose }: MenuProps) {
    const t = useStrings();
    const { valueActions, valueMenuCopy, valueMenuLocked } = value.dataset;
    const isLocked = valueMenuLocked !== undefined;
    const url = valueUrl(listUrl, value);
    const tellDenied = () => showToast({ status: 'danger', title: t('value_menu.clipboard_denied') });

    const copy = () => navigator.clipboard.writeText(valueMenuCopy ?? value.innerText.trim()).then(() => showToast({ status: 'success', title: t('value_menu.copied') }), tellDenied);
    const paste = () => navigator.clipboard.readText().then((text) => writeValue(url, text, t), tellDenied);

    const pick = (run: () => unknown) => () => {
        onClose();
        void run();
    };

    return (
        <DropdownMenu open modal={false} onOpenChange={(_isOpen, { reason }) => reason !== 'item-press' && onClose(reason === 'escape-key' || reason === 'focus-out')}>
            <DropdownMenuContent anchor={point(x, y)} isFloating sideOffset={0} data-value-menu-root="" aria-label={t('value_menu.label')} className="w-56">
                <DropdownMenuGroup>
                    <DropdownMenuItem onClick={pick(copy)}>
                        <Copy />
                        {t('value_menu.copy')}
                    </DropdownMenuItem>
                    <DropdownMenuItem disabled={isLocked} onClick={pick(paste)}>
                        <ClipboardPaste />
                        {t('value_menu.paste')}
                    </DropdownMenuItem>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                {valueActions && (
                    <>
                        <DropdownMenuGroup>
                            <DropdownMenuItem onClick={pick(() => fillValue(listUrl, value))}>
                                <Sparkles />
                                {t('autofill.recalculate')}
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                    </>
                )}
                <DropdownMenuGroup>
                    {ratedAt(value) && (
                        <DropdownMenuItem onClick={() => onShow('confidence')}>
                            <Info />
                            {t('value_menu.confidence')}
                        </DropdownMenuItem>
                    )}
                    <DropdownMenuItem onClick={() => onShow('history')}>
                        <History />
                        {t('value_menu.history')}
                    </DropdownMenuItem>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                <DropdownMenuGroup>
                    <DropdownMenuItem disabled={isLocked} onClick={pick(() => writeValue(url, null, t))}>
                        <Eraser />
                        {t('value_menu.clear')}
                    </DropdownMenuItem>
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

// A read of the table fires scroll without moving anything, so only a value that moved closes its menu.
function useClosesWhenMoved(value: HTMLElement | null, close: () => void) {
    const latest = useRef(close);

    latest.current = close;

    useEffect(() => {
        if (!value) {
            return;
        }

        const spot = spotOf(value);
        const scrolled = () => {
            if (spotOf(value) !== spot) {
                latest.current();
            }
        };

        window.addEventListener('scroll', scrolled, true);

        return () => window.removeEventListener('scroll', scrolled, true);
    }, [value]);
}

function useMarked(value: HTMLElement | null) {
    useEffect(() => {
        if (!value) {
            return;
        }

        const frame = frameOf(value);

        frame.setAttribute(ACTIVE, '');

        return () => frame.removeAttribute(ACTIVE);
    }, [value]);
}
