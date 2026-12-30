import { Checkbox } from '@/components/ui/checkbox';
import { useStrings } from '../../lib/strings';
import { PhoneRow, rowTitleLook } from '../PhoneRow';
import { LoadingList } from '../record/listing';
import { RecordTile } from './RecordChip';
import { textOf, type Column, type Row } from './types';
import type { RecordTable } from './useRecordTable';
import type { Selection } from './useSelection';

const AT_THE_END: Column['kind'][] = ['date', 'date_time', 'ago', 'amount'];
const SAYS_LITTLE: Column['kind'][] = ['title', 'checkbox', 'color'];
const WIDE_SCREENS_ONLY = ['creator.name', 'created_at'];

// The table on a phone: the name over the first two fields the member chose, with the first date or amount at the end.
export function RecordList({ table, selection }: { table: RecordTable; selection: Selection }) {
    const t = useStrings();
    const { rows, icon, shape } = table.page;
    const fitting = table.shown.filter((column) => !WIDE_SCREENS_ONLY.includes(column.name));
    const title = table.shown.find((column) => column.kind === 'title')?.name ?? '';
    const end = fitting.find((column) => AT_THE_END.includes(column.kind));
    const lines = fitting.filter((column) => !AT_THE_END.includes(column.kind) && !SAYS_LITTLE.includes(column.kind)).slice(0, 2);

    if (!rows) {
        return table.isLoading ? <LoadingList rows={12} /> : null;
    }

    return (
        <ul aria-label={t('resource.plural_label')} className={`flex flex-col transition-opacity duration-150 ${table.busy ? 'opacity-50 delay-100' : ''}`}>
            {rows.data.map((row) => (
                <RecordRow
                    key={row.id}
                    row={row}
                    name={row.cells[title]?.text ?? ''}
                    image={row.cells[title]?.image}
                    icon={icon}
                    shape={shape}
                    lines={lines.flatMap((column) => textOf(row.cells[column.name]) ?? [])}
                    end={end && (row.cells[end.name]?.phone ?? row.cells[end.name]?.text)}
                    selection={selection}
                />
            ))}
        </ul>
    );
}

type RowProps = { row: Row; name: string; image?: string; icon: string; shape: string; lines: string[]; end?: string; selection: Selection };

function RecordRow({ row, name, image, icon, shape, lines, end, selection }: RowProps) {
    const t = useStrings();
    const isTicked = selection.has(row.id);
    const tick = () => selection.toggle(row.id, !isTicked, false);

    return (
        <PhoneRow
            lines={lines}
            className={isTicked ? 'bg-gray-50 inset-shadow-[2px_0_0_0_var(--color-primary-600)] dark:bg-white/5' : undefined}
            before={
                selection.isSelecting ? (
                    <Checkbox checked={isTicked} aria-label={t('ui.select_record', { key: name })} className="z-1 mr-4.5 ml-1 size-5.5 self-center" onCheckedChange={tick} />
                ) : (
                    <span className="mr-3 self-center">
                        <RecordTile image={image} icon={icon} shape={shape} size="row" />
                    </span>
                )
            }
            title={
                selection.isSelecting ? (
                    <button type="button" tabIndex={-1} className={rowTitleLook} onClick={tick}>
                        {name}
                    </button>
                ) : (
                    <a href={row.url} className={rowTitleLook}>
                        {name}
                    </a>
                )
            }
        >
            {row.deleted ? (
                <span className="mr-4 ml-3 shrink-0 rounded-md bg-danger-50 px-1.5 text-xs/5 font-medium text-danger-700 ring-1 ring-danger-600/10 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/20">{t('phone.deleted')}</span>
            ) : (
                <span className="shrink-0 pr-4 pl-3 text-sm text-muted-foreground tabular-nums">{end}</span>
            )}
        </PhoneRow>
    );
}
