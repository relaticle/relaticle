import { ArrowDown, ArrowUp, ChevronDown, Search } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { Skeleton } from '@/components/ui/skeleton';
import { TableCell, TableHead, TableRow } from '@/components/ui/table';
import { writeAddress } from '../../lib/address';
import { useRelated } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { formatSorts, type Direction, type Rows, type Sort } from '../table/types';

export const PAGE_SIZES = [25, 50, 100];
const TYPING_DELAY = 500;
const SKELETON_ROWS = 12;

export type Asked = { search: string; sort: Sort | null; page: number; perPage: number; when: string };

// The rows a tab asks for. The page number stands in the address, the rest is gone after a reload.
export function useListing<Answer extends Pick<Rows, 'lastPage'> & { data: unknown[] }>(url: string, pageName: string, sort: Sort | null = null) {
    const [asked, setAsked] = useState<Asked>(() => ({ search: '', sort, page: Number(new URLSearchParams(window.location.search).get(pageName)) || 1, perPage: PAGE_SIZES[0]!, when: '' }));
    const query = new URLSearchParams({ search: asked.search, page: String(asked.page), perPage: String(asked.perPage), sort: (asked.sort && formatSorts([asked.sort])) ?? '', when: asked.when });
    const { answer: rows, status, read } = useRelated<Answer>(`${url}?${query}`);
    const change = (changed: Partial<Asked>) => setAsked((current) => ({ ...current, ...changed }));

    // The last record of a page can be gone, and the page with it.
    const lastPage = rows?.data.length === 0 ? rows.lastPage : Infinity;

    useEffect(() => {
        if (status === 'ready' && asked.page > lastPage) {
            change({ page: lastPage });
        }
    }, [status, asked.page, lastPage]);

    useEffect(() => writeAddress({ [pageName]: asked.page > 1 ? String(asked.page) : null }), [pageName, asked.page]);
    useEffect(() => () => writeAddress({ [pageName]: null }), [pageName]);

    return { asked, rows, status, read, change };
}

type BarProps = { label: string; onSearch: (search: string) => void; filter?: ReactNode; children?: ReactNode };

export function TabBar({ label, onSearch, filter, children }: BarProps) {
    return (
        <div className="flex items-center gap-3 px-6 py-3 max-sm:flex-wrap max-sm:gap-2 max-sm:px-4">
            <h2 className="flex-1 text-base font-semibold max-sm:sr-only">{label}</h2>
            <div className="flex items-center gap-2 max-sm:order-last max-sm:w-full">
                <SearchBox onSearch={onSearch} />
                {filter}
            </div>
            {children}
        </div>
    );
}

export function SearchBox({ onSearch, search = '', placeholder, className }: { onSearch: (search: string) => void; search?: string; placeholder?: string; className?: string }) {
    const t = useStrings();
    const [typed, setTyped] = useState(search);
    const typing = useRef(0);
    const label = placeholder ?? t('ui.search');

    useEffect(() => () => clearTimeout(typing.current), []);

    const type = (text: string) => {
        setTyped(text);
        clearTimeout(typing.current);
        typing.current = window.setTimeout(() => onSearch(text), TYPING_DELAY);
    };

    return (
        <InputGroup className={cn('w-53 bg-background max-sm:h-11 max-sm:w-auto max-sm:flex-1', className)}>
            <InputGroupAddon>
                <Search />
            </InputGroupAddon>
            <InputGroupInput type="search" maxLength={1000} autoComplete="off" placeholder={label} aria-label={label} value={typed} className="max-sm:text-base" onChange={(event) => type(event.target.value)} />
        </InputGroup>
    );
}

type HeadProps = { name: string; label: string; sort: Sort | null; onSort: (sort: Sort | null) => void; className?: string };

export const headLook = 'h-9 tablet:h-11 px-3 text-gray-700 dark:text-gray-200';

export function SortableHead({ name, label, sort, onSort, className }: HeadProps) {
    const direction = sort?.column === name ? sort.direction : null;
    const Icon = direction === 'asc' ? ArrowUp : direction === 'desc' ? ArrowDown : ChevronDown;
    const next = { none: 'asc', asc: 'desc', desc: null }[direction ?? 'none'] as Direction | null;

    return (
        <TableHead className={cn(headLook, className)} aria-sort={direction ? ({ asc: 'ascending', desc: 'descending' } as const)[direction] : 'none'}>
            <button type="button" tabIndex={0} className="touch-target relative inline-flex items-center gap-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" onClick={() => onSort(next && { column: name, direction: next })}>
                {label}
                <Icon className={`size-4 ${direction ? '' : 'text-muted-foreground'}`} />
            </button>
        </TableHead>
    );
}

export function LoadingRows({ columns, before = 0, after = 1 }: { columns: number; before?: number; after?: number }) {
    return Array.from({ length: SKELETON_ROWS }, (_, row) => (
        <TableRow key={row} className="hover:bg-transparent">
            {before > 0 && <TableCell colSpan={before} />}
            {Array.from({ length: columns }, (_, index) => (
                <TableCell key={index} className="h-10 px-3">
                    <Skeleton className="h-3" style={{ width: `${40 + ((row + index) % 4) * 12}%` }} />
                </TableCell>
            ))}
            <TableCell colSpan={after} />
        </TableRow>
    ));
}

export function LoadingList({ rows = 5 }: { rows?: number }) {
    return (
        <div aria-hidden="true" className="flex flex-col border-t">
            {Array.from({ length: rows }, (_, row) => (
                <div key={row} className="flex h-16 flex-col justify-center gap-2 border-b px-4">
                    <Skeleton className="h-3 w-3/5" />
                    <Skeleton className="h-3 w-2/5" />
                </div>
            ))}
        </div>
    );
}
