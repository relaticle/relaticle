import { Check } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { openForm } from '../../lib/record-form';
import { completeTask, reopenTask } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { RecordTile } from '../table/RecordChip';
import type { Cell } from '../table/types';
import type { CompanyPage, RelatedRow, RelatedRows, RelatedTableInfo } from './types';

const SKELETON_ROWS = 5;
const DATES = ['date', 'date_time'];

const textOf = (cell: Cell = {}) => cell.text ?? cell.badges?.map((badge) => badge.label).join(', ') ?? cell.records?.[0]?.name ?? cell.links?.[0]?.label;

type Props = { company: CompanyPage['company']; label: string; icon: string; info: RelatedTableInfo; rows: RelatedRows | null; isLoading: boolean; menuOf: (row: RelatedRow) => ReactNode };

// The same table on a phone: the title over the first two values, with the date at the end.
export function RelatedList({ company, label, icon, info: { entity, columns }, rows, isLoading, menuOf }: Props) {
    const [title, ...others] = columns;
    const date = others.find((column) => DATES.includes(column.kind));

    if (!rows) {
        return isLoading ? (
            <div aria-hidden="true" className="flex flex-col border-t">
                {Array.from({ length: SKELETON_ROWS }, (_, row) => (
                    <div key={row} className="flex h-16 flex-col justify-center gap-2 border-b px-4">
                        <Skeleton className="h-3 w-3/5" />
                        <Skeleton className="h-3 w-2/5" />
                    </div>
                ))}
            </div>
        ) : null;
    }

    return (
        <ul aria-label={label} aria-busy={isLoading} className="flex flex-col border-t">
            {rows.data.map((row) => {
                const lines = others.filter((column) => column !== date).flatMap((column) => textOf(row.cells[column.name]) ?? []);
                const canTick = rows.ticks !== null && row.can.update;
                const isDone = rows.ticks?.done.includes(row.id) ?? false;

                return (
                    <Row
                        key={row.id}
                        row={row}
                        entity={entity}
                        lines={lines}
                        date={date && row.cells[date.name]?.phone}
                        isDone={isDone}
                        isLate={rows.ticks?.late.includes(row.id) ?? false}
                        company={company}
                        canTick={canTick}
                        tile={entity === 'people' && title && <RecordTile image={row.cells[title.name]?.image} icon={icon} size="row" />}
                        menu={menuOf(row)}
                    />
                );
            })}
        </ul>
    );
}

type RowProps = {
    row: RelatedRow;
    entity: RelatedTableInfo['entity'];
    company: CompanyPage['company'];
    lines: string[];
    date?: string;
    isDone: boolean;
    isLate: boolean;
    canTick: boolean;
    tile: ReactNode;
    menu: ReactNode;
};

function Row({ row, entity, company, lines, date, isDone, isLate, canTick, tile, menu }: RowProps) {
    const t = useStrings();
    const [isTicked, setIsTicked] = useState(isDone);

    useEffect(() => setIsTicked(isDone), [isDone]);

    const toggle = () => {
        const save = isTicked ? reopenTask(company.url, row.id) : completeTask(company.url, row.id, t);

        setIsTicked(!isTicked);
        save.catch(() => {
            setIsTicked(isTicked);
            tellFailure();
        });
    };

    const titleLook = `block w-full truncate text-left text-base/6 font-medium outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset ${isTicked ? 'text-muted-foreground line-through' : ''}`;

    return (
        <li className="relative flex min-h-16 items-stretch pl-4 active:bg-muted">
            {tile && <span className="mr-3 self-center">{tile}</span>}
            {canTick && (
                <button
                    type="button"
                    role="checkbox"
                    aria-checked={isTicked}
                    aria-label={`${t('ui.complete_task')}: ${row.title}`}
                    className="z-1 mr-2 -ml-2.5 flex size-11 shrink-0 items-center justify-center self-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    onClick={toggle}
                >
                    <span className={`flex size-6 items-center justify-center rounded-full border ${isTicked ? 'border-primary bg-primary text-primary-foreground' : 'border-gray-400 text-transparent dark:border-gray-500'}`}>
                        <Check className="size-4" />
                    </span>
                </button>
            )}
            <div className="flex min-w-0 flex-1 items-center border-b pr-1">
                <div className="min-w-0 flex-1 py-2.5">
                    {entity === 'people' ? (
                        <a href={row.url} className={titleLook}>
                            {row.title}
                        </a>
                    ) : (
                        <button type="button" className={titleLook} onClick={() => openForm({ entity, record: row.id })}>
                            {row.title}
                        </button>
                    )}
                    {lines.length > 0 && (
                        <div className="flex text-sm/5 text-muted-foreground">
                            <span className="max-w-3/5 shrink-0 truncate">{lines[0]}</span>
                            {lines[1] && (
                                <span className="min-w-0 truncate">
                                    <span className="mx-1.5">·</span>
                                    {lines[1]}
                                </span>
                            )}
                        </div>
                    )}
                </div>
                {date && <span className={`shrink-0 pl-3 text-sm tabular-nums ${isLate && !isTicked ? 'text-destructive' : 'text-muted-foreground'}`}>{date}</span>}
                <span className="z-1 ml-auto shrink-0">{menu}</span>
            </div>
        </li>
    );
}
