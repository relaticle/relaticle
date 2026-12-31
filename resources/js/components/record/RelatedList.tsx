import type { ReactNode } from 'react';
import { cn } from 'cn';
import { openForm } from '../../lib/record-form';
import { tickUrl } from '../../lib/related';
import { PhoneRow, rowTitleLook } from '../PhoneRow';
import { RecordTile } from '../table/RecordChip';
import { TaskTick, tickedTitleLook, useTaskTick } from '../TaskTick';
import { textOf } from '../table/types';
import { LoadingList } from './listing';
import type { RecordPage, RelatedRow, RelatedRows, RelatedTableInfo } from './types';

const DATES = ['date', 'date_time'];

type Props = { record: RecordPage['record']; label: string; icon: string; info: RelatedTableInfo; rows: RelatedRows | null; isLoading: boolean; menuOf: (row: RelatedRow) => ReactNode };

// The same table on a phone: the title over the first two values, with the date at the end.
export function RelatedList({ record, label, icon, info: { entity, columns }, rows, isLoading, menuOf }: Props) {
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
                        record={record}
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
    record: RecordPage['record'];
    lines: string[];
    date?: string;
    isDone: boolean;
    isLate: boolean;
    canTick: boolean;
    tile: ReactNode;
    menu: ReactNode;
};

function Row({ row, entity, record, lines, date, isDone, isLate, canTick, tile, menu }: RowProps) {
    const { isTicked, toggle } = useTaskTick(tickUrl(record.url, row.id), isDone);
    const titleLook = cn(rowTitleLook, isTicked && tickedTitleLook);

    return (
        <PhoneRow
            lines={lines}
            before={
                <>
                    {tile && <span className="mr-3 self-center">{tile}</span>}
                    {canTick && <TaskTick title={row.title} isTicked={isTicked} onToggle={toggle} />}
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
