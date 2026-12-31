import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Section } from './Section';

export type TableColumn<Row> = { label: string; draw: (row: Row) => ReactNode };

type Props<Row> = {
    heading: string;
    description: string;
    toolbar?: ReactNode;
    columns: TableColumn<Row>[];
    rows: Row[];
    empty: { heading: string; text?: string };
    // What a phone says under the name of a row.
    lines: (row: Row) => string[];
    actions: (row: Row) => ReactNode;
};

const rule = 'border-gray-200 dark:border-white/10';
// Stays in sight where the table is wider than its card.
const endCell = 'sticky right-0 w-0 bg-white px-2 py-1 dark:bg-gray-900';
const endRule = 'before:absolute before:inset-y-0 before:left-0 before:w-px before:bg-gray-200 dark:before:bg-white/10';

// A short list inside the settings. All its rows are there from the start. On a phone a row is its name over a few lines.
export function SettingsTable<Row extends { id: string | number; name: string }>({ heading, description, toolbar, columns, rows, empty, lines, actions }: Props<Row>) {
    const t = useStrings();
    const isPhone = useIsPhone();

    return (
        <Section isRoomy heading={heading} description={description}>
            <div className="max-sm:-mx-4 sm:-m-6 sm:overflow-hidden sm:rounded-b-xl">
                {toolbar && <div className={`flex justify-end px-4 py-3 max-sm:border-t sm:px-6 ${rule}`}>{toolbar}</div>}
                {rows.length === 0 && <Empty {...empty} />}
                {rows.length > 0 && isPhone && (
                    <ul aria-label={heading} className={`border-t ${rule}`}>
                        {rows.map((row) => (
                            <li key={row.id} className={`ml-4 flex items-center gap-2 border-b py-2 pr-2 ${rule}`}>
                                <div className="min-w-0 flex-1 text-sm/5 text-gray-500 dark:text-gray-400">
                                    <p className="truncate text-base/6 font-medium text-gray-950 dark:text-white">{row.name}</p>
                                    {lines(row).map((line) => (
                                        <p key={line}>{line}</p>
                                    ))}
                                </div>
                                {actions(row)}
                            </li>
                        ))}
                    </ul>
                )}
                {rows.length > 0 && !isPhone && (
                    <Table aria-label={heading} className={toolbar ? `border-t ${rule}` : undefined}>
                        <TableHeader>
                            <TableRow className={`hover:bg-transparent ${rule}`}>
                                {columns.map(({ label }) => (
                                    <TableHead key={label} className="h-9 px-3 text-gray-700 first:pl-6 dark:text-gray-200">
                                        {label}
                                    </TableHead>
                                ))}
                                <TableHead className={endCell}>
                                    <span className="sr-only">{t('ui.actions')}</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row) => (
                                <TableRow key={row.id} className={`hover:bg-transparent ${rule}`}>
                                    {columns.map(({ label, draw }) => (
                                        <TableCell key={label} className={`h-10 px-3 py-1 text-gray-950 not-first:border-l first:pl-6 dark:text-white ${rule}`}>
                                            {draw(row)}
                                        </TableCell>
                                    ))}
                                    <TableCell className={`${endCell} ${endRule}`}>
                                        <div className="flex justify-end">{actions(row)}</div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>
        </Section>
    );
}

const Empty = ({ heading, text }: { heading: string; text?: string }) => (
    <div className={`flex flex-col items-center gap-1 border-t px-6 py-12 text-center ${rule}`}>
        <span className="mb-3 grid size-10 place-items-center rounded-full border border-gray-200 text-primary-600 dark:border-white/10 dark:text-primary-400">
            <X aria-hidden="true" className="size-4" />
        </span>
        <p className="text-base/6 font-semibold text-gray-950 dark:text-white">{heading}</p>
        {text && <p className="text-sm text-gray-500 dark:text-gray-400">{text}</p>}
    </div>
);
