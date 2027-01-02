import { ChevronDown } from 'lucide-react';
import { useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Hint } from '@/components/ui/tooltip';
import { useFitting } from '../../lib/fitting';
import { useStrings } from '../../lib/strings';

type ListProps<Item> = { items: Item[]; isFolded: boolean; className: string; marks?: Record<string, string>; nameOf: (item: Item) => string; draw: (item: Item) => ReactNode };

// The values that do not fit on one line wait behind a count, which names them.
export function FoldedList<Item>({ items, isFolded, className, marks, nameOf, draw }: ListProps<Item>) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const isWhole = !isFolded || isOpen;
    const { list, fitting } = useFitting(items, isWhole);
    const hidden = isWhole ? [] : items.slice(fitting);

    return (
        <div {...marks} className="flex min-w-0 items-center gap-1.5">
            <ul ref={list} className={cn('flex min-w-0 flex-wrap', className, !isWhole && 'max-h-6 overflow-clip [overflow-clip-margin:3px]')}>
                {items.map((item, index) => (
                    <li key={index} className={cn('max-w-full min-w-0', !isWhole && index >= fitting && 'invisible')}>
                        {draw(item)}
                    </li>
                ))}
            </ul>
            {hidden.length > 0 && (
                <Hint
                    text={
                        <ul>
                            {hidden.map((item, index) => (
                                <li key={index} className="wrap-anywhere">
                                    {nameOf(item)}
                                </li>
                            ))}
                        </ul>
                    }
                >
                    <Button variant="ghost" size="xs" className="touch-target relative shrink-0 px-1.5 font-normal text-muted-foreground tabular-nums" onClick={() => setIsOpen(true)}>
                        {t('record.inline_edit.more', { count: hidden.length })}
                    </Button>
                </Hint>
            )}
        </div>
    );
}

// A long text shows its first line, and a button for the rest.
export function FoldedText({ children }: { children: ReactNode }) {
    const t = useStrings();
    const text = useRef<HTMLDivElement>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [isCut, setIsCut] = useState(false);

    useLayoutEffect(() => {
        if (isOpen) {
            return;
        }

        const shown = text.current!;
        const measure = () => setIsCut(shown.scrollHeight > shown.clientHeight + 1);
        const observer = new ResizeObserver(measure);

        measure();
        observer.observe(shown);

        return () => observer.disconnect();
    }, [isOpen, children]);

    return (
        <div className="flex items-start gap-1">
            <div ref={text} className={cn('min-w-0 flex-1', !isOpen && 'line-clamp-1')}>
                {children}
            </div>
            {isCut && (
                <Button
                    variant="ghost"
                    size="icon-xs"
                    aria-expanded={isOpen}
                    aria-label={t(isOpen ? 'record.show_less' : 'record.show_all')}
                    className="touch-target relative -my-0.5 text-muted-foreground"
                    onClick={() => setIsOpen(!isOpen)}
                >
                    <ChevronDown className={isOpen ? 'rotate-180' : undefined} />
                </Button>
            )}
        </div>
    );
}
