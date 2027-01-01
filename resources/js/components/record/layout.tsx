import { ChevronUp } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Skeleton as Bone } from '@/components/ui/skeleton';
import { useStrings } from '../../lib/strings';

export const cardLook = 'overflow-hidden rounded-xl bg-(--surface-block-bg) ring-1 ring-(--surface-block-border)';

const LENGTHS = ['w-1/2', 'w-1/3', 'w-2/5'];

export function Skeleton({ rows, inCard = false }: { rows: number; inCard?: boolean }) {
    return (
        <div className={cn('py-1.5', inCard && [cardLook, 'px-2'])} aria-busy="true">
            {Array.from({ length: rows }, (_, row) => (
                <div key={row} className={cn('flex h-8 items-center gap-2.5 *:rounded-full *:motion-reduce:animate-none', inCard && 'px-2')}>
                    <Bone className="size-5 shrink-0" />
                    <Bone className={cn('h-2.5', LENGTHS[row % LENGTHS.length])} />
                    {inCard && <Bone className="ml-auto h-2.5 w-12 shrink-0" />}
                </div>
            ))}
        </div>
    );
}

// Filament's own name for this, so a member keeps the choice made on the other record pages.
const storageName = (name: string) => `filament:section:collapsed:${name}`;

const readClosed = (name: string) => {
    try {
        return localStorage.getItem(storageName(name)) === 'true';
    } catch {
        return false;
    }
};

const saveClosed = (name: string, isClosed: boolean) => {
    try {
        localStorage.setItem(storageName(name), String(isClosed));
    } catch {
        // Storage throws in Safari private mode and with site data blocked.
    }
};

export const sectionLook = 'border-t border-gray-200/60 pt-4 max-sm:px-3 max-sm:py-3 dark:border-white/10';

type SectionProps = { heading: string; children: ReactNode; remembers?: string; startsClosed?: boolean; onOpen?: () => void };

export function Section({ heading, children, remembers, startsClosed = false, onOpen }: SectionProps) {
    const t = useStrings();
    const id = useId();
    const [isOpen, setIsOpen] = useState(() => !(remembers ? readClosed(remembers) : startsClosed));

    const change = (opens: boolean) => {
        if (opens) {
            onOpen?.();
        }

        if (remembers) {
            saveClosed(remembers, !opens);
        }

        setIsOpen(opens);
    };

    return (
        <Collapsible open={isOpen} onOpenChange={change} render={<section aria-labelledby={id} />} className={sectionLook}>
            <header className="flex cursor-pointer items-center justify-between gap-3 max-sm:min-h-11" onClick={() => change(!isOpen)}>
                <h2 id={id} className="min-w-0 flex-1 text-sm/6 font-medium text-muted-foreground">
                    {heading}
                </h2>
                <CollapsibleTrigger
                    render={<Button variant="ghost" size="icon-lg" />}
                    aria-label={t(isOpen ? 'ui.collapse' : 'ui.expand')}
                    className="-my-1.5 -mr-2 text-gray-500 aria-expanded:bg-transparent dark:aria-expanded:bg-transparent aria-expanded:text-gray-500 aria-expanded:hover:bg-muted dark:aria-expanded:hover:bg-muted/50 [&_svg]:size-5!"
                    onClick={(event) => event.stopPropagation()}
                >
                    <ChevronUp className={isOpen ? undefined : 'rotate-180'} />
                </CollapsibleTrigger>
            </header>
            <CollapsibleContent className="pt-2.5">{children}</CollapsibleContent>
        </Collapsible>
    );
}
