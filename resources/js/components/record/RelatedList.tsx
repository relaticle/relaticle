import { Check } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { openForm } from '../../lib/record-form';
import { completeTask, reopenTask } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { PhoneRow, rowTitleLook } from '../PhoneRow';
import { RecordTile } from '../table/RecordChip';
import { textOf } from '../table/types';
import { LoadingList } from './listing';
import type { CompanyPage, RelatedRow, RelatedRows, RelatedTableInfo } from './types';

const DATES = ['date', 'date_time'];

type Props = { company: CompanyPage['company']; label: string; icon: string; info: RelatedTableInfo; rows: RelatedRows | null; isLoading: boolean; menuOf: (row: RelatedRow) => ReactNode };

// The same table on a phone: the title over the first two values, with the date at the end.
export function RelatedList({ company, label, icon, info: { entity, columns }, rows, isLoading, menuOf }: Props) {
    const [title, ...others] = columns;
    const date = others.find((column) => DATES.includes(column.kind));

    if (!rows) {
        return isLoading ? <LoadingList /> : null;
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

    const titleLook = cn(rowTitleLook, isTicked && 'text-muted-foreground line-through');

    return (
        <PhoneRow
            lines={lines}
            before={
                <>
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
                </>
            }
            title={
                entity === 'people' ? (
                    <a href={row.url} className={titleLook}>
                        {row.title}
                    </a>
                ) : (
                    <button type="button" className={titleLook} onClick={() => openForm({ entity, record: row.id })}>
                        {row.title}
                    </button>
                )
            }
        >
            {date && <span className={`shrink-0 pl-3 text-sm tabular-nums ${isLate && !isTicked ? 'text-destructive' : 'text-muted-foreground'}`}>{date}</span>}
            <span className="z-1 mr-1 ml-auto shrink-0">{menu}</span>
        </PhoneRow>
    );
}
