import { cn } from 'cn';
import { ArrowRight, ChevronDown, CircleDashed, ExternalLink } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { recordChipIcon, useChat, type Action, type ActionGroup, type Field, type Item, type ReceiptLine } from '../../lib/chat';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { AttributeGlyph, Markup, RecordChip, RecordGlyph, WebLinks } from './parts';

// What came of the steps the reader has decided. A step still waiting shows as a quiet line, its decision is below.
export function Receipt({ group }: { group: ActionGroup }) {
    const chat = useChat();
    const head = chat.receiptHead(group);
    const waiting = chat.waitingNote(group);

    return (
        <div data-proposal-receipt="" data-proposal-settled={chat.receiptSettled(group) ? '' : undefined} className="space-y-0.5">
            {head && (
                <div className="flex min-w-0 items-center gap-2">
                    <p data-proposal-receipt-head="" className="chat-caption">
                        {head}
                    </p>
                    {chat.canProposeAgain(group) && <ProposeAgain group={group} />}
                </div>
            )}
            {group.actions.map((action) => (
                <div key={action.pending_action_id}>
                    <Step action={action} group={group} />
                </div>
            ))}
            {waiting && (
                <p data-proposal-waiting-note="" className="chat-caption pt-0.5">
                    {waiting}
                </p>
            )}
        </div>
    );
}

function ProposeAgain({ group, className }: { group: ActionGroup; className?: string }) {
    const chat = useChat();

    return (
        <button
            type="button"
            data-propose-again=""
            className={cn('pointer-events-auto relative -my-1.5 inline-flex h-chat-button shrink-0 items-center px-1 text-xs chat-link text-primary-600 dark:text-primary-400', className)}
            onClick={() => chat.proposeAgain(group)}
        >
            {chat.proposalTexts.proposeAgain}
        </button>
    );
}

function Step({ action, group }: { action: Action; group: ActionGroup }) {
    const chat = useChat();
    const t = useStrings();

    return (
        <>
            {action.status === 'pending' && (chat.hasItemResults(action) ? <BatchProgress action={action} /> : <WaitingStep action={action} />)}
            {chat.receiptLines(action, group).map((line) => (
                <Line key={line.key} line={line} action={action} group={group} />
            ))}
            {action.cancelled_by && !chat.receiptSettled(group) && (
                <p className="px-2 ps-8 pb-1 text-[length:var(--text-micro)] text-gray-500 dark:text-gray-400">{t('receipt.cancelled_with')}</p>
            )}
        </>
    );
}

function BatchProgress({ action }: { action: Action }) {
    const chat = useChat();
    const t = useStrings();
    const items = action.display?.items ?? [];

    return (
        <div className="px-2 py-1.5">
            <div className="space-y-1.5">
                {items.map((item, index) => {
                    const result = chat.itemResult(action, index);

                    return (
                        result && (
                            <div key={index} className="flex items-center gap-2 text-xs">
                                <span className="text-gray-600 dark:text-gray-300">{item.summary}</span>
                                <span className="inline-flex items-center gap-1.5 font-medium text-gray-500 dark:text-gray-400">
                                    <Markup html={chat.outcomeIcon(result.status === 'approved' ? 'applied' : result.outcome)} aria-hidden="true" className="inline-flex shrink-0 [&>svg]:size-3.5" />
                                    <span>{result.status === 'approved' ? chat.itemVerb(action) : chat.outcomeLabel(result.outcome)}</span>
                                </span>
                                {result.record?.url && (
                                    <a
                                        href={result.record.url}
                                        className="inline-flex items-center gap-1 font-medium text-primary-600 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-primary-400"
                                    >
                                        <span>{result.record.label ? t('receipt.view_record', { label: result.record.label }) : t('receipt.view')}</span>
                                        <ExternalLink className="size-3" aria-hidden="true" />
                                    </a>
                                )}
                            </div>
                        )
                    );
                })}
            </div>
            <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">{t('receipt.progress', { resolved: Object.keys(action.itemResults ?? {}).length, total: items.length })}</p>
        </div>
    );
}

function WaitingStep({ action }: { action: Action }) {
    const chat = useChat();
    const t = useStrings();
    const type = chat.recordType(action);
    const label = chat.proposalRecordLabel(action);

    return (
        <div data-proposal-waiting="" className="chat-line text-gray-500 dark:text-gray-400">
            <span className="flex min-w-0 items-center gap-1.5">
                <CircleDashed className="size-4 shrink-0 text-gray-300 dark:text-gray-600" aria-hidden="true" />
                {recordChipIcon(type) && label ? (
                    <RecordChip type={type} label={label} data-proposal-record-chip="" className="-my-px min-w-0 opacity-75">
                        <RecordGlyph type={type} className="size-3" />
                    </RecordChip>
                ) : (
                    <span className="min-w-0 truncate">{action.display?.summary ?? t(`receipt.operations.${action.operation}`)}</span>
                )}
            </span>
        </div>
    );
}

function Line({ line, action, group }: { line: ReceiptLine; action: Action; group: ActionGroup }) {
    const chat = useChat();
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const when = chat.lineWhen(group, action);
    const spoken = [line.verb, line.chip?.label ?? line.label, line.meta].filter(Boolean).join(' ');

    return (
        <Collapsible open={isOpen} onOpenChange={setIsOpen} data-proposal-line="" data-outcome={line.outcome}>
            <div className={cn('group relative chat-line transition-colors', line.expandable && 'hover:bg-(--surface-row-hover-bg)', line.muted ? 'text-gray-500 dark:text-gray-400' : 'text-gray-700 dark:text-gray-300')}>
                {line.expandable && <CollapsibleTrigger data-proposal-row="" aria-label={t(isOpen ? 'receipt.hide' : 'receipt.show', { line: spoken })} className="chat-line-trigger" />}
                <span className="pointer-events-none relative flex min-w-0 items-center gap-1.5 max-sm:flex-wrap max-sm:gap-y-0.5">
                    <span className="flex min-w-0 items-center gap-1.5 sm:contents">
                        <Markup html={chat.outcomeIcon(line.outcome)} aria-hidden="true" className="shrink-0" />
                        {line.verb && (
                            <span data-proposal-verb="" className="shrink-0 whitespace-nowrap">
                                {line.verb}
                            </span>
                        )}
                        {line.chip && (
                            <RecordChip
                                type={line.chip.type}
                                label={line.chip.label}
                                href={line.chip.url}
                                title={line.chip.url ? t('receipt.view_record', { label: line.chip.label }) : undefined}
                                data-proposal-record-chip=""
                                data-proposal-record-link={line.chip.url ? '' : undefined}
                                className={line.chip.url ? 'pointer-events-auto -my-px min-w-0' : '-my-px min-w-0 opacity-75'}
                            >
                                <RecordGlyph type={line.chip.type} className="size-3" />
                            </RecordChip>
                        )}
                        {!line.chip && line.label && (
                            <span data-proposal-label="" className={line.fixed ? 'shrink-0 whitespace-nowrap' : 'min-w-0 truncate'}>
                                {line.label}
                            </span>
                        )}
                        {line.expandable && (
                            <span
                                aria-hidden="true"
                                data-proposal-toggle-icon=""
                                className={cn(
                                    'inline-flex size-5 shrink-0 items-center justify-center rounded-chat-control transition-colors group-hover:bg-(--surface-control-hover-bg) sm:order-1',
                                    isOpen ? 'text-gray-600 dark:text-gray-300' : 'text-gray-400 group-hover:text-gray-600 dark:group-hover:text-gray-300',
                                )}
                            >
                                <ChevronDown className={cn('size-3.5 transition-transform duration-200', isOpen && 'rotate-180')} />
                            </span>
                        )}
                        {group.actions.length === 1 && chat.canProposeAgain(group) && <ProposeAgain group={group} className="sm:order-2" />}
                    </span>
                    {(line.meta || when) && (
                        <span className="flex min-w-0 shrink-[4] items-center gap-1.5 text-gray-500 max-sm:w-full max-sm:ps-[1.375rem] sm:contents dark:text-gray-400">
                            {line.meta && (
                                <>
                                    <span data-proposal-meta="" className="min-w-0 truncate max-sm:hidden sm:before:me-1.5 sm:before:content-['·']">
                                        {line.meta}
                                    </span>
                                    <span className="min-w-0 truncate sm:hidden">{line.metaCompact ?? line.meta}</span>
                                </>
                            )}
                            {when && (
                                <span data-proposal-when-inline="" className="flex shrink-0 items-center gap-1.5 text-xs whitespace-nowrap text-gray-500 sm:hidden dark:text-gray-400">
                                    {line.meta && <span aria-hidden="true">·</span>}
                                    <span>{when}</span>
                                </span>
                            )}
                        </span>
                    )}
                </span>
                {when && (
                    <span data-proposal-when="" className="pointer-events-none relative ms-auto hidden shrink-0 ps-3 text-xs whitespace-nowrap text-gray-500 sm:inline dark:text-gray-400">
                        {when}
                    </span>
                )}
            </div>
            {line.expandable && (
                <CollapsibleContent
                    data-proposal-details=""
                    className="h-(--collapsible-panel-height) overflow-hidden ps-[1.375rem] pe-2 transition-[height] duration-200 data-ending-style:h-0 data-starting-style:h-0"
                >
                    <div className="pb-1.5">
                        <Details action={action} />
                    </div>
                </CollapsibleContent>
            )}
        </Collapsible>
    );
}

function Details({ action }: { action: Action }) {
    const chat = useChat();
    const items = chat.batchItems(action);
    const shared = chat.shownSharedFields(action);

    if (items.length === 0) {
        return <Values action={action} fields={chat.detailFields(action.display?.fields, action)} excluded={action.excluded} />;
    }

    return (
        <div className="space-y-1.5">
            {shared.length > 0 && (
                <div data-proposal-shared-values="" className="border-b border-(--border-subtle) pb-1.5">
                    <Values action={action} fields={shared} />
                </div>
            )}
            {items.map((item, index) => (
                <BatchItem key={index} action={action} item={item} index={index} />
            ))}
            {chat.sharedRecordLinks(action).map((link) => (
                <div key={link.url} data-proposal-shared-link="" className="text-xs">
                    <a href={link.url} className="chat-link inline-flex items-center gap-1 text-primary-600 dark:text-primary-400">
                        <span>{link.label}</span>
                        <ExternalLink className="size-3" aria-hidden="true" />
                    </a>
                </div>
            ))}
        </div>
    );
}

function BatchItem({ action, item, index }: { action: Action; item: Item; index: number }) {
    const chat = useChat();
    const t = useStrings();
    const result = chat.itemResult(action, index);
    const isSkipped = chat.isSkipped(action, index);
    const name = chat.itemName(item, action);
    const url = chat.hasSharedRecordLink(action, index) ? null : result?.record?.url;
    const fields = chat.itemDetailFields(item, action);

    return (
        <div data-proposal-item="" data-left-out={isSkipped} className="flex min-w-0 flex-col gap-0.5">
            <div className="flex min-w-0 items-baseline gap-2 text-sm font-medium text-gray-900 dark:text-white">
                {url ? (
                    <a data-proposal-record-link="" href={url} title={t('receipt.view_record', { label: name })} className="min-w-0 truncate hover:underline">
                        {name}
                    </a>
                ) : (
                    <span className={cn('min-w-0 truncate', isSkipped && 'font-normal text-gray-500 dark:text-gray-400')}>{name}</span>
                )}
                {isSkipped && result && <span className="shrink-0 text-xs font-normal text-gray-600 dark:text-gray-300">{chat.outcomeLabel(result.outcome)}</span>}
            </div>
            {fields.length > 0 && (
                <div className={isSkipped ? 'opacity-60' : undefined}>
                    <Values isMuted action={action} item={item} fields={fields} excluded={result?.excluded} />
                </div>
            )}
        </div>
    );
}

type ValuesProps = { action: Action; fields: Field[]; excluded?: string[] | null; item?: Item; isMuted?: boolean };

// Drawn like the values of a card that waits for a decision, so both read the same.
function Values({ action, fields, excluded, item, isMuted = false }: ValuesProps) {
    const chat = useChat();
    const t = useStrings();
    const tone = isMuted ? 'text-gray-600 dark:text-gray-300' : 'text-gray-900 dark:text-white';
    const short = fields.filter((field) => !chat.isLongValue(field));

    return (
        <div>
            {short.length > 0 && (
                <div className="overflow-hidden">
                    <div className="-ms-4 flex flex-wrap items-baseline gap-y-0.5">
                        {short.map((field, index) => {
                            const isLeftOut = chat.isExcluded(excluded, field);
                            const hasLabel = chat.showsFieldLabel(field, action, item ?? null);

                            return (
                                <span
                                    key={index}
                                    data-proposal-field-row=""
                                    data-left-out={isLeftOut}
                                    title={hasLabel ? undefined : field.label}
                                    className="relative inline-flex max-w-full min-w-0 items-baseline gap-1.5 ps-4 before:absolute before:start-1.5 before:text-gray-300 before:content-['·'] dark:before:text-gray-600"
                                >
                                    {field.icon ? (
                                        <PathIcon d={field.icon} className="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" />
                                    ) : (
                                        <AttributeGlyph type={field.attribute_icon} className="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" />
                                    )}
                                    <span className={cn('shrink-0 text-xs text-gray-500 dark:text-gray-400', !hasLabel && 'sr-only')}>{field.label}</span>
                                    <span className={cn('flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-sm', tone, isLeftOut && 'opacity-60')}>
                                        <ShortValue action={action} field={field} />
                                    </span>
                                    {isLeftOut && <span className="shrink-0 text-xs text-gray-500 dark:text-gray-400">{t('receipt.left_out')}</span>}
                                </span>
                            );
                        })}
                    </div>
                </div>
            )}
            {fields.filter((field) => chat.isLongValue(field)).map((field, index) => {
                const isLeftOut = chat.isExcluded(excluded, field);
                const old = chat.oldValue(field, action);

                return (
                    <div key={index} data-proposal-field-row="" data-left-out={isLeftOut} className="mt-1 min-w-0">
                        <p className="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                            <AttributeGlyph type={field.attribute_icon} className="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" />
                            <span>{field.label}</span>
                            {isLeftOut && <span>{t('receipt.left_out')}</span>}
                        </p>
                        <span className={cn('flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5', isLeftOut && 'opacity-60')}>
                            {old && (
                                <>
                                    <span className="chat-value-old">{old}</span>
                                    <ArrowRight className="chat-value-arrow" aria-hidden="true" />
                                </>
                            )}
                            <LongText text={chat.fieldValues(field, action).join(', ')} className={tone} />
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

function ShortValue({ action, field }: { action: Action; field: Field }) {
    const chat = useChat();
    const old = chat.oldValue(field, action);
    const values = chat.fieldValues(field, action);

    return (
        <>
            {old && <span className={field.type === 'badges' ? 'chat-chip chat-chip-old' : 'chat-value-old'}>{old}</span>}
            {old && values.length > 0 && <ArrowRight className="chat-value-arrow" aria-hidden="true" />}
            {['badges', 'boolean'].includes(field.type ?? '') ? (
                <span className="flex flex-wrap gap-1">
                    {values.map((value, index) => (
                        <span key={index} className="chat-chip">
                            {value}
                        </span>
                    ))}
                </span>
            ) : field.type === 'link' ? (
                <WebLinks urls={values} />
            ) : (
                values.length > 0 && <span className="min-w-0 break-words">{values.join(', ')}</span>
            )}
        </>
    );
}

export function LongText({ text, className }: { text: string; className?: string }) {
    const t = useStrings();
    const box = useRef<HTMLSpanElement>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [isCut, setIsCut] = useState(false);

    useLayoutEffect(() => {
        const watch = new ResizeObserver(() => setIsCut(box.current!.scrollHeight > box.current!.clientHeight + 1));

        watch.observe(box.current!);

        return () => watch.disconnect();
    }, []);

    return (
        <span className="min-w-0">
            <span ref={box} className={cn('text-sm break-words whitespace-pre-wrap', !isOpen && 'line-clamp-2', className)}>
                {text}
            </span>
            {(isCut || isOpen) && (
                <button type="button" aria-expanded={isOpen} className="chat-link text-xs text-primary-600 dark:text-primary-400" onClick={() => setIsOpen(!isOpen)}>
                    {t(isOpen ? 'receipt.less' : 'receipt.more')}
                </button>
            )}
        </span>
    );
}
