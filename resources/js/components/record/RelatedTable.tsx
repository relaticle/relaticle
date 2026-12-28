import { ArrowDown, ArrowUp, ChevronDown, Plus, RotateCw, Search, WifiOff } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { writeAddress } from '../../lib/address';
import { ask } from '../../lib/ask';
import { request } from '../../lib/http';
import { openForm } from '../../lib/record-form';
import { RELATED_CHANGED, tellRelatedChanged } from '../../lib/related';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { PathIcon } from '../PathIcon';
import { CellValue, holdsLinks } from '../table/CellValue';
import { Pagination } from '../table/Pagination';
import { formatSorts, type Direction } from '../table/types';
import { useSelection } from '../table/useSelection';
import { AttachDialog } from './AttachDialog';
import { RelatedList } from './RelatedList';
import { RowMenu } from './RowMenu';
import type { CompanyPage, RecordTab, RelatedChange, RelatedColumn, RelatedRow, RelatedRows, RelatedTableInfo } from './types';

const PAGE_SIZES = [25, 50, 100];
const TYPING_DELAY = 500;
const SKELETON_ROWS = 12;

type Asked = { search: string; sort: { column: string; direction: Direction } | null; page: number; perPage: number };
type Props = { company: CompanyPage['company']; tab: RecordTab; info: RelatedTableInfo };

export function RelatedTable({ company, tab, info }: Props) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { can, words, entity } = info;
    const url = `${company.url}/related/${entity}`;
    const { asked, change, rows, status, read } = useRelatedRows(url, `${tab.name}RelationManagerPage`);
    const [typed, setTyped] = useState('');
    const [isAttaching, setIsAttaching] = useState(false);
    const typing = useRef(0);
    const pageIds = rows?.data.map((row) => row.id) ?? [];
    const selection = useSelection(pageIds, asked.search);

    useEffect(() => () => clearTimeout(typing.current), []);

    const search = (text: string) => {
        setTyped(text);
        clearTimeout(typing.current);
        typing.current = window.setTimeout(() => change({ search: text, page: 1 }), TYPING_DELAY);
    };

    const save = async (kind: RelatedChange, ids: string[]) => {
        showToast(await request<Toast>(`${url}/${kind}`, { method: 'POST', body: { ids } }));
        selection.clear();
        tellRelatedChanged();
    };

    const askFor = (kind: 'detach' | 'delete', row: RelatedRow) =>
        ask({
            title: t(kind === 'delete' ? 'ui.delete_title' : 'ui.detach_title', { label: row.title }),
            submit: t(kind === 'delete' ? 'ui.delete' : 'ui.detach'),
            tone: 'danger',
            run: () => save(kind, [row.id]),
        });

    const askForSelected = (kind: 'detach' | 'delete') =>
        ask({
            title: kind === 'delete' ? words.deleteSelected : words.detachSelected,
            submit: t(kind === 'delete' ? 'ui.delete' : 'ui.detach'),
            tone: 'danger',
            run: () => save(kind, selection.ids),
        });

    const selectAll = () =>
        void request<string[]>(`${url}?${new URLSearchParams({ ids: '1', search: asked.search })}`)
            .then(selection.select)
            .catch(tellFailure);

    const menuOf = (row: RelatedRow) => <RowMenu row={row} entity={entity} onAsk={(kind) => askFor(kind, row)} />;
    const isSelectable = !isPhone && (can.deleteSelected || can.detachSelected);

    return (
        <div data-slot="related-table" className="flex flex-col max-sm:-mx-4">
            <div className="flex items-center gap-3 px-6 py-3 max-sm:flex-wrap max-sm:gap-2 max-sm:px-4">
                <h2 className="flex-1 text-base font-semibold max-sm:sr-only">{tab.label}</h2>
                <InputGroup className="w-53 bg-background max-sm:order-last max-sm:h-11 max-sm:w-full">
                    <InputGroupAddon>
                        <Search />
                    </InputGroupAddon>
                    <InputGroupInput type="search" maxLength={1000} autoComplete="off" placeholder={t('ui.search')} aria-label={t('ui.search')} value={typed} className="max-sm:text-base" onChange={(event) => search(event.target.value)} />
                </InputGroup>
                {can.create && (
                    <Button variant="outline" tabIndex={0} className="max-sm:h-11 max-sm:flex-1" onClick={() => openForm({ entity, company: company.id })}>
                        <Plus className="text-muted-foreground" />
                        {words.create}
                    </Button>
                )}
                {can.attach && (
                    <Button variant="outline" tabIndex={0} className="max-sm:h-11 max-sm:flex-1" onClick={() => setIsAttaching(true)}>
                        {t('ui.attach')}
                    </Button>
                )}
            </div>
            {selection.ids.length > 0 && (
                <div className="flex items-center gap-3 border-y bg-muted px-6 py-1.5 text-sm">
                    <span role="status">{t('bulk_bar.selected_count', { count: selection.ids.length })}</span>
                    {rows && selection.ids.length < rows.total && (
                        <Button variant="link" size="sm" tabIndex={0} className="px-0" onClick={selectAll}>
                            {t('ui.select_all', { count: rows.total })}
                        </Button>
                    )}
                    <Button variant="link" size="sm" tabIndex={0} className="px-0 text-muted-foreground" onClick={selection.clear}>
                        {t('ui.deselect_all')}
                    </Button>
                    <span className="flex-1" />
                    {can.detachSelected && (
                        <Button variant="outline" size="sm" tabIndex={0} onClick={() => askForSelected('detach')}>
                            {t('ui.detach_selected')}
                        </Button>
                    )}
                    {can.deleteSelected && (
                        <Button variant="destructive" size="sm" tabIndex={0} onClick={() => askForSelected('delete')}>
                            {t('ui.delete_selected')}
                        </Button>
                    )}
                </div>
            )}
            {isPhone ? (
                <RelatedList company={company} label={tab.label} icon={tab.icon} info={info} rows={rows} isLoading={status === 'loading'} menuOf={menuOf} />
            ) : (
                <Table aria-label={tab.label} aria-busy={status === 'loading'} className={rows && status === 'loading' ? 'opacity-60' : ''}>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            {isSelectable && (
                                <TableHead className="h-9 w-13 pr-0 pl-6">
                                    <Checkbox aria-label={t('ui.select_page')} disabled={pageIds.length === 0} checked={selection.isPageTicked} indeterminate={selection.isPagePartlyTicked} onCheckedChange={selection.togglePage} />
                                </TableHead>
                            )}
                            {info.columns.map((column) => (
                                <ColumnHead key={column.name} column={column} sort={asked.sort} onSort={(sort) => change({ sort })} />
                            ))}
                            <TableHead className="h-9 w-14" aria-label={t('ui.actions')} />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows?.data.map((row) => (
                            <TableRow key={row.id} data-state={selection.has(row.id) ? 'selected' : undefined} className="border-border">
                                {isSelectable && (
                                    <TableCell className="py-0 pr-0 pl-6">
                                        <Checkbox
                                            aria-label={t('ui.select_record', { key: row.title })}
                                            checked={selection.has(row.id)}
                                            onCheckedChange={(isTicked, { event }) => selection.toggle(row.id, isTicked, event instanceof MouseEvent && event.shiftKey)}
                                        />
                                    </TableCell>
                                )}
                                {info.columns.map((column, index) => (
                                    <TableCell key={column.name} className="border-r p-0">
                                        <RowCell row={row} column={column} entity={entity} icon={tab.icon} palettes={rows.palettes} isTitle={index === 0} />
                                    </TableCell>
                                ))}
                                <TableCell className="py-0 pr-4 pl-1">{menuOf(row)}</TableCell>
                            </TableRow>
                        ))}
                        {!rows &&
                            status === 'loading' &&
                            Array.from({ length: SKELETON_ROWS }, (_, row) => (
                                <TableRow key={row} className="hover:bg-transparent">
                                    {isSelectable && <TableCell />}
                                    {info.columns.map((column, index) => (
                                        <TableCell key={column.name} className="h-10 px-3">
                                            <Skeleton className="h-3" style={{ width: `${40 + ((row + index) % 4) * 12}%` }} />
                                        </TableCell>
                                    ))}
                                    <TableCell />
                                </TableRow>
                            ))}
                    </TableBody>
                </Table>
            )}
            {status === 'failed' && !rows && (
                <TableMessage icon={<WifiOff className="size-5" />} heading={t('load_failed.heading')} text={t('load_failed.description')}>
                    <Button variant="outline" tabIndex={0} className="max-sm:h-11" onClick={read}>
                        <RotateCw />
                        {t('load_failed.retry')}
                    </Button>
                </TableMessage>
            )}
            {rows?.data.length === 0 && <TableMessage icon={<PathIcon d={tab.icon} className="size-5" />} heading={words.empty} text={words.emptyHint} />}
            {rows && rows.total > 0 && (
                <div className="px-6 py-3 max-sm:px-4">
                    <Pagination rows={rows} sizes={PAGE_SIZES} perPage={asked.perPage} onPage={(page) => change({ page })} onPerPage={(perPage) => change({ perPage, page: 1 })} />
                </div>
            )}
            {isAttaching && <AttachDialog company={company} entity={entity} title={words.attach} onAttach={(id) => save('attach', [id])} onClose={() => setIsAttaching(false)} />}
        </div>
    );
}

function useRelatedRows(url: string, pageName: string) {
    const [asked, setAsked] = useState<Asked>(() => ({ search: '', sort: null, page: Number(new URLSearchParams(window.location.search).get(pageName)) || 1, perPage: PAGE_SIZES[0]! }));
    const [rows, setRows] = useState<RelatedRows | null>(null);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
    const [round, setRound] = useState(0);
    const read = () => setRound((count) => count + 1);

    useWindowEvent(RELATED_CHANGED, read);

    useEffect(() => {
        const load = new AbortController();
        const query = new URLSearchParams({ search: asked.search, page: String(asked.page), perPage: String(asked.perPage) });
        const sort = asked.sort && formatSorts([asked.sort]);

        if (sort) {
            query.set('sort', sort);
        }

        setStatus('loading');
        request<RelatedRows>(`${url}?${query}`, { signal: load.signal })
            .then((answer) => {
                // The last record of a page can be gone, and the page with it.
                if (answer.data.length === 0 && asked.page > answer.lastPage) {
                    setAsked({ ...asked, page: answer.lastPage });

                    return;
                }

                setRows(answer);
                setStatus('ready');
            })
            .catch(() => {
                if (!load.signal.aborted) {
                    setStatus('failed');
                    tellFailure();
                }
            });
        writeAddress({ [pageName]: asked.page > 1 ? String(asked.page) : null });

        return () => load.abort();
    }, [url, pageName, asked, round]);

    useEffect(() => () => writeAddress({ [pageName]: null }), [pageName]);

    return { asked, rows, status, read, change: (changed: Partial<Asked>) => setAsked((current) => ({ ...current, ...changed })) };
}

type HeadProps = { column: RelatedColumn; sort: Asked['sort']; onSort: (sort: Asked['sort']) => void };

function ColumnHead({ column, sort, onSort }: HeadProps) {
    const direction = sort?.column === column.name ? sort.direction : null;
    const Icon = direction === 'asc' ? ArrowUp : direction === 'desc' ? ArrowDown : ChevronDown;
    const next = { none: 'asc', asc: 'desc', desc: null }[direction ?? 'none'] as Direction | null;

    if (!column.sortable) {
        return <TableHead className="h-9 px-3 text-gray-700 dark:text-gray-200">{column.label}</TableHead>;
    }

    return (
        <TableHead className="h-9 px-3 text-gray-700 dark:text-gray-200" aria-sort={direction ? ({ asc: 'ascending', desc: 'descending' } as const)[direction] : 'none'}>
            <button type="button" tabIndex={0} className="inline-flex items-center gap-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" onClick={() => onSort(next && { column: column.name, direction: next })}>
                {column.label}
                <Icon className={`size-4 ${direction ? '' : 'text-muted-foreground'}`} />
            </button>
        </TableHead>
    );
}

type CellProps = { row: RelatedRow; column: RelatedColumn; entity: RelatedTableInfo['entity']; icon: string; palettes: RelatedRows['palettes']; isTitle: boolean };

function RowCell({ row, column, entity, icon, palettes, isTitle }: CellProps) {
    const value = <CellValue cell={row.cells[column.name] ?? {}} column={column} icon={icon} palettes={palettes} />;
    const stop = isTitle ? 0 : -1;

    if (holdsLinks(column)) {
        return value;
    }

    return entity === 'people' ? (
        <a href={row.url} tabIndex={stop} className="block">
            {value}
        </a>
    ) : (
        <button type="button" tabIndex={stop} className="block w-full cursor-pointer text-left" onClick={() => openForm({ entity, record: row.id })}>
            {value}
        </button>
    );
}

function TableMessage({ icon, heading, text, children }: { icon: React.ReactNode; heading: string; text: string; children?: React.ReactNode }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col items-center gap-1 px-6 py-12 text-center">
            <span className="mb-3 flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">{icon}</span>
            <h3 id={id} className="text-base font-semibold">
                {heading}
            </h3>
            <p className="text-sm text-muted-foreground">{text}</p>
            {children && <div className="mt-4">{children}</div>}
        </section>
    );
}
