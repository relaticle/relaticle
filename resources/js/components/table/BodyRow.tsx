import { memo, type CSSProperties } from 'react';
import { cn } from 'cn';
import { Checkbox } from '@/components/ui/checkbox';
import type { FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import type { Previewed } from '../record/RecordPreview';
import { CellTools } from '../values/CellTools';
import { CellValue, holdsLinks, isBlank } from './CellValue';
import { pinnedLook } from './HeaderCell';
import { RowLink } from './RowLink';
import type { Column, Palettes, Row } from './types';
import type { Selection } from './useSelection';

const rowLook = 'group/row transition-colors duration-75 hover:bg-gray-50 has-aria-expanded:bg-gray-50 data-lit:bg-gray-50 dark:hover:bg-white/5 dark:has-aria-expanded:bg-white/5 dark:data-lit:bg-white/5';

export const cellLook = 'border-b border-gray-200/60 p-0 dark:border-white/5';

export const selectionCellLook = 'h-10.25 tablet:h-11 pr-3 pl-4 lg:pl-6';

// Rows scroll under a pinned cell, so it draws the colors of its row without letting them through.
export const pinnedCellLook =
    'z-1 bg-background group-hover/row:bg-(--surface-table-head-bg) group-has-aria-expanded/row:bg-(--surface-table-head-bg) group-data-lit/row:bg-(--surface-table-head-bg)';

const valueCellLook = `${cellLook} overflow-hidden border-r dark:border-r-gray-800 data-dragged:bg-gray-100 data-dragged:*:invisible dark:data-dragged:bg-gray-800 group-data-reordering/table:transition-transform group-data-reordering/table:duration-150`;

type Props = {
    row: Row;
    form?: FormEntity;
    columns: Column[];
    styles: Record<string, CSSProperties>;
    pinned: string[];
    icon: string;
    shape: string | null;
    palettes: Palettes;
    linksUrl: string;
    position: number;
    isPreviewed: boolean;
    onPreview: (previewed: Previewed) => void;
    isTicked: boolean;
    onTick?: Selection['toggle'];
};

export const BodyRow = memo(function BodyRow({ row, form, columns, styles, pinned, icon, shape, palettes, linksUrl, position, isPreviewed, onPreview, isTicked, onTick }: Props) {
    const t = useStrings();

    return (
        <tr className={rowLook} data-lit={isTicked || isPreviewed || undefined} data-previewed={isPreviewed || undefined}>
            {onTick && (
                <td className={cn(cellLook, selectionCellLook, pinned.length > 0 && [pinnedLook, pinnedCellLook, 'left-0'], isTicked && 'inset-shadow-[2px_0_0_0_var(--color-primary-600)] dark:inset-shadow-[2px_0_0_0_var(--color-primary-500)]')}>
                    <Checkbox checked={isTicked} aria-label={t('ui.select_record', { key: row.id })} onCheckedChange={(ticked, { event }) => onTick(row.id, ticked, event instanceof MouseEvent && event.shiftKey)} />
                </td>
            )}
            {columns.map((column) => {
                const { [column.name]: cell = {} } = row.cells;
                const value = <CellValue cell={cell} column={column} icon={icon} shape={shape} palettes={palettes} linksUrl={`${linksUrl}/${row.id}/links/${column.attribute}`} onPreview={form ? undefined : () => onPreview({ id: row.id, position })} />;
                const isSourced = cell.marks !== undefined && 'data-enriched' in cell.marks;

                return (
                    <td
                        key={column.name}
                        data-column={column.name}
                        data-pinned-last={pinned.at(-1) === column.name || undefined}
                        className={cn(valueCellLook, isSourced && 'bg-linear-to-r from-(--enriched) to-(--enriched)', pinned.includes(column.name) && [pinnedLook, pinnedCellLook])}
                        style={styles[column.name]}
                    >
                        <CellTools marks={cell.pending ? undefined : cell.marks}>
                            {holdsLinks(column) ? (
                                <div>{value}</div>
                            ) : (
                                <RowLink row={row} form={form} tabIndex={column.kind === 'title' ? undefined : -1} aria-hidden={isBlank(column, cell) || undefined} className="block outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset">
                                    {value}
                                </RowLink>
                            )}
                        </CellTools>
                    </td>
                );
            })}
            <td className={cellLook} />
        </tr>
    );
});
