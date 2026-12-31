import { ChevronDown, Clock } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useRelated } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { Skeleton } from './layout';
import { LoadFailed, Message } from './Message';
import { Timeline } from './Timeline';
import type { ActivityEntry, RecordPage } from './types';

const LISTED = 20;

type Week = { label: string; entries: ActivityEntry[] };

export function Activity({ record }: { record: RecordPage['record'] }) {
    const t = useStrings();
    const [count, setCount] = useState(LISTED);
    const { answer, status, read } = useRelated<{ groups: Week[]; hasMore: boolean }>(`${record.url}/activity?count=${count}`);

    if (!answer) {
        return status === 'failed' ? (
            <LoadFailed onRetry={read} />
        ) : (
            <div className="p-6 max-sm:px-0">
                <Skeleton rows={6} />
            </div>
        );
    }

    if (answer.groups.length === 0) {
        return <Message icon={<Clock className="size-5" />} heading={t('ui.no_activity')} />;
    }

    return (
        <div data-slot="activity" className="flex flex-col gap-6 px-6 py-6 max-sm:px-0 max-sm:py-4">
            {answer.groups.map((week) => (
                <WeekOf key={week.label} week={week} />
            ))}
            {answer.hasMore && <More key={count} isLoading={status === 'loading'} onSeen={() => setCount(count + LISTED)} />}
        </div>
    );
}

function WeekOf({ week: { label, entries } }: { week: Week }) {
    const [isOpen, setIsOpen] = useState(true);
    const toggle = { type: 'button' as const, tabIndex: 0, 'aria-expanded': isOpen, onClick: () => setIsOpen(!isOpen) };

    return (
        <section>
            <header className="mb-1 flex items-center gap-3 py-1">
                <button {...toggle} className="touch-target relative rounded-md bg-muted px-2 py-0.5 text-[11px] font-medium ring-1 ring-border ring-inset hover:bg-accent">
                    {label}
                </button>
                <span className="h-px flex-1 bg-border" />
                <button {...toggle} aria-label={label} className="touch-target relative flex size-5 shrink-0 items-center justify-center rounded text-muted-foreground hover:text-foreground">
                    <ChevronDown className={`size-4 transition-transform ${isOpen ? '' : '-rotate-90'}`} />
                </button>
            </header>
            {isOpen && <Timeline entries={entries} />}
        </section>
    );
}

function More({ isLoading, onSeen }: { isLoading: boolean; onSeen: () => void }) {
    const t = useStrings();
    const end = useRef<HTMLParagraphElement>(null);
    const seen = useRef(onSeen);

    seen.current = onSeen;

    useEffect(() => {
        if (isLoading) {
            return;
        }

        const watcher = new IntersectionObserver(([entry]) => entry?.isIntersecting && seen.current());

        if (end.current) {
            watcher.observe(end.current);
        }

        return () => watcher.disconnect();
    }, [isLoading]);

    return (
        <p ref={end} role="status" className="py-4 text-center text-xs text-muted-foreground">
            {t('ui.more_activity')}
        </p>
    );
}
