import { CircleCheck, CircleX } from 'lucide-react';
import { useState, type CSSProperties, type ReactNode } from 'react';
import { cn } from 'cn';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { ToneBadge } from '../ToneBadge';
import { CopyableLink, ValueBadge } from '../table/CellValue';
import { RecordChip } from '../table/RecordChip';
import type { Cell, Palettes, RecordValue } from '../table/types';
import { FoldedList, FoldedText } from './Folded';
import type { Detail } from './types';

type EntryProps = { label: string; icon: string; className?: string; children: ReactNode };

// A thumb hits a link in a value also just beside it.
const thumbLinks = 'max-sm:[&_a]:relative max-sm:[&_a]:after:absolute max-sm:[&_a]:after:-inset-x-1 max-sm:[&_a]:after:-inset-y-2.5';

// One line of the details beside the record.
export function Line({ label, icon, children }: EntryProps) {
    return (
        <div className="grid grid-cols-[var(--record-label-width)_minmax(0,1fr)] items-start gap-x-3 text-sm max-sm:min-h-11 max-sm:items-center">
            <dt className="flex min-w-0 items-center gap-2 text-muted-foreground">
                <PathIcon d={icon} className="size-4 shrink-0" />
                <span className="truncate max-sm:overflow-visible max-sm:whitespace-normal">{label}</span>
            </dt>
            <dd className={cn('min-w-0', thumbLinks)}>{children}</dd>
        </div>
    );
}

// A card on a wide screen, and one row of a list on a phone.
export function Highlight({ label, icon, className, children }: EntryProps) {
    return (
        <div
            className={cn(
                'flex min-h-26 flex-col justify-between gap-3 px-3.5 py-3 text-sm font-medium sm:rounded-xl sm:bg-(--surface-block-bg) sm:ring-1 sm:ring-(--surface-block-border)',
                'max-sm:grid max-sm:min-h-12 max-sm:grid-cols-[9rem_minmax(0,1fr)] max-sm:items-center max-sm:border-b max-sm:border-(--border-subtle) max-sm:px-4 max-sm:py-2 max-sm:text-base max-sm:font-normal max-[22.5rem]:grid-cols-[7.25rem_minmax(0,1fr)]',
                className,
            )}
        >
            <dt className="flex min-w-0 items-center justify-between gap-2 text-sm font-normal text-muted-foreground max-sm:flex-row-reverse max-sm:justify-end">
                <span className="truncate">{label}</span>
                <PathIcon d={icon} className="size-4 shrink-0 text-gray-400 max-[22.5rem]:hidden dark:text-gray-500" />
            </dt>
            <dd className={cn('min-w-0', thumbLinks)}>{children}</dd>
        </div>
    );
}

export const isEmpty = ({ kind, cell }: Detail) => kind !== 'checkbox' && !cell.text && !cell.html && !cell.color && ![cell.links, cell.records, cell.badges].some((values) => values?.length);

type ValueProps = {
    detail: Detail;
    palettes?: Palettes;
    placeholder?: string;
    // Keeps to one line, with the rest behind a button.
    isFolded?: boolean;
    onStage?: (stage: string) => Promise<void>;
};

export function DetailValue({ detail: { kind, cell }, palettes = {}, placeholder, isFolded = false, onStage }: ValueProps) {
    const t = useStrings();
    const empty = <span className="text-sm font-normal text-gray-500 dark:text-gray-400">{cell.placeholder ?? placeholder ?? t('record.empty')}</span>;

    if (kind === 'checkbox') {
        return (
            <div {...cell.marks}>
                {cell.checked ? <CircleCheck className="size-6 text-primary-500" /> : <CircleX className="size-6 text-gray-400 dark:text-gray-500" />}
                <span className="sr-only">{t(cell.checked ? 'ui.yes' : 'ui.no')}</span>
            </div>
        );
    }

    if (kind === 'links') {
        return cell.links ? (
            <FoldedList items={cell.links} isFolded={isFolded} marks={cell.marks} className="gap-x-3 gap-y-1" nameOf={(link) => link.label} draw={(link) => <CopyableLink link={link} isInCell={false} />} />
        ) : (
            <div {...cell.marks}>{empty}</div>
        );
    }

    if (kind === 'records') {
        return cell.records ? <FoldedList items={cell.records} isFolded={isFolded} className="gap-x-4 gap-y-2" nameOf={(record) => record.name} draw={(record) => <LinkedRecord record={record} />} /> : empty;
    }

    if (kind === 'progress') {
        return <Progress steps={cell.steps ?? []} empty={empty} onPick={onStage} />;
    }

    if (cell.badges) {
        return (
            <FoldedList
                items={cell.badges}
                isFolded={isFolded}
                marks={cell.marks}
                className="gap-x-1.5 gap-y-1"
                nameOf={(badge) => badge.label}
                draw={(badge) => (badge.tone ? <ToneBadge tone={badge.tone}>{badge.label}</ToneBadge> : <ValueBadge label={badge.label} palette={badge.color ? palettes[badge.color] : undefined} />)}
            />
        );
    }

    if (cell.color) {
        return (
            <div {...cell.marks}>
                <div className="size-6 rounded-md ring-1 ring-gray-950/10 dark:ring-white/20" style={{ backgroundColor: cell.color }} />
            </div>
        );
    }

    if (cell.html) {
        const html = <div {...cell.marks} className="wrap-break-word [&_a]:hover:underline [&_a]:focus-visible:underline" dangerouslySetInnerHTML={{ __html: cell.html }} />;

        return isFolded ? <FoldedText>{html}</FoldedText> : html;
    }

    if (!cell.text) {
        return <div {...cell.marks}>{empty}</div>;
    }

    const text = (
        <div {...cell.marks} className="wrap-break-word" title={cell.title}>
            {kind === 'member' ? <RecordChip name={cell.text} image={cell.image} size="md" /> : cell.text}
        </div>
    );

    return isFolded && kind !== 'member' ? <FoldedText>{text}</FoldedText> : text;
}

type ProgressProps = { steps: NonNullable<Cell['steps']>; empty: ReactNode; onPick?: (stage: string) => Promise<void> };

// Where the record stands among the stages: its name, and one bar per stage. A bar moves the record when the member may.
function Progress({ steps, empty, onPick }: ProgressProps) {
    const t = useStrings();
    const [picked, setPicked] = useState<string | null>(null);
    const at = steps.findIndex((step) => (picked === null ? step.current : step.id === picked));
    const current = steps[at]?.label;

    const pick = async (stage: string) => {
        if (picked === null && stage !== steps[at]?.id) {
            setPicked(stage);
            await onPick?.(stage);
            setPicked(null);
        }
    };

    return (
        <div className="flex flex-col gap-2">
            {current === undefined ? empty : <span>{current}</span>}
            <ol className="-my-1 flex gap-1" aria-label={current ?? t('record.empty')}>
                {steps.map((step, index) => (
                    <li
                        key={step.id}
                        title={step.label}
                        className={cn(
                            "relative h-3 flex-1 cursor-default before:absolute before:inset-x-0 before:top-1 before:h-1 before:rounded-full before:bg-(--stage-color) before:opacity-20 before:content-['']",
                            index < at && 'before:opacity-45',
                            index === at && 'before:opacity-100',
                            onPick && index !== at && 'hover:before:opacity-70',
                        )}
                        style={{ '--stage-color': step.color ?? 'var(--color-gray-400)' } as CSSProperties}
                    >
                        {onPick ? (
                            <button
                                type="button"
                                tabIndex={0}
                                aria-label={step.label}
                                aria-current={index === at ? 'step' : undefined}
                                className="absolute inset-x-0 -inset-y-1 cursor-pointer rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring aria-current:cursor-default tablet:-inset-y-4"
                                onClick={() => void pick(step.id)}
                            />
                        ) : (
                            <span className="sr-only">{step.label}</span>
                        )}
                    </li>
                ))}
            </ol>
        </div>
    );
}

function LinkedRecord({ record }: { record: RecordValue }) {
    const chip = <RecordChip name={record.name} image={record.avatarUrl} icon={record.icon} shape={record.avatarShape} />;
    const title = record.provenance ?? undefined;

    return record.url ? (
        <a
            href={record.url}
            title={title}
            className="-mx-1 inline-flex max-w-full items-center rounded px-1 py-0.5 text-sm underline decoration-gray-300 underline-offset-2 transition-colors hover:bg-gray-100 dark:decoration-gray-600 dark:hover:bg-gray-800"
        >
            {chip}
        </a>
    ) : (
        <div title={title} className="inline-flex max-w-full items-center text-sm">
            {chip}
        </div>
    );
}
