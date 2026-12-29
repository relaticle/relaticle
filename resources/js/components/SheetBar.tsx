import { ChevronLeft, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useStrings } from '../lib/strings';

type Props = { title: string; onClose: () => void; onBack?: () => void; className?: string };

// The top of a bottom sheet on a phone. A finger that drags the sheet down closes it, which sheet-backdrop.js tells with an event.
export function SheetBar({ title, onClose, onBack, className }: Props) {
    const t = useStrings();
    const bar = useRef<HTMLDivElement>(null);
    const close = useRef(onClose);

    close.current = onClose;

    useEffect(() => {
        const sheet = bar.current?.closest<HTMLElement>('[data-slot$="-content"]');

        if (!sheet) {
            return;
        }

        const closed = () => close.current();

        sheet.dataset.reactSheet = '';
        sheet.addEventListener('sheet-close', closed);

        return () => sheet.removeEventListener('sheet-close', closed);
    }, []);

    return (
        <div ref={bar} className={cn('sticky top-0 z-10 flex h-13 shrink-0 items-center gap-1 bg-popover pt-2 pr-1 pl-5 sm:hidden', className)}>
            <span aria-hidden="true" className="absolute top-2 left-1/2 h-1 w-9 -translate-x-1/2 rounded-full bg-gray-300 dark:bg-gray-600" />
            {onBack && (
                <Button variant="ghost" aria-label={t('views.back')} className="-ml-4 size-11 text-gray-600 dark:text-gray-300" onClick={onBack}>
                    <ChevronLeft className="size-5.5" />
                </Button>
            )}
            <span className="min-w-0 flex-1 truncate text-base font-semibold">{title}</span>
            <Button variant="ghost" aria-label={t('ui.close')} className="size-11 text-gray-600 dark:text-gray-300" onClick={onClose}>
                <X className="size-5.5" />
            </Button>
        </div>
    );
}
