import { ArrowRight, ChevronDown } from 'lucide-react';
import { useState, type KeyboardEvent, type SyntheticEvent } from 'react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import type { ActivityChange, ActivityEntry } from './types';

const TONES: Record<string, string> = {
    primary: 'bg-primary-50 text-primary-700 ring-primary-200 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/20',
    success: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20',
};

export function Timeline({ entries, isCompact = false }: { entries: ActivityEntry[]; isCompact?: boolean }) {
    return (
        <ol className="flex flex-col">
            {entries.map((entry, index) => (
                <li key={entry.id} className="relative">
                    {index < entries.length - 1 && <span aria-hidden="true" className={`absolute -bottom-2 w-px bg-border ${isCompact ? 'top-7.5 left-4.5' : 'top-9 left-5.5'}`} />}
                    <Entry entry={entry} isCompact={isCompact} />
                </li>
            ))}
        </ol>
    );
}

function Entry({ entry, isCompact }: { entry: ActivityEntry; isCompact: boolean }) {
    const [isOpen, setIsOpen] = useState(false);
    const { icon, title, text, changed, notes, changes, badge, isEvent, at } = entry;
    const isFoldable = changes.length > 0;
    const toggle = () => setIsOpen(!isOpen);

    const press = (event: KeyboardEvent) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggle();
        }
    };

    return (
        <div
            {...(isFoldable && { role: 'button', tabIndex: 0, 'aria-expanded': isOpen, onClick: toggle, onKeyDown: press })}
            className={`grid items-start rounded-md px-2 outline-none focus-visible:ring-2 focus-visible:ring-ring ${isCompact ? 'grid-cols-[20px_minmax(0,1fr)_auto] gap-x-2.5 py-1.5' : 'grid-cols-[28px_minmax(0,1fr)_auto] gap-x-3 py-2'} ${isFoldable ? 'cursor-pointer hover:bg-muted/60' : ''}`}
        >
            <span
                className={`flex items-center justify-center justify-self-center rounded-full ring-1 ${isCompact ? 'size-5' : 'mt-0.5 size-6'} ${isEvent ? 'bg-primary-50 text-primary-600 ring-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/20' : 'bg-gray-100 text-gray-600 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10'}`}
            >
                <PathIcon d={icon} className={isCompact ? 'size-3' : 'size-3.5'} />
            </span>
            <div className="min-w-0">
                <p className={`text-[13px] leading-5 ${isEvent ? 'flex items-center gap-2' : 'text-gray-700 dark:text-gray-300'}`}>
                    <span className="font-medium text-foreground">{title}</span>
                    {text && ` ${text} `}
                    {changed && <span className="font-medium text-foreground underline decoration-gray-400 decoration-dotted underline-offset-[3px]">{changed}</span>}
                    {badge && <span className={`inline-flex shrink-0 items-center rounded px-1 text-[9px] leading-[14px] font-medium tracking-wide uppercase ring-1 ring-inset ${TONES[badge.tone] ?? ''}`}>{badge.text}</span>}
                </p>
                {notes.map((note) => (
                    <p key={note} className="text-xs leading-5 text-muted-foreground">
                        {note}
                    </p>
                ))}
                {isOpen && (
                    <dl className="mt-2 divide-y divide-border rounded-md border border-border bg-muted/40 text-xs">
                        {changes.map((change, index) => (
                            <Change key={index} change={change} />
                        ))}
                    </dl>
                )}
            </div>
            <span className="flex items-center gap-1.5 pt-0.5 text-muted-foreground">
                <time dateTime={at.iso} title={at.full} className="text-[11px] tabular-nums">
                    {at.ago}
                </time>
                {isFoldable && <ChevronDown aria-hidden="true" className={`size-4 transition-transform ${isOpen ? 'rotate-180' : ''}`} />}
            </span>
        </div>
    );
}

const stop = (event: SyntheticEvent) => event.stopPropagation();

function Change({ change }: { change: ActivityChange }) {
    const t = useStrings();
    const [isFull, setIsFull] = useState(false);
    const { label, full } = change;

    return (
        <div className="grid grid-cols-[minmax(0,7rem)_minmax(0,1fr)] items-start gap-x-3 px-3 py-2">
            <dt className="truncate pt-px text-[11px] font-medium tracking-wide text-muted-foreground uppercase">{label}</dt>
            {!isFull && (
                <dd className="flex flex-wrap items-center gap-2">
                    <span title={full ? undefined : change.old} className="line-clamp-2 text-muted-foreground line-through decoration-gray-400/50">
                        {change.old}
                    </span>
                    <ArrowRight className="size-3 shrink-0 text-gray-400" />
                    <span title={full ? undefined : change.new} className="line-clamp-2 font-medium text-foreground">
                        {change.new}
                    </span>
                </dd>
            )}
            {full && (
                <dd className="col-span-full mt-1 grid cursor-auto gap-2" onClick={stop} onKeyDown={stop}>
                    <button type="button" tabIndex={0} aria-expanded={isFull} className="justify-self-start font-medium text-primary hover:underline" onClick={() => setIsFull(!isFull)}>
                        {t(isFull ? 'ui.hide_full' : 'ui.show_full')}
                    </button>
                    {isFull &&
                        (['old', 'new'] as const).map((side) => (
                            <div key={side}>
                                <p className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">{t(side === 'old' ? 'ui.before' : 'ui.after')}</p>
                                <p className="mt-1 max-h-64 overflow-y-auto rounded-md border border-border bg-background px-3 py-2 text-sm break-words whitespace-pre-line">{full[side]}</p>
                            </div>
                        ))}
                </dd>
            )}
        </div>
    );
}
