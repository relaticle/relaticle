import { ChevronLeft, X } from 'lucide-react';
import { createContext, use, useEffect, useRef } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useStrings } from '../lib/strings';

declare global {
    interface Window {
        sheetUnder: (target: Element) => { sheet: HTMLElement; close: () => void } | null;
    }
}

const open = new Map<HTMLElement, () => void>();

window.sheetUnder = (target) => {
    const [sheet, close] = [...open].findLast(([shown]) => shown.contains(target)) ?? [];

    return sheet && close ? { sheet, close } : null;
};

// A menu may hold nothing but items, so there the buttons of the bar are items too.
export const SheetInMenu = createContext(false);

type Props = { title: string; onClose: () => void; onBack?: () => void; className?: string };

// The top of a bottom sheet on a phone. A finger that drags the sheet down closes it, see sheet-drag.js.
export function SheetBar({ title, onClose, onBack, className }: Props) {
    const t = useStrings();
    const bar = useRef<HTMLDivElement>(null);
    const close = useRef(onClose);
    const role = use(SheetInMenu) ? 'menuitem' : undefined;

    close.current = onClose;

    useEffect(() => {
        const sheet = bar.current?.closest<HTMLElement>('[data-slot$="-content"]');

        if (!sheet) {
            return;
        }

        sheet.dataset.reactSheet = '';
        open.set(sheet, () => close.current());

        return () => {
            open.delete(sheet);
        };
    }, []);

    return (
        <div ref={bar} className={cn('sticky top-0 z-10 flex h-13 shrink-0 items-center gap-1 bg-popover pt-2 pr-1 pl-5 sm:hidden', className)}>
            <span aria-hidden="true" className="absolute top-2 left-1/2 h-1 w-9 -translate-x-1/2 rounded-full bg-gray-300 dark:bg-gray-600" />
            {onBack && (
                <Button variant="ghost" role={role} aria-label={t('views.back')} className="-ml-4 size-11 text-gray-600 dark:text-gray-300" onClick={onBack}>
                    <ChevronLeft className="size-5.5" />
                </Button>
            )}
            <span className="min-w-0 flex-1 truncate text-base font-semibold">{title}</span>
            <Button variant="ghost" role={role} aria-label={t('ui.close')} className="size-11 text-gray-600 dark:text-gray-300" onClick={onClose}>
                <X className="size-5.5" />
            </Button>
        </div>
    );
}
