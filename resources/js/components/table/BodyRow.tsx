import { memo, type CSSProperties } from 'react';
import { useStrings } from '../../lib/strings';
import type { Previewed } from '../record/RecordPreview';
import { CellTools } from '../values/CellTools';
import { CellValue, holdsLinks } from './CellValue';
import { columnId } from './columns';
import { ColumnLabel } from './HeaderCell';
import type { Column, Palettes, Row } from './types';
import type { Selection } from './useSelection';

const PHONE_DATES = ['date', 'date_time', 'ago'];
const HIDDEN_ON_PHONES = ['creator.name', 'created_at'];

type Props = {
    row: Row;
    columns: Column[];
    styles: Record<string, CSSProperties>;
    pinned: string[];
    icon: string;
    palettes: Palettes;
    linksUrl: string;
    position: number;
    isPreviewed: boolean;
    onPreview: (previewed: Previewed) => void;
    isTicked: boolean;
    onTick?: Selection['toggle'];
};

export const BodyRow = memo(function BodyRow({ row, columns, styles, pinned, icon, palettes, linksUrl, position, isPreviewed, onPreview, isTicked, onTick }: Props) {
    const t = useStrings();

    return (
        <tr className={`fi-ta-row fi-clickable ${isTicked ? 'fi-selected' : ''} ${isPreviewed ? 'fi-record-previewing' : ''}`}>
            {onTick && (
                <td className="fi-ta-cell fi-ta-selection-cell">
                    <input
                        type="checkbox"
                        value={row.id}
                        checked={isTicked}
                        aria-label={t('ui.select_record', { key: row.id })}
                        className="fi-ta-record-checkbox fi-checkbox-input"
                        onChange={(event) => onTick(row.id, event.target.checked, (event.nativeEvent as MouseEvent).shiftKey)}
                    />
                </td>
            )}
            {columns.map((column) => {
                const id = columnId(column.name);
                const cell = row.cells[column.name] ?? {};
                const value = <CellValue cell={cell} column={column} icon={icon} palettes={palettes} linksUrl={`${linksUrl}/${row.id}/links/${column.attribute}`} onPreview={() => onPreview({ id: row.id, position })} />;

                return (
                    <td
                        key={column.name}
                        className={`fi-ta-cell fi-ta-cell-${id} ${HIDDEN_ON_PHONES.includes(column.name) ? 'sm:fi-visible' : ''}`}
                        data-resizable-width=""
                        data-resizable-column-id={id}
                        data-column-pinned={pinned.includes(column.name) ? '1' : '0'}
                        data-column-pinned-last={pinned.at(-1) === column.name || undefined}
                        data-column-title={column.kind === 'title' ? '1' : undefined}
                        data-column-trailing={PHONE_DATES.includes(column.kind) || column.kind === 'amount' ? '1' : undefined}
                        data-phone-date={cell.phone}
                        style={styles[column.name]}
                    >
                        <div className="fi-ta-cell-label">
                            <ColumnLabel column={column} />
                        </div>
                        <CellTools marks={cell.pending ? undefined : cell.marks}>
                            {holdsLinks(column) ? (
                                <div className="fi-ta-col">{value}</div>
                            ) : (
                                <a href={row.url} className="fi-ta-col">
                                    {value}
                                </a>
                            )}
                        </CellTools>
                    </td>
                );
            })}
            <td className="fi-ta-cell">
                <div className="fi-ta-actions">{row.deleted && <span className="fi-phone-deleted sm:hidden">{t('phone.deleted')}</span>}</div>
            </td>
        </tr>
    );
});
