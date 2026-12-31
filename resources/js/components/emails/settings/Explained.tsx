import { useState, type ReactElement, type ReactNode } from 'react';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { SheetBar } from '../../SheetBar';

type Props = { title: string; text: string; trigger: ReactElement; children: ReactNode };

// A short text behind a small sign. A mouse rests on the sign, and a finger taps it.
export function Explained({ title, text, trigger, children }: Props) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <PopoverTrigger openOnHover delay={0} render={trigger} aria-label={`${title}: ${text}`}>
                {children}
            </PopoverTrigger>
            <PopoverContent side="top" initialFocus={false} aria-label={title} className="w-auto max-w-xs gap-0 px-2.5 py-1.5">
                <SheetBar title={title} onClose={() => setIsOpen(false)} className="-mx-2.5 -mt-1.5" />
                <p className="max-sm:px-2.5 max-sm:pt-1 max-sm:pb-4 max-sm:text-base">{text}</p>
            </PopoverContent>
        </Popover>
    );
}
