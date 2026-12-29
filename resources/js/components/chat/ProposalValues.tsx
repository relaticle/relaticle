import { cn } from 'cn';
import { ArrowRight, SquarePen, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ProposalDock, ProposedLine, ProposedRow } from '../../lib/proposal';
import { useStrings } from '../../lib/strings';
import { FormControl } from '../form/Control';
import { PathIcon } from '../PathIcon';
import { WebLinks } from './parts';
import { LongText } from './Receipts';

const KEEP = 'chat-link inline-flex min-h-8 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400 pointer-coarse:min-h-11';

type KeepOrLeaveProps = { name: string; isLeftOut: boolean; dock: ProposalDock; isOff?: boolean; className?: string; iconClassName?: string; onToggle: () => void };

// Leaving a part out is a state of the card until the member approves.
export function KeepOrLeave({ name, isLeftOut, dock, isOff = false, className, iconClassName, onToggle }: KeepOrLeaveProps) {
    const t = useStrings();

    return (
        <button
            type="button"
            disabled={isOff || dock.running !== null}
            aria-label={t(isLeftOut ? 'proposal.keep_name' : 'proposal.leave_out', { name })}
            className={cn(isLeftOut ? KEEP : cn('chat-icon-button pointer-fine:size-8 [&>svg]:size-4', iconClassName), className)}
            onClick={onToggle}
        >
            {isLeftOut ? t('proposal.keep') : <X aria-hidden="true" />}
        </button>
    );
}

function EditButton({ row, className, onEdit }: { row: ProposedRow; className: string; onEdit: () => void }) {
    const t = useStrings();

    return (
        <button type="button" aria-label={t('proposal.edit', { field: row.label ?? '' })} className={cn('chat-icon-button', className)} onClick={onEdit}>
            <SquarePen aria-hidden="true" />
        </button>
    );
}

// The arrow and the new value wrap as one, so a change too wide for its row puts "-> new" under the old value.
function Value({ row, isMuted = false, isClamped = false }: { row: ProposedRow; isMuted?: boolean; isClamped?: boolean }) {
    const { before, text, values } = row;

    if (before === null && text === null && values.length === 0) {
        return null;
    }

    return (
        <span className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
            {before !== null && <span className={row.type === 'badges' ? 'chat-chip chat-chip-old' : 'chat-value-old'}>{before}</span>}
            <span className="flex max-w-full min-w-0 items-center gap-x-1.5">
                {before !== null && (text !== null || values.length > 0) && <ArrowRight className="chat-value-arrow" aria-hidden="true" />}
                <span className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                    <NewValue row={row} isClamped={isClamped} tone={isMuted ? 'text-gray-600 dark:text-gray-300' : 'text-gray-900 dark:text-white'} />
                </span>
            </span>
        </span>
    );
}

function NewValue({ row, isClamped, tone }: { row: ProposedRow; isClamped: boolean; tone: string }) {
    const t = useStrings();
    const { type, text, values } = row;

    if (values.length > 0) {
        if (type === 'link') {
            return <WebLinks urls={values} />;
        }

        return type === 'badges' ? (
            values.map((value, index) => (
                <span key={index} className="chat-chip">
                    {value}
                </span>
            ))
        ) : (
            <span className={cn('min-w-0 text-sm break-words', tone)}>{values.join(', ')}</span>
        );
    }

    if (text === null) {
        return null;
    }

    if (type === 'boolean') {
        return <span className="chat-chip">{text}</span>;
    }

    return (
        <>
            {row.icon && <PathIcon d={row.icon} className="size-4 shrink-0 text-gray-400 dark:text-gray-500" />}
            {row.isLong && isClamped ? (
                <LongText text={text} className={tone} />
            ) : (
                row.parts.map((part, index) =>
                    part.isNew ? (
                        <span key={index} data-proposal-ref="" className="chat-chip chat-chip-new">
                            <span className="truncate">{part.text}</span>
                            <span className="font-normal opacity-75" aria-hidden="true">
                                ·
                            </span>
                            <span className="font-normal opacity-80">{t('proposal.new')}</span>
                        </span>
                    ) : (
                        <span key={index} className={cn('min-w-0 text-sm break-words', tone, part.text.includes('\n') && 'whitespace-pre-wrap')}>
                            {part.text}
                        </span>
                    ),
                )
            )}
        </>
    );
}

const hoverOnly = 'focus-visible:opacity-100 pointer-fine:sm:opacity-0';

// One field of a card that holds a single record. The labels share a column, so the values line up.
export function FieldRow({ row, dock, stepId, isClamped = true }: { row: ProposedRow; dock: ProposalDock; stepId: string; isClamped?: boolean }) {
    const isLeftOut = row.isLeftOut === true;

    return (
        <div className="group/field chat-field">
            <span className={cn('chat-field-label', isLeftOut && 'line-through opacity-60')}>
                {row.glyph && <PathIcon d={row.glyph} data-attribute-icon="" className="chat-field-icon" />}
                {row.label}
            </span>
            {row.isOpen && dock.openField ? (
                <Editor dock={dock} />
            ) : (
                <>
                    <span className={cn('chat-field-main flex min-w-0 flex-1 items-start gap-1.5', isLeftOut && 'line-through opacity-60')}>
                        <span className="chat-field-value">
                            <Value row={row} isClamped={isClamped} />
                        </span>
                    </span>
                    {row.canEdit && (
                        <EditButton row={row} className={cn('pointer-fine:-ms-1.5 pointer-fine:size-8 pointer-fine:sm:group-hover/field:opacity-100 [&>svg]:size-3.5', hoverOnly)} onEdit={() => dock.act('editField', { code: row.code, step: stepId })} />
                    )}
                    {row.canLeaveOut && (
                        <KeepOrLeave name={row.label ?? ''} isLeftOut={isLeftOut} dock={dock} iconClassName={cn('pointer-fine:sm:group-hover/field:opacity-100', hoverOnly)} onToggle={() => dock.act('toggleField', { code: row.code })} />
                    )}
                </>
            )}
        </div>
    );
}

// The values of one line of a plan or a batch, as `label value` pairs. Long text gets a row of its own.
export function LineValues({ line, dock, stepId, index }: { line: ProposedLine; dock: ProposalDock; stepId: string; index?: number }) {
    const edit = (row: ProposedRow) => dock.act('editField', { code: row.code, step: stepId, index });

    return (
        <>
            {line.pairs.length > 0 && (
                // Each pair draws its separator before itself; the clip hides the one on a pair that starts a line.
                <div className="overflow-hidden">
                    <div className="-ms-4 flex flex-wrap items-baseline gap-y-1">
                        {line.pairs.map((row, position) => (
                            <span
                                key={position}
                                data-proposal-field-row=""
                                title={row.hidesLabel ? row.label : undefined}
                                className="group/pair relative inline-flex max-w-full min-w-0 items-baseline gap-1.5 ps-4 before:absolute before:start-1.5 before:text-gray-300 before:content-['·'] dark:before:text-gray-600"
                            >
                                {row.glyph && <PathIcon d={row.glyph} data-attribute-icon="" className="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" />}
                                <span className={cn('shrink-0 text-xs text-gray-500 dark:text-gray-400', row.hidesLabel && 'sr-only')}>{row.label}</span>
                                <Value isMuted row={row} />
                                {row.canEdit && (
                                    <EditButton
                                        row={row}
                                        className={cn(
                                            'size-5 self-center pointer-coarse:size-8 [&>svg]:size-3',
                                            // Over the field's icon: a button that takes room pushes the pair to the next line, away from the mouse.
                                            'pointer-fine:sm:absolute pointer-fine:sm:top-1/2 pointer-fine:sm:-translate-y-1/2 pointer-fine:sm:bg-(--surface-elevated-bg) pointer-fine:sm:group-hover/pair:opacity-100',
                                            row.glyph ? 'pointer-fine:sm:start-[0.8125rem]' : 'pointer-fine:sm:end-0',
                                            hoverOnly,
                                        )}
                                        onEdit={() => edit(row)}
                                    />
                                )}
                            </span>
                        ))}
                    </div>
                </div>
            )}
            {line.long.map((row, position) => (
                <div key={position} data-proposal-field-row="" className="group/pair mt-1 flex min-w-0 items-start gap-1.5">
                    <div className="min-w-0 flex-1">
                        <p className="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                            {row.glyph && <PathIcon d={row.glyph} data-attribute-icon="" className="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" />}
                            {row.label}
                        </p>
                        <Value isClamped isMuted row={row} />
                    </div>
                    {row.canEdit && <EditButton row={row} className={cn('pointer-fine:size-5 pointer-fine:sm:group-hover/pair:opacity-100 [&>svg]:size-3', hoverOnly)} onEdit={() => edit(row)} />}
                </div>
            ))}
            {line.editing && (
                <div data-proposal-field-row="" className="mt-1">
                    <FieldRow row={{ ...line.editing, isOpen: true }} dock={dock} stepId={stepId} />
                </div>
            )}
        </>
    );
}

function Editor({ dock }: { dock: ProposalDock }) {
    const t = useStrings();
    const { field, value: saved, countries } = dock.openField!;
    const [value, setValue] = useState(saved);
    const [uploads, setUploads] = useState(0);
    const form = useRef<HTMLFormElement>(null);
    const error = dock.errors.field;

    // The writing editor loads late and grows, and its Save button has to stay inside the card.
    useEffect(() => {
        const watch = new ResizeObserver(() => form.current?.scrollIntoView({ block: 'nearest' }));

        watch.observe(form.current!);
        form.current!.querySelector<HTMLElement>('input, button, textarea')?.focus({ preventScroll: true });

        return () => watch.disconnect();
    }, []);

    return (
        <form
            ref={form}
            className="chat-field-editor w-full min-w-0"
            onSubmit={(event) => {
                event.preventDefault();
                event.stopPropagation();

                // The pickers draw in a layer of their own, yet React passes their events up to this form.
                if (event.target === form.current) {
                    dock.act('saveField', { value });
                }
            }}
        >
            <FormControl
                isLabelHidden
                id={`proposal-${field.name.replace('.', '-')}`}
                field={field}
                value={value}
                errors={error ? { [field.name]: error } : {}}
                context={{ urls: { options: '', conflicts: '', images: dock.imagesUrl }, countries, onConfirm: () => {}, onUploading: (change) => setUploads((count) => count + change) }}
                onChange={setValue}
            />
            <div className="mt-2 flex items-center gap-1">
                <button type="submit" disabled={dock.running !== null || uploads > 0} className="chat-button chat-button-primary">
                    {t('proposal.save')}
                </button>
                <button type="button" className="chat-button" onClick={() => dock.act('cancelField')}>
                    {t('ui.cancel')}
                </button>
            </div>
        </form>
    );
}
