import { cn } from 'cn';
import type { ComponentProps, ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useIsPhone } from '../../../lib/screen';
import { useStrings } from '../../../lib/strings';
import { PhoneRow, PhoneTick, rowTitleLook } from '../../PhoneRow';
import { headLook, SortableHead } from '../../record/listing';
import { LoadFailed } from '../../record/Message';
import { Pagination } from '../../table/Pagination';
import type { Sort } from '../../table/types';
import type { ListPage } from './types';
import type { EmailLists } from './useEmailLists';

type Column<Row> = { name: string; label: string; isSortable?: boolean; className?: string; cell: (row: Row) => ReactNode };
type PhoneParts = { lines: string[]; date: string | null; below?: ReactNode };

// What the table reads of a list, and what it asks for.
export type Listed = Pick<EmailLists, 'selection' | 'canSelect' | 'busy' | 'failed' | 'retry'> & {
    list: ListPage<{ id: string }>;
    shown: { sort: Sort | null; perPage: number };
    page: { sizes: number[] };
    ask: (change: { sort?: Sort | null; page?: number }, perPage?: number) => void;
};

type Props<Row> = {
    lists: Listed;
    label: string;
    columns: Column<Row>[];
    // Empty when the row has no name, which is then said in grey.
    nameOf: (row: Row) => string;
    onOpen?: (row: Row) => void;
    tools?: (row: Row) => ReactNode;
    phone: (row: Row) => PhoneParts;
    // A narrow place draws the rows of a phone as well.
    isNarrow?: boolean;
    empty: ReactNode;
};

// A cell gives its width away to a wide neighbour, so what stands in it holds the place.
const tickPlace = 'w-10 pl-4 tablet:w-12 lg:w-13 lg:pl-6';

// A tick with Shift takes the rows in between, and the browser would mark their text.
const keepText: ComponentProps<'td'>['onMouseDown'] = (event) => event.shiftKey && event.preventDefault();

// One list: a table on a wide screen and rows of two lines on a phone.
export function ListTable<Row extends { id: string }>({ lists, label, columns, nameOf, onOpen, tools, phone, isNarrow = false, empty }: Props<Row>) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { list, shown, selection, canSelect, busy, failed, page } = lists;
    const rows = list.data as unknown as Row[];
    const titleOf = (row: Row) => nameOf(row) || t('emails.subject.none');

    if (failed) {
        return <LoadFailed onRetry={lists.retry} />;
    }

    const table = () => (
        <Table aria-label={label}>
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    {canSelect && (
                        <TableHead className="h-10.25 w-px p-0">
                            <div className={tickPlace}>
                                <Checkbox aria-label={t('ui.select_page')} checked={selection.isPageTicked} indeterminate={selection.isPagePartlyTicked} onCheckedChange={selection.togglePage} />
                            </div>
                        </TableHead>
                    )}
                    {columns.map(({ name, label: heading, isSortable, className }) =>
                        isSortable ? (
                            <SortableHead key={name} name={name} label={heading} sort={shown.sort} onSort={(sort) => lists.ask({ sort })} />
                        ) : (
                            <TableHead key={name} className={cn(headLook, 'h-10.25', !canSelect && 'first:pl-4 lg:first:pl-6', className)}>
                                {heading}
                            </TableHead>
                        ),
                    )}
                    {tools && (
                        <TableHead className="w-px">
                            <span className="sr-only">{t('ui.actions')}</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody className="[&_tr:last-child]:border-b">
                {rows.map((row) => {
                    const isTicked = selection.has(row.id);

                    return (
                        <TableRow key={row.id} data-row={row.id} data-state={isTicked ? 'selected' : undefined} className="border-border">
                            {canSelect && (
                                <TableCell onMouseDown={keepText} className={cn('w-px p-0', isTicked && 'inset-shadow-[2px_0_0_0_var(--color-primary-600)] dark:inset-shadow-[2px_0_0_0_var(--color-primary-500)]')}>
                                    <div className={tickPlace}>
                                        <Checkbox
                                            aria-label={t('ui.select_record', { key: titleOf(row) })}
                                            checked={isTicked}
                                            onCheckedChange={(ticked, { event }) => selection.toggle(row.id, ticked, event instanceof MouseEvent && event.shiftKey)}
                                        />
                                    </div>
                                </TableCell>
                            )}
                            {columns.map(({ name, className, cell }, index) => (
                                <TableCell key={name} className={cn('h-10 border-r p-0 last:border-r-0 tablet:h-11', !canSelect && 'first:pl-1 lg:first:pl-3', className)}>
                                    {onOpen ? (
                                        <button type="button" tabIndex={index === 0 ? 0 : -1} className="block size-full cursor-pointer px-3 py-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset" onClick={() => onOpen(row)}>
                                            {cell(row)}
                                        </button>
                                    ) : (
                                        <div className="px-3 py-2">{cell(row)}</div>
                                    )}
                                </TableCell>
                            ))}
                            {tools && <TableCell className="w-px px-3 py-0">{tools(row)}</TableCell>}
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );

    const phoneRow = (row: Row) => {
        const { lines, date, below } = phone(row);
        const end = !below && tools?.(row);
        const title = titleOf(row);
        const look = cn(rowTitleLook, !nameOf(row) && 'font-normal text-muted-foreground');
        const isTicked = selection.has(row.id);
        const tick = () => selection.toggle(row.id, !isTicked, false);

        return (
            <PhoneRow
                key={row.id}
                data-row={row.id}
                lines={lines}
                isTicked={isTicked}
                before={selection.isSelecting && <PhoneTick label={t('ui.select_record', { key: title })} isTicked={isTicked} onTick={tick} />}
                title={
                    selection.isSelecting ? (
                        <button type="button" tabIndex={-1} className={look} onClick={tick}>
                            {title}
                        </button>
                    ) : onOpen ? (
                        <button type="button" className={look} onClick={() => onOpen(row)}>
                            {title}
                        </button>
                    ) : (
                        <span className={look}>{title}</span>
                    )
                }
                below={below}
            >
                {date && <span className={cn('shrink-0 pl-3 text-sm text-muted-foreground tabular-nums', !end && 'pr-4')}>{date}</span>}
                {end && <span className="z-1 mr-1 ml-1 shrink-0">{end}</span>}
            </PhoneRow>
        );
    };

    return (
        <div aria-busy={busy} className={cn('transition-opacity duration-150', busy && 'opacity-50 delay-100')}>
            {rows.length === 0 ? (
                empty
            ) : isPhone || isNarrow ? (
                <ul aria-label={label} className="flex flex-col">
                    {rows.map(phoneRow)}
                </ul>
            ) : (
                table()
            )}
            {rows.length > 0 && <Pagination className="lg:px-6" rows={list} sizes={page.sizes} perPage={shown.perPage} onPage={(next) => lists.ask({ page: next })} onPerPage={(perPage) => lists.ask({}, perPage)} />}
        </div>
    );
}

// A subject in the words of the list, or that there is none.
export function Subject({ children }: { children: string }) {
    const t = useStrings();

    return children ? <span>{children}</span> : <span className="text-muted-foreground">{t('emails.subject.none')}</span>;
}
