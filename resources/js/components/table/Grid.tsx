import { Fragment, useEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from 'react';
import { cn } from 'cn';
import { Checkbox } from '@/components/ui/checkbox';
import { useTopOfNewPage } from '../../lib/scroll';
import { useStrings } from '../../lib/strings';
import type { Previewed } from '../record/RecordPreview';
import { AddColumn } from './AddColumn';
import { BodyRow, cellLook, selectionCellLook } from './BodyRow';
import { headingOf, rowsOf } from './groups';
import { HeaderCell, headLook, pinnedLook } from './HeaderCell';
import type { Column, Rows } from './types';
import type { RecordTable } from './useRecordTable';
import type { Selection } from './useSelection';

const ADD_COLUMN_WIDTH = 224;
const EMPTY_COLUMN_WIDTH = 64;
const DEFAULT_WIDTH = 180;
const SELECTION_WIDTH = 52;
// Without tick boxes the first column starts where the page does.
const firstColumnLook = '[&_tbody_tr>:first-child]:pl-1 lg:[&_tbody_tr>:first-child]:pl-3 [&_thead_tr>:first-child]:pl-4 lg:[&_thead_tr>:first-child]:pl-6';

type Props = {
    table: RecordTable;
    rows: Rows;
    selection: Selection;
    openMenu: string | null;
    onMenu: (name: string, header: HTMLElement) => void;
    onMenuClose: () => void;
    onStep: (name: string, direction: 'left' | 'right') => void;
    previewed: Previewed | null;
    onPreview: (previewed: Previewed) => void;
    pagination: ReactNode;
};

export function Grid({ table, rows, selection, openMenu, onMenu, onMenuClose, onStep, previewed, onPreview, pagination }: Props) {
    const t = useStrings();
    const box = useRef<HTMLDivElement>(null);
    const [boxWidth, setBoxWidth] = useState(0);
    const [isScrolled, setIsScrolled] = useState(false);
    const [resizing, setResizing] = useState<{ name: string; width: number } | null>(null);
    const { state, shown, sorts, columns } = table;
    const { entity, opensInForm, icon, shape, urls, bulk, limits, attributeTypes } = table.page;
    const isSelectable = bulk.length > 0;
    const selectionWidth = isSelectable ? SELECTION_WIDTH : 0;

    const widthOf = (column: Column) => (resizing?.name === column.name ? resizing.width : (state.widths[column.name] ?? column.width));
    const pinned = useMemo(() => shown.filter((column) => state.pinned.includes(column.name)).map((column) => column.name), [shown, state.pinned]);
    const lastWidth = state.columns.every((column) => column.shown) && attributeTypes.length === 0 ? EMPTY_COLUMN_WIDTH : ADD_COLUMN_WIDTH;
    const columnsWidth = shown.reduce((total, column) => total + widthOf(column), lastWidth + selectionWidth);
    const pinnedWidth = shown.reduce((total, column) => total + (pinned.includes(column.name) ? widthOf(column) : 0), selectionWidth);
    const widest = Math.min(DEFAULT_WIDTH, Math.max(0, ...shown.filter((column) => !pinned.includes(column.name)).map(widthOf)));
    const sticks = pinned.length > 0 && pinnedWidth + lastWidth + widest <= boxWidth;
    const names = shown.map((column) => column.name).join();
    const sticking = useMemo(() => (sticks ? pinned : []), [pinned, sticks]);

    // Widths live on the table as variables, so a resize never draws the rows again.
    const styles = useMemo(
        () => Object.fromEntries(names.split(',').map((name, index): [string, CSSProperties] => [name, { width: `var(--column-${index})`, left: sticking.includes(name) ? `var(--pin-${index})` : undefined }])),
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

    useTopOfNewPage(box, 'rows', rows.page);

    return (
        <div
            ref={box}
            data-table-box=""
            scroll-region=""
            className={cn('relative min-h-0 overflow-auto overscroll-contain transition-opacity duration-150 motion-reduce:transition-none', table.busy && 'opacity-50 delay-100', rows.data.length !== 0 && 'flex-1')}
            onScroll={(event) => setIsScrolled(event.currentTarget.scrollLeft > 0)}
        >
            <div style={{ minWidth: columnsWidth }}>
                <table aria-label={t('resource.plural_label')} data-scrolled={isScrolled || undefined} className={cn('group/table w-full table-fixed border-separate border-spacing-0', !isSelectable && firstColumnLook)} style={variables as CSSProperties}>
                    <thead className="sticky top-0 z-16">
                        <tr>
                            {isSelectable && (
                                <th scope="col" className={cn(headLook, selectionCellLook, sticks && [pinnedLook, 'left-0 z-12'])} style={{ width: SELECTION_WIDTH }}>
                                    <Checkbox data-page-checkbox="" checked={selection.isPageTicked} indeterminate={selection.isPagePartlyTicked} disabled={!rows.data.length} aria-label={t('ui.select_page')} onCheckedChange={selection.togglePage} />
                                </th>
                            )}
                            {shown.map((column) => (
                                <HeaderCell
                                    key={column.name}
                                    column={column}
                                    style={styles[column.name] ?? {}}
                                    bounds={limits.width}
                                    sorted={sorts.find((sort) => sort.column === column.name)?.direction ?? null}
                                    isPinned={pinned.includes(column.name)}
                                    isSticky={sticking.includes(column.name)}
                                    isLastPin={sticking.at(-1) === column.name}
                                    isMenuOpen={openMenu === column.name}
                                    onMenu={(header) => onMenu(column.name, header)}
                                    onMenuClose={onMenuClose}
                                    onMove={(direction) => onStep(column.name, direction)}
                                    onDrop={(before) => columns.move(column.name, before === null ? null : (shown[before]?.name ?? null))}
                                    onResizing={(width) => setResizing({ name: column.name, width })}
                                    onResize={(width) => {
                                        setResizing(null);
                                        columns.resize(column.name, width);
                                    }}
                                />
                            ))}
                            <th scope="col" className={cn(headLook, 'px-2 py-0')}>
                                <AddColumn table={table} types={attributeTypes} />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.data.map((row, index) => {
                            const heading = headingOf(rows, index);

                            return (
                                <Fragment key={row.id}>
                                    {heading !== undefined && <GroupHeading heading={heading} ids={rowsOf(rows, heading)} span={shown.length + 1} selection={isSelectable ? selection : undefined} />}
                                    <BodyRow
                                        row={row}
                                        form={opensInForm ? entity : undefined}
                                        columns={shown}
                                        styles={styles}
                                        pinned={sticking}
                                        icon={icon}
                                        shape={shape}
                                        palettes={rows.palettes}
                                        linksUrl={`${urls.list}/table`}
                                        position={(rows.page - 1) * state.perPage + index}
                                        isPreviewed={previewed?.id === row.id}
                                        onPreview={onPreview}
                                        isTicked={selection.has(row.id)}
                                        onTick={isSelectable ? selection.toggle : undefined}
                                    />
                                </Fragment>
                            );
                        })}
                    </tbody>
                </table>
                {pagination && (
                    <div className="sticky left-0" style={{ width: boxWidth || undefined }}>
                        {pagination}
                    </div>
                )}
            </div>
        </div>
    );
}

function GroupHeading({ heading, ids, span, selection }: { heading: string; ids: string[]; span: number; selection?: Selection }) {
    const t = useStrings();
    const ticked = ids.filter((id) => selection?.has(id)).length;
    const isTicked = ticked === ids.length;

    return (
        <tr className="bg-(--surface-table-head-bg)">
            {selection && (
                <td className={cn(cellLook, 'pr-3 pl-4 lg:pl-6')}>
                    <Checkbox checked={isTicked} indeterminate={ticked > 0 && !isTicked} aria-label={t('ui.select_group', { title: heading })} onCheckedChange={() => selection.toggleAll(ids, !isTicked)} />
                </td>
            )}
            <th scope="rowgroup" colSpan={span} className={cn(cellLook, 'text-left')}>
                <span className="sticky left-0 inline-block px-3 py-2 text-sm font-medium">{heading}</span>
            </th>
        </tr>
    );
}
