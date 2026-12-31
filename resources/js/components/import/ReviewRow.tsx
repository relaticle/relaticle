import { ArrowRight, Ban, Calendar, Hash, Pencil, SquarePen, Undo2, type LucideIcon } from 'lucide-react';
import { memo, useRef, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { useStrings } from '../../lib/strings';
import { ChoiceValue } from './ChoiceValue';
import { ListValue } from './ListValue';
import { Warning } from './parts';
import type { ReviewValue, SelectedColumn, ValueChange } from './types';

type Change = (change: ValueChange) => Promise<boolean>;
export type ValueProps = { row: ReviewValue; column: SelectedColumn; onSave: (value: string) => Promise<boolean> };

// One value of the file: what the file holds, and what it becomes in every row that holds it.
export const ReviewRow = memo(
    function ReviewRow({ row, column, onChange }: { row: ReviewValue; column: SelectedColumn; onChange: Change }) {
        const t = useStrings();
        const line = useRef<HTMLLIElement>(null);
        const { raw, isBlank, isSkipped } = row;
        const save = (value: string) => onChange({ change: 'correct', raw, value });

        // The button that was pressed is gone, so the one in its place takes the focus.
        const press = (change: 'undo' | 'skip' | 'restore') => async () => {
            await onChange({ change, raw });

            if (document.activeElement === document.body) {
                line.current?.querySelector<HTMLElement>('[data-value-tool]')?.focus({ preventScroll: true });
            }
        };

        const isUnreadDate = column.kind === 'date' && row.hint !== null;

        return (
            <li ref={line} data-slot="import-value" className="flex items-start border-b border-gray-100 px-3 py-2 last:border-b-0 max-sm:flex-col max-sm:items-stretch max-sm:gap-1.5 max-sm:px-4 max-sm:py-3 dark:border-gray-800">
                <div className="flex w-1/2 min-w-0 items-center gap-2 py-1 pr-2 tablet:min-h-11.5 max-sm:w-full max-sm:justify-between max-sm:p-0">
                    <span className={cn('truncate text-sm max-sm:text-gray-500 max-sm:dark:text-gray-400', isBlank ? 'text-gray-400 italic dark:text-gray-500' : 'text-gray-900 dark:text-white')} title={raw}>
                        {isBlank ? t('review.blank') : raw}
                    </span>
                    <span className="shrink-0 text-xs text-gray-400 max-sm:text-sm max-sm:text-gray-500 dark:text-gray-500 max-sm:dark:text-gray-400">{row.rows}</span>
                </div>
                <ArrowRight className="mx-1.5 my-2.5 size-3 shrink-0 text-gray-400 tablet:my-4.25 max-sm:hidden" />
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    {isSkipped ? (
                        <Box tools={<Tool icon={Undo2} label={t('review.restore')} onClick={press('restore')} />}>
                            <Ban className={markLook} />
                            <span className="px-2 py-1 text-sm text-gray-400 italic max-sm:text-base dark:text-gray-500">{t('review.skipped')}</span>
                        </Box>
                    ) : isBlank ? (
                        <span className="py-1 text-sm text-gray-400 italic tablet:py-3.25 dark:text-gray-500">{t('review.blank')}</span>
                    ) : (
                        <Box
                            tools={
                                <>
                                    {isUnreadDate && <Tool icon={SquarePen} label={t('review.fix')} onClick={() => line.current?.querySelector<HTMLInputElement>('input')?.showPicker()} />}
                                    {row.isCorrected && !isUnreadDate && <Tool icon={Undo2} label={t('review.undo')} onClick={press('undo')} />}
                                    <Tool icon={Ban} label={t('review.skip')} onClick={press('skip')} />
                                </>
                            }
                        >
                            <Value key={column.source} row={row} column={column} onSave={save} />
                        </Box>
                    )}
                    {row.error && <p className="text-xs/snug text-warning-700 max-sm:text-sm dark:text-warning-400">{row.error}</p>}
                </div>
            </li>
        );
    },
    (one, other) => one.column.source === other.column.source && one.column.format?.value === other.column.format?.value && JSON.stringify(one.row) === JSON.stringify(other.row),
);

const markLook = 'ml-2 size-4 shrink-0 text-gray-400';

function Box({ tools, children }: { tools: ReactNode; children: ReactNode }) {
    return (
        <div className="relative flex items-center rounded border border-gray-200 bg-white tablet:min-h-11.5 max-sm:min-h-12 max-sm:overflow-clip max-sm:rounded-lg dark:border-gray-700 dark:bg-gray-800">
            {children}
            <div className="ml-auto flex shrink-0 items-center divide-x divide-gray-200 self-stretch border-l border-gray-200 bg-gray-50 max-sm:bg-transparent dark:divide-gray-700 dark:border-gray-700 dark:bg-gray-900 max-sm:dark:bg-transparent">{tools}</div>
        </div>
    );
}

function Tool({ icon: Icon, label, onClick }: { icon: LucideIcon; label: string; onClick: () => void }) {
    return (
        <button
            type="button"
            data-value-tool=""
            aria-label={label}
            title={label}
            className="flex h-4 w-7 items-center justify-center text-gray-400 outline-none hover:text-gray-600 focus-visible:text-primary-600 focus-visible:ring-2 focus-visible:ring-ring tablet:size-11 max-sm:h-12 max-sm:w-12 dark:hover:text-gray-300 dark:focus-visible:text-primary-400"
            onClick={onClick}
        >
            <Icon className="size-4" />
        </button>
    );
}

function Value({ row, column, onSave }: ValueProps) {
    switch (column.kind) {
        case 'date':
            return <DateValue row={row} column={column} onSave={onSave} />;
        case 'choice':
            return <ChoiceValue row={row} column={column} onSave={onSave} />;
        case 'list':
            return <ListValue row={row} column={column} onSave={onSave} />;
        default:
            return <TextValue row={row} column={column} onSave={onSave} />;
    }
}

function TextValue({ row, column, onSave }: ValueProps) {
    const { value, setDraft, flush } = useDraft(row.text, onSave);
    const isNumber = column.kind === 'number';
    const Icon = isNumber ? Hash : Pencil;

    return (
        <>
            {row.hint ? <Warning text={row.hint} className="ml-2" /> : <Icon className={markLook} />}
            <input
                type="text"
                inputMode={isNumber ? 'decimal' : undefined}
                value={value}
                aria-label={row.raw}
                className="min-w-0 flex-1 border-0 bg-transparent px-2 py-1 text-sm text-gray-900 focus:ring-0 focus:outline-none tablet:min-h-11 max-sm:min-h-12 max-sm:text-base dark:text-white"
                onChange={(event) => setDraft(event.target.value)}
                onBlur={flush}
                onKeyDown={(event) => event.key === 'Enter' && flush()}
            />
        </>
    );
}

const FIRST_YEAR = '1000';

// The date picker of the browser lies over the date, which the page writes in the format of the file.
function DateValue({ row, column, onSave }: ValueProps) {
    const { value, setDraft, save, flush } = useDraft(row.picker, onSave);

    return (
        <>
            <input
                type={column.hasTime ? 'datetime-local' : 'date'}
                value={value}
                aria-label={row.raw}
                className="peer absolute inset-y-0 left-0 h-full w-[calc(100%-4rem)] cursor-pointer opacity-0 tablet:w-[calc(100%-5.75rem)] max-sm:w-[calc(100%-6.25rem)] [&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:inset-0 [&::-webkit-calendar-picker-indicator]:m-0 [&::-webkit-calendar-picker-indicator]:size-full [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:p-0"
                onChange={({ target }) => {
                    // A year that is typed digit by digit is a date from the start.
                    if (target.value === '' || target.value < FIRST_YEAR) {
                        setDraft(target.value);
                    } else {
                        save(target.value);
                    }
                }}
                onBlur={flush}
            />
            {row.hint ? <Warning text={row.hint} className="relative z-10 ml-2" /> : <Calendar className={markLook} />}
            <span className="pointer-events-none min-w-0 flex-1 truncate rounded px-2 py-1 text-sm text-gray-900 peer-focus-visible:ring-2 peer-focus-visible:ring-ring max-sm:text-base dark:text-white">{row.text}</span>
        </>
    );
}

// What the member changed, until the server took it or refused it.
export function useDraft<Value extends string | string[]>(saved: Value, onSave: (value: Value) => Promise<unknown>) {
    const [draft, setDraft] = useState<{ value: Value; isSent: boolean } | null>(null);

    const save = (value: Value) => {
        const sent = { value, isSent: true };

        setDraft(sent);
        void onSave(value).then(() => setDraft((current) => (current === sent ? null : current)));
    };

    return {
        value: draft ? draft.value : saved,
        setDraft: (value: Value) => setDraft({ value, isSent: false }),
        save,
        // Saves what was typed, unless it is what the server holds already.
        flush: () => {
            if (draft?.isSent === false) {
                if (String(draft.value) === String(saved)) {
                    setDraft(null);
                } else {
                    save(draft.value);
                }
            }
        },
    };
}
