import { usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useState, type MouseEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card';
import { fillValue } from '../../lib/autofill';
import { useStrings } from '../../lib/strings';
import { valueAt, type Marks } from '../../lib/values';
import { Confidence, ConfidenceDot } from './Confidence';

// A value in the table with what lies over it: the card behind its dot and the button that fills it with AI.
export function CellTools({ marks, children }: { marks?: Marks; children: ReactNode }) {
    const [isOver, setIsOver] = useState(false);
    const isRated = marks !== undefined && 'data-confidence' in marks;

    return (
        <div data-cell-content="" className="relative" onPointerEnter={({ pointerType }) => setIsOver(pointerType === 'mouse')} onPointerLeave={() => setIsOver(false)}>
            {children}
            {isOver && marks && 'data-value-hover' in marks && <AutofillButton className={isRated ? 'end-8' : 'end-2'} onUsed={() => setIsOver(false)} />}
            {isRated && (
                <HoverCard>
                    <HoverCardTrigger delay={0} closeDelay={200} render={<span />} className="absolute end-1.5 top-1/2 flex size-5 -translate-y-1/2 items-center justify-center">
                        <ConfidenceDot marks={marks} />
                    </HoverCardTrigger>
                    <HoverCardContent align="start" className="w-72 rounded-menu p-3">
                        <Confidence marks={marks} />
                    </HoverCardContent>
                </HoverCard>
            )}
        </div>
    );
}

function AutofillButton({ className, onUsed }: { className: string; onUsed: () => void }) {
    const t = useStrings();
    const { urls } = usePage<{ urls: { list: string } }>().props;

    const fill = (event: MouseEvent) => {
        const value = valueAt(event.target);

        event.preventDefault();
        event.stopPropagation();
        onUsed();

        if (value) {
            void fillValue(urls.list, value);
        }
    };

    return (
        <Button variant="outline" size="xs" className={`absolute top-1/2 -translate-y-1/2 ${className}`} onClick={fill}>
            <Sparkles className="text-muted-foreground" />
            {t('autofill.run')}
        </Button>
    );
}
