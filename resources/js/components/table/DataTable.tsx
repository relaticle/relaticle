import { Building2, RotateCw, WifiOff } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from 'react';
import { openAutofill } from '../../lib/autofill';
import { focusSoon, useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { AutofillSettings } from '../autofill/AutofillSettings';
import { RecordPreview, type Previewed } from '../record/RecordPreview';
import { Button } from '../ui';
import { AddColumn } from './AddColumn';
import { BodyRow } from './BodyRow';
import { BulkBar } from './BulkBar';
import { ColumnMenu } from './ColumnMenu';
import { headerSelector, moveTargets } from './columns';
import { EmptyState } from './EmptyState';
import { HeaderCell } from './HeaderCell';
import { Pagination } from './Pagination';
import type { Column } from './types';
import type { CompaniesTable } from './useCompaniesTable';
import type { Selection } from './useSelection';

const ADD_COLUMN_WIDTH = 224;
const EMPTY_COLUMN_WIDTH = 64;
const DEFAULT_WIDTH = 180;
const SELECTION_WIDTH = 52;
const SKELETON_ROWS = 12;
const BAR_WIDTHS = [70, 45, 60, 35, 55];

type OpenColumn = { name: string; header: HTMLElement };
type Props = { table: CompaniesTable; selection: Selection; toolbar: ReactNode; onLabel: (column: Column, returnTo: string) => void };

export function DataTable({ table, selection, toolbar, onLabel }: Props) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const box = useRef<HTMLDivElement>(null);
    const [boxWidth, setBoxWidth] = useState(0);
    const [isScrolled, setIsScrolled] = useState(false);
    const [resizing, setResizing] = useState<{ name: string; width: number } | null>(null);
    const [menu, setMenu] = useState<OpenColumn | null>(null);
    const [settings, setSettings] = useState<OpenColumn | null>(null);
    const { state, shown, sorts, columns } = table;
    const { rows, icon, urls, can, bulk, limits } = table.page;
    const [previewed, setPreviewed] = useState<Previewed | null>(null);
    const isSelectable = bulk.length > 0;
    const selectionWidth = isSelectable ? SELECTION_WIDTH : 0;

    const closePreview = (isLeaving: boolean) => {
        const opener = document.querySelector<HTMLElement>('.fi-record-previewing .fi-record-preview-trigger');

        setPreviewed(null);
        table.read();

        if (!isLeaving) {
            requestAnimationFrame(() => opener?.focus());
        }
    };

    const widthOf = (column: Column) => (resizing?.name === column.name ? resizing.width : (state.widths[column.name] ?? column.width));
    const pinned = useMemo(() => shown.filter((column) => state.pinned.includes(column.name)).map((column) => column.name), [shown, state.pinned]);
    const lastWidth = state.columns.every((column) => column.shown) ? EMPTY_COLUMN_WIDTH : ADD_COLUMN_WIDTH;
    const columnsWidth = shown.reduce((total, column) => total + widthOf(column), lastWidth + selectionWidth);
    const pinnedWidth = shown.reduce((total, column) => total + (pinned.includes(column.name) ? widthOf(column) : 0), selectionWidth);
    const widest = Math.min(DEFAULT_WIDTH, Math.max(0, ...shown.filter((column) => !pinned.includes(column.name)).map(widthOf)));
    const sticks = pinned.length > 0 && !isPhone && pinnedWidth + lastWidth + widest <= boxWidth;
    const names = shown.map((column) => column.name).join();
    const sticking = useMemo(() => (sticks ? pinned : []), [pinned, sticks]);

    // Widths live on the table as variables, so a resize never draws the rows again.
    const styles = useMemo(
        () =>
            Object.fromEntries(
                names.split(',').map((name, index): [string, CSSProperties] => {
                    const width = `var(--column-${index})`;

                    return [name, { width, minWidth: width, maxWidth: width, overflow: 'hidden', left: sticking.includes(name) ? `var(--pin-${index})` : undefined }];
                }),
            ),
        [names, sticking],
    );

    let left = selectionWidth;
    const variables: Record<string, string> = {};

    shown.forEach((column, index) => {
        variables[`--column-${index}`] = `${widthOf(column)}px`;
        variables[`--pin-${index}`] = `${left}px`;
        left += widthOf(column);
    });

    useEffect(() => {
        const element = box.current;

        if (!element) {
            return;
        }

        const observer = new ResizeObserver(() => setBoxWidth(element.clientWidth));

        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    const page = rows?.page;

    useEffect(() => {
        box.current?.scrollTo({ top: 0 });
    }, [page]);

    const change = (run: () => void, focus: string | null) => {
        run();

        if (focus) {
            focusSoon(headerSelector(focus));
        }
    };

    const step = (name: string, direction: 'left' | 'right') => {
        const target = moveTargets(shown, state.pinned, name)[direction];

        if (target) {
            change(() => columns.move(name, target.before), name);
        }
    };

    const isFiltered = state.rules.length > 0 || state.deleted !== null;
    const isEmpty = rows !== undefined && rows.data.length === 0 && !table.failed;
    const menuColumn = shown.find((column) => column.name === menu?.name);
    const settingsColumn = shown.find((column) => column.name === settings?.name);
    const pagination = rows && !(isEmpty && rows.total === 0) && (
        <Pagination
            rows={rows}
            sizes={limits.perPage}
            perPage={state.perPage}
            onPage={(next) => {
                table.read({ page: next });
                isPhone && window.scrollTo({ top: 0 });
            }}
            onPerPage={(perPage) => table.change({ perPage })}
        />
    );

    return (
        <div className={`fi-ta ${table.busy ? 'fi-filter-busy' : ''}`} aria-busy={table.busy || undefined}>
            <div className="fi-ta-ctn fi-ta-ctn-with-footer fi-ta-ctn-with-header">
                <div className="fi-ta-main">
                    <div className="fi-ta-header-ctn">{toolbar}</div>
                    <div ref={box} className={`fi-ta-content-ctn fi-fixed-positioning-context relative ${table.isLoading ? 'fi-ta-skeleton' : ''}`} onScroll={(event) => setIsScrolled(event.currentTarget.scrollLeft > 0)}>
                        <table
                            aria-label={t('company.plural_label')}
                            className={`fi-ta-table fi-ta-table-stacked-on-mobile fi-ta-resizable-table ${sticks ? 'fi-ta-has-pinned' : ''}`}
                            data-scrolled-x={isScrolled || undefined}
                            style={isPhone ? undefined : ({ tableLayout: 'fixed', width: columnsWidth > boxWidth ? columnsWidth : '100%', ...variables } as CSSProperties)}
                        >
                            <thead>
                                <tr>
                                    {isSelectable && (
                                        <th scope="col" className="fi-ta-cell fi-ta-selection-cell">
                                            <input
                                                type="checkbox"
                                                ref={(box) => {
                                                    if (box) {
                                                        box.indeterminate = selection.isPagePartlyTicked;
                                                    }
                                                }}
                                                checked={selection.isPageTicked}
                                                disabled={!rows?.data.length}
                                                aria-label={t('ui.select_page')}
                                                className="fi-ta-page-checkbox fi-checkbox-input"
                                                onChange={selection.togglePage}
                                            />
                                        </th>
                                    )}
                                    {shown.map((column) => (
                                        <HeaderCell
                                            key={column.name}
                                            column={column}
                                            style={{ ...styles[column.name], overflow: undefined }}
                                            bounds={limits.width}
                                            sorted={sorts.find((sort) => sort.column === column.name)?.direction ?? null}
                                            isPinned={pinned.includes(column.name)}
                                            isLastPin={sticking.at(-1) === column.name}
                                            isMenuOpen={menu?.name === column.name}
                                            onMenu={(header) => setMenu(menu?.name === column.name ? null : { name: column.name, header })}
                                            onMenuClose={() => setMenu(null)}
                                            onMove={(direction) => step(column.name, direction)}
                                            onDrop={(before) => columns.move(column.name, before === null ? null : (shown[before]?.name ?? null))}
                                            onResizing={(width) => setResizing({ name: column.name, width })}
                                            onResize={(width) => {
                                                setResizing(null);
                                                columns.resize(column.name, width);
                                            }}
                                        />
                                    ))}
                                    <th scope="col" className="fi-ta-header-cell fi-align-end">
                                        <AddColumn table={table} types={table.page.attributeTypes} />
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows?.data.map((row, index) => (
                                    <BodyRow
                                        key={row.id}
                                        row={row}
                                        columns={shown}
                                        styles={styles}
                                        pinned={sticking}
                                        icon={icon}
                                        palettes={rows.palettes}
                                        linksUrl={`${urls.list}/table`}
                                        position={(rows.page - 1) * state.perPage + index}
                                        isPreviewed={previewed?.id === row.id}
                                        onPreview={setPreviewed}
                                        isTicked={selection.has(row.id)}
                                        onTick={isSelectable ? selection.toggle : undefined}
                                    />
                                ))}
                                {table.isLoading &&
                                    Array.from({ length: SKELETON_ROWS }, (_, row) => (
                                        <tr key={row} className="fi-ta-row">
                                            {isSelectable && (
                                                <td className="fi-ta-cell fi-ta-selection-cell">
                                                    <span className="fi-ta-skeleton-box" />
                                                </td>
                                            )}
                                            {shown.map((column, index) => (
                                                <td key={column.name} className="fi-ta-cell" style={styles[column.name]}>
                                                    <span className="flex h-6 items-center">
                                                        <span className="fi-ta-skeleton-bar" style={{ width: `${BAR_WIDTHS[(row + index) % BAR_WIDTHS.length]}%` }} />
                                                    </span>
                                                </td>
                                            ))}
                                            <td className="fi-ta-skeleton-trailing-cell" />
                                        </tr>
                                    ))}
                            </tbody>
                            {pagination && (
                                <tfoot>
                                    <tr>
                                        <td className="fi-ta-pagination-footer" style={{ '--table-visible-width': `${boxWidth}px` } as CSSProperties}>
                                            {pagination}
                                        </td>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                    {table.failed && !rows && (
                        <EmptyState className="fi-ta-load-failed" role="alert" icon={<WifiOff className="fi-icon fi-size-lg" />} heading={t('load_failed.heading')} description={t('load_failed.description')}>
                            <Button icon={RotateCw} className="max-sm:min-h-11" onClick={() => table.read()}>
                                {t('load_failed.retry')}
                            </Button>
                        </EmptyState>
                    )}
                    {isEmpty &&
                        (isFiltered ? (
                            <EmptyState icon={<Building2 className="fi-icon fi-size-lg" />} heading={t('filters.empty_heading', { records: t('company.plural_label') })} description={t('filters.empty_description')}>
                                <Button onClick={() => table.change({ rules: [], deleted: null })}>{t('filters.clear')}</Button>
                            </EmptyState>
                        ) : (
                            <EmptyState icon={<Building2 className="fi-icon fi-size-lg" />} heading={t('ui.empty', { model: t('company.plural_label') })} description={t('company.empty_state.description')} />
                        ))}
                    {pagination && isPhone && pagination}
                    <BulkBar actions={bulk} selection={selection} deleted={state.deleted} url={table.page.urls.list} onChanged={() => table.read()} />
                </div>
            </div>
            {menu && menuColumn && (
                <ColumnMenu
                    column={menuColumn}
                    header={menu.header}
                    targets={moveTargets(shown, state.pinned, menuColumn.name)}
                    isPinned={state.pinned.includes(menuColumn.name)}
                    direction={sorts.find((sort) => sort.column === menuColumn.name)?.direction ?? null}
                    onSort={(direction) => {
                        const name = menuColumn.name;
                        const isSorted = sorts.some((sort) => sort.column === name);

                        change(() => table.sortBy(isSorted ? sorts.map((sort) => (sort.column === name ? { column: name, direction } : sort)) : [{ column: name, direction }, ...sorts]), name);
                    }}
                    onMove={(before) => change(() => columns.move(menuColumn.name, before), menuColumn.name)}
                    onPin={() => change(() => columns.pin(menuColumn.name), menuColumn.name)}
                    onUnpin={() => change(() => columns.unpin(menuColumn.name), menuColumn.name)}
                    onHide={(neighbour) => change(() => columns.hide(menuColumn.name), neighbour)}
                    onLabel={() => onLabel(menuColumn, headerSelector(menuColumn.name))}
                    onSettings={() => setSettings(menu)}
                    onRun={() => menuColumn.attribute && openAutofill({ attribute: menuColumn.attribute })}
                    editUrl={menuColumn.attribute && can.manageAttributes ? `${urls.editAttribute}&${new URLSearchParams({ 'actionArguments[fieldId]': menuColumn.attribute })}` : null}
                    onClose={() => setMenu(null)}
                />
            )}
            {previewed && <RecordPreview shown={previewed} listUrl={urls.list} icon={icon} onMove={setPreviewed} onClose={closePreview} />}
            {settings && settingsColumn?.attribute && (
                <AutofillSettings
                    url={`${urls.list}/autofill/${settingsColumn.attribute}/settings`}
                    header={settings.header}
                    onSaved={() => table.read()}
                    onBack={() => {
                        setSettings(null);
                        setMenu(settings);
                    }}
                    onClose={() => setSettings(null)}
                />
            )}
        </div>
    );
}
