import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState, type RefObject } from 'react';
import { cn } from 'cn';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import type { Variable } from './types';

export type PickerKeys = RefObject<(event: KeyboardEvent) => boolean>;
type Row = Variable & { isBranch?: boolean; isNested?: boolean };

const isBranch = ({ children = [] }: Variable) => children.length > 0;

const rowsFor = (variables: Variable[], branch: Variable | undefined, query: string): Row[] => {
    const needle = query.trim().toLowerCase();
    const matches = ({ label }: Variable) => label.toLowerCase().includes(needle);

    if (branch) {
        return [{ ...branch, children: [] }, ...(branch.children ?? []).map((child) => ({ ...child, isNested: true }))].filter(matches);
    }

    const found = variables.filter(matches).map((variable) => ({ ...variable, isBranch: isBranch(variable) }));
    const nested = needle ? variables.flatMap((variable) => (variable.children ?? []).filter(matches).map((child) => ({ ...child, label: `${variable.label} › ${child.label}` }))) : [];

    return [...found, ...nested];
};

type Props = { variables: Variable[]; query: string; keys: PickerKeys; onPick: (path: string) => void };

// The keys come from outside, because the caret stays in the prompt or in a search field.
export function VariablePicker({ variables, query, keys, onPick }: Props) {
    const t = useStrings();
    const [branchPath, setBranchPath] = useState<string | null>(null);
    const [marked, setMarked] = useState({ query, index: 0 });
    const branch = variables.find(({ path }) => path === branchPath);
    const rows = rowsFor(variables, branch, query);
    const active = marked.query === query ? Math.min(marked.index, rows.length - 1) : 0;
    const mark = (index: number) => setMarked({ query, index });

    const open = (path: string | null) => {
        setBranchPath(path);
        mark(0);
    };

    const choose = (row: Row) => (row.isBranch ? open(row.path) : onPick(row.path));

    keys.current = (event) => {
        const row = rows[active];
        const isBack = event.key === 'Escape' || (event.key === 'ArrowLeft' && query === '');

        if (branch && isBack) {
            open(null);
        } else if (event.key === 'ArrowDown' && row) {
            mark((active + 1) % rows.length);
        } else if (event.key === 'ArrowUp' && row) {
            mark((active - 1 + rows.length) % rows.length);
        } else if (row && (['Enter', 'Tab'].includes(event.key) || (event.key === 'ArrowRight' && row.isBranch && query === ''))) {
            choose(row);
        } else {
            return false;
        }

        return true;
    };

    return (
        <>
            {branch && (
                <button
                    type="button"
                    tabIndex={-1}
                    aria-label={t('autofill.variable.back')}
                    className="flex h-8 w-full items-center gap-1.5 rounded-md px-1.5 text-xs text-muted-foreground hover:bg-accent max-sm:h-11"
                    onMouseDown={(event) => {
                        event.preventDefault();
                        open(null);
                    }}
                >
                    <ChevronLeft className="size-4" />
                    {branch.label}
                </button>
            )}
            {rows.map((row, index) => (
                <button
                    key={row.path}
                    type="button"
                    role="option"
                    tabIndex={-1}
                    aria-selected={index === active}
                    data-variable={row.path}
                    className={cn('flex h-8 w-full items-center gap-2.5 rounded-md px-2 text-sm aria-selected:bg-accent max-sm:h-11 max-sm:text-base', row.isNested && 'pl-6')}
                    onMouseDown={(event) => {
                        event.preventDefault();
                        choose(row);
                    }}
                    onMouseMove={() => index !== active && mark(index)}
                >
                    <PathIcon d={row.icon} className="size-4 shrink-0 text-muted-foreground" />
                    <span className="flex-1 truncate text-left">{row.label}</span>
                    {row.isBranch && (
                        <>
                            <span className="text-xs text-muted-foreground tabular-nums">{row.children?.length}</span>
                            <ChevronRight className="size-4 text-muted-foreground" />
                        </>
                    )}
                </button>
            ))}
            {rows.length === 0 && <p className="px-2.5 py-3 text-center text-xs text-muted-foreground">{t('autofill.no_variables')}</p>}
        </>
    );
}
