import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

// A bordered list inside a section, such as the passkeys.
export function Entries({ empty, children }: { empty: string; children: ReactNode[] }) {
    return children.length > 0 ? (
        <ul className="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">{children}</ul>
    ) : (
        <p className="rounded-lg border border-gray-200 p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">{empty}</p>
    );
}

type Props = { before?: ReactNode; title: ReactNode; notes: (string | null | false)[]; children?: ReactNode };

export const Entry = ({ before, title, notes, children }: Props) => (
    <li className="flex items-center justify-between gap-4 p-4">
        <div className="flex min-w-0 items-center gap-3">
            {before}
            <div className="flex min-w-0 flex-col gap-1">
                <div className="flex items-center gap-2 text-sm/5 font-medium wrap-anywhere text-gray-900 dark:text-white">{title}</div>
                <p className="text-xs text-gray-500 dark:text-gray-400">
                    {notes
                        .filter((note) => note)
                        .map((note, index) => (
                            <span key={note || index}>
                                {index > 0 && <span className="mx-1 opacity-50"> · </span>}
                                {note}
                            </span>
                        ))}
                </p>
            </div>
        </div>
        <div className="flex shrink-0 items-center gap-3">{children}</div>
    </li>
);

type ActionProps = { label: string; name?: string; isDanger?: boolean; onClick: () => void };

export const EntryAction = ({ label, name, isDanger = false, onClick }: ActionProps) => (
    <Button variant="link" aria-label={name} className={`h-auto px-0 max-sm:h-11 ${isDanger ? 'text-danger-600 dark:text-danger-400' : ''}`} onClick={onClick}>
        {label}
    </Button>
);
