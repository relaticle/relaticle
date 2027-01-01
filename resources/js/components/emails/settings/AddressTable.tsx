import { cn } from 'cn';
import { Trash } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { ask } from '../../../lib/ask';
import { useStrings } from '../../../lib/strings';

const NONE = '—';

// `isEmpty` says that the row has nothing there, which a stacked row leaves out.
type Column<Row> = { label: string; cell: (row: Row) => ReactNode; isEmpty?: (row: Row) => boolean };

type Props<Row> = {
    label: string;
    heading: string;
    actions: string;
    rows: Row[];
    keyOf: (row: Row) => string;
    columns: Column<Row>[];
    isFixed?: (row: Row) => boolean;
    onDelete: (row: Row) => Promise<unknown>;
    empty?: string;
};

// Hidden addresses and domains. Without the width for a table every row is a small list of its values.
export function AddressTable<Row extends { address: string }>({ label, heading, actions, rows, keyOf, columns, isFixed, onDelete, empty }: Props<Row>) {
    const t = useStrings();

    const remove = (row: Row) => ask({ title: t('ui.delete'), body: `${row.address}\n${t('ui.are_you_sure')}`, submit: t('ui.confirm'), tone: 'danger', run: () => onDelete(row) });

    return (
        <div className="@container max-sm:-mx-4">
            <div className="overflow-hidden rounded-xl border border-gray-200 max-sm:rounded-none max-sm:border-x-0 dark:border-white/10">
                <table aria-label={label} className="w-full text-sm @max-2xl:block">
                    <thead className="bg-gray-50 @max-2xl:sr-only dark:bg-white/5">
                        <tr>
                            {[heading, ...columns.map((column) => column.label)].map((text) => (
                                <th key={text} scope="col" className="px-4 py-3 text-start font-medium text-gray-950 dark:text-white">
                                    {text}
                                </th>
                            ))}
                            <th scope="col">
                                <span className="sr-only">{actions}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200 @max-2xl:block @2xl:border-t @2xl:border-gray-200 dark:divide-white/10 dark:@2xl:border-white/10">
                        {rows.map((row) => (
                            <tr key={keyOf(row)} data-address={row.address} className={cn('relative @max-2xl:flex @max-2xl:flex-col @max-2xl:gap-2 @max-2xl:py-3', isFixed?.(row) && 'bg-gray-50/70 dark:bg-white/2')}>
                                <th scope="row" className="px-4 text-start font-medium wrap-anywhere text-gray-950 @max-2xl:pr-14 @max-2xl:text-base @2xl:py-3 dark:text-white">
                                    {row.address}
                                </th>
                                {columns.map(({ label: name, cell, isEmpty }) => (
                                    <td
                                        key={name}
                                        className={cn(
                                            'px-4 text-gray-600 @max-2xl:grid @max-2xl:min-h-6 @max-2xl:grid-cols-[9.25rem_minmax(0,1fr)] @max-2xl:items-center @max-2xl:gap-x-2 @2xl:py-3 dark:text-gray-300',
                                            isEmpty?.(row) && '@max-2xl:hidden',
                                        )}
                                    >
                                        <span aria-hidden="true" className="text-muted-foreground @2xl:hidden">
                                            {name}
                                        </span>
                                        {isEmpty?.(row) ? <span className="text-gray-400 dark:text-gray-500">{NONE}</span> : cell(row)}
                                    </td>
                                ))}
                                <td className="px-4 text-end @max-2xl:absolute @max-2xl:top-1 @max-2xl:right-0 @max-2xl:px-2 @2xl:py-2">
                                    {!isFixed?.(row) && (
                                        <Button variant="ghost" size="icon" tabIndex={0} aria-label={t('form.delete', { value: row.address })} title={t('ui.delete')} className="text-danger-600 max-sm:size-11 dark:text-danger-400" onClick={() => remove(row)}>
                                            <Trash className="size-5" />
                                        </Button>
                                    )}
                                </td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr className="@max-2xl:block">
                                <td colSpan={columns.length + 2} className="px-4 py-8 text-center text-muted-foreground @max-2xl:block">
                                    {empty}
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export const SubdomainTick = ({ address, label, isTicked, onTick }: { address: string; label: string; isTicked: boolean; onTick: (isTicked: boolean) => void }) => (
    <label className="inline-flex cursor-pointer items-center gap-2 max-sm:min-h-11">
        <Checkbox checked={isTicked} aria-label={`${label}: ${address}`} onCheckedChange={onTick} />
        <span className="text-xs text-muted-foreground max-sm:text-sm">{label}</span>
    </label>
);
