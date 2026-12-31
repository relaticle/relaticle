import { Fragment } from 'react';
import { cn } from 'cn';
import { Checkbox } from '@/components/ui/checkbox';
import type { FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { PhoneRow, rowTitleLook } from '../PhoneRow';
import { LoadingList } from '../record/listing';
import { TaskTick, tickedTitleLook, useTaskTick } from '../TaskTick';
import { headingOf } from './groups';
import { RecordTile } from './RecordChip';
import { RowLink } from './RowLink';
import { textOf, type Column, type Row } from './types';
import type { RecordTable } from './useRecordTable';
import type { Selection } from './useSelection';

const AT_THE_END: Column['kind'][] = ['date', 'date_time', 'ago', 'amount'];
const SAYS_LITTLE: Column['kind'][] = ['title', 'checkbox', 'color'];
const WIDE_SCREENS_ONLY = ['creator.name', 'created_at'];
const DUE_DATE = 'custom_attributes.due_date';

// The table on a phone: the name over the first two fields the member chose, with the first date or amount at the end.
export function RecordList({ table, selection }: { table: RecordTable; selection: Selection }) {
    const t = useStrings();
    const { rows, entity, opensInForm, icon, shape, can, urls } = table.page;
    const fitting = table.shown.filter((column) => !WIDE_SCREENS_ONLY.includes(column.name));
    const title = table.shown.find((column) => column.kind === 'title')?.name ?? '';
    const end = fitting.find((column) => AT_THE_END.includes(column.kind));
    const lines = fitting.filter((column) => !AT_THE_END.includes(column.kind) && !SAYS_LITTLE.includes(column.kind)).slice(0, 2);

    if (!rows) {
        return table.isLoading ? <LoadingList rows={12} /> : null;
    }

    return (
        <ul aria-label={t('resource.plural_label')} className={`flex flex-col transition-opacity duration-150 ${table.busy ? 'opacity-50 delay-100' : ''}`}>
            {rows.data.map((row, index) => {
                const heading = headingOf(rows, index);

                return (
                    <Fragment key={row.id}>
                        {heading !== undefined && <li className="phone-under-bar z-2 flex min-h-10 items-center border-b bg-gray-50 px-4 text-sm font-medium dark:bg-gray-900">{heading}</li>}
                        <RecordRow
                            row={row}
                            form={opensInForm ? entity : undefined}
                            name={row.cells[title]?.text ?? ''}
                            image={row.cells[title]?.image}
                            icon={icon}
                            shape={shape}
                            lines={lines.flatMap((column) => textOf(row.cells[column.name]) ?? [])}
                            end={end && (row.cells[end.name]?.phone ?? row.cells[end.name]?.text)}
                            tickUrl={rows.ticks && can.update && !row.deleted ? `${urls.list}/table/${row.id}/tick` : undefined}
                            isDone={rows.ticks?.done.includes(row.id) ?? false}
                            isLate={end?.name === DUE_DATE && (rows.ticks?.late.includes(row.id) ?? false)}
                            selection={selection}
                        />
                    </Fragment>
                );
            })}
        </ul>
    );
}

type RowProps = {
    row: Row;
    form?: FormEntity;
    name: string;
    image?: string;
    icon: string;
    shape: string | null;
    lines: string[];
    end?: string;
    // Set when the member may tick this row as a task.
    tickUrl?: string;
    isDone: boolean;
    isLate: boolean;
    selection: Selection;
};

function RecordRow({ row, form, name, image, icon, shape, lines, end, tickUrl, isDone, isLate, selection }: RowProps) {
    const t = useStrings();
    const isTicked = selection.has(row.id);
    const tick = () => selection.toggle(row.id, !isTicked, false);
    const task = useTaskTick(tickUrl ?? '', isDone);
    const titleLook = cn(rowTitleLook, task.isTicked && tickedTitleLook);

    return (
        <PhoneRow
            lines={lines}
            className={isTicked ? 'bg-gray-50 inset-shadow-[2px_0_0_0_var(--color-primary-600)] dark:bg-white/5' : undefined}
            before={
                selection.isSelecting ? (
                    <Checkbox checked={isTicked} aria-label={t('ui.select_record', { key: name })} className="z-1 mr-4.5 ml-1 size-5.5 self-center" onCheckedChange={tick} />
                ) : tickUrl ? (
                    <TaskTick title={name} isTicked={task.isTicked} onToggle={task.toggle} />
                ) : (
                    shape && (
                        <span className="mr-3 self-center">
                            <RecordTile image={image} icon={icon} shape={shape} size="row" />
                        </span>
                    )
                )
            }
            title={
                selection.isSelecting ? (
                    <button type="button" tabIndex={-1} className={titleLook} onClick={tick}>
                        {name}
                    </button>
                ) : (
                    <RowLink row={row} form={form} className={titleLook}>
                        {name}
                    </RowLink>
                )
            }
        >
            {row.deleted ? (
                <span className="mr-4 ml-3 shrink-0 rounded-md bg-danger-50 px-1.5 text-xs/5 font-medium text-danger-700 ring-1 ring-danger-600/10 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/20">{t('phone.deleted')}</span>
            ) : (
                <span className={cn('shrink-0 pr-4 pl-3 text-sm tabular-nums', isLate && !task.isTicked ? 'text-destructive' : 'text-muted-foreground')}>{end}</span>
            )}
        </PhoneRow>
    );
}
