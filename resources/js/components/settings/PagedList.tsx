import { cn } from 'cn';
import type { ReactNode } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { LoadFailed } from '../record/Message';
import { SearchBox } from '../record/listing';
import { ActiveFilters, type ActiveFilter } from '../table/FilterTools';
import { Pagination } from '../table/Pagination';
import type { Rows } from '../table/types';

type Listed<Row> = Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'> & { data: Row[] };
type Column<Row> = { name: string; label: string; head?: ReactNode; className?: string; draw: (row: Row) => ReactNode };

// What `usePagedList` answers.
type Asking = {
    asked: { search: string };
    shown: { search: string; perPage: number };
    busy: boolean;
    failed: boolean;
    searchKey: string;
    ask: (change: { search?: string; page?: number }, perPage?: number) => void;
    retry: () => void;
    clearSearch: () => void;
};

type Props<Row> = {
    label: string;
    asking: Asking;
    list: Listed<Row>;
    sizes: number[];
    searchLabel: string;
    // The button of the filters, and those in use beside the search.
    tools?: ReactNode;
    filters?: ActiveFilter[];
    onClear?: () => void;
    columns: Column<Row>[];
    phoneRow: (row: Row) => ReactNode;
    empty: ReactNode;
};

export const rule = 'border-gray-200 dark:border-white/10';

// A list inside the settings that the server searches and splits into pages. A phone draws each row on its own.
export function PagedList<Row extends { id: string | number }>({ label, asking, list, sizes, searchLabel, tools, filters = [], onClear, columns, phoneRow, empty }: Props<Row>) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { asked, shown, busy, failed, ask, retry, clearSearch, searchKey } = asking;
    const search = shown.search ? [{ label: `${t('filtering.search.indicator')}: ${shown.search}`, remove: () => clearSearch() }] : [];

    const rows = () => {
        if (failed) {
            return <LoadFailed onRetry={retry} />;
        }

        if (list.data.length === 0) {
            return empty;
        }

        return isPhone ? (
            <ul aria-label={label}>{list.data.map(phoneRow)}</ul>
        ) : (
            <WideRows label={label} columns={columns} rows={list.data} />
        );
    };

    return (
        <>
            <div className={cn('flex items-center gap-4 border-b px-4 py-3 max-sm:gap-2 sm:justify-end sm:px-6', rule)}>
                <SearchBox key={searchKey} search={asked.search} placeholder={searchLabel} className="h-9 min-w-0 sm:w-68" onSearch={(search) => ask({ search })} />
                {tools}
            </div>
            <ActiveFilters filters={[...search, ...filters]} onClear={onClear ?? (() => clearSearch())} />
            <div aria-busy={busy} className={cn('transition-opacity duration-150', busy && 'opacity-50 delay-100')}>
                {rows()}
                {!failed && list.data.length > 0 && (
                    <Pagination className={cn('border-t max-sm:border-t-0', rule)} rows={list} sizes={sizes} perPage={shown.perPage} onPage={(page) => ask({ page })} onPerPage={(perPage) => ask({}, perPage)} />
                )}
            </div>
        </>
    );
}

function WideRows<Row extends { id: string | number }>({ label, columns, rows }: { label: string; columns: Column<Row>[]; rows: Row[] }) {
    const t = useStrings();

    return (
        <Table aria-label={label}>
            <TableHeader>
                <TableRow className={cn('hover:bg-transparent', rule)}>
                    {columns.map(({ name, label: heading, head, className }) => (
                        <TableHead key={name} aria-label={heading ? undefined : t('ui.actions')} className={cn('h-9 px-3 text-gray-700 first:pl-6 dark:text-gray-200', className)}>
                            {head ?? heading}
                        </TableHead>
                    ))}
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row.id} data-row={row.id} className={cn('hover:bg-transparent', rule)}>
                        {columns.map(({ name, draw, className }) => (
                            <TableCell key={name} className={cn('px-3 py-1 not-first:border-l', rule, className)}>
                                {draw(row)}
                            </TableCell>
                        ))}
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
