import { cn } from 'cn';
import { ChevronDown, Globe, ListTodo, Lock, RefreshCw, TriangleAlert, TriangleExclamationPoint } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { useChat } from '../../lib/chat';
import { useProposalDock, type ProposalCard, type ProposalDock, type ProposedItem, type ProposedStep } from '../../lib/proposal';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Notice } from './parts';
import { FieldRow, KeepOrLeave, LineValues } from './ProposalValues';

const ARMED_AFTER = 700;
const UNDER_NAME = 'ms-[3.125rem] me-4';
const shortcut = /Mac|iP/.test(navigator.platform) ? '⌘⏎' : 'Ctrl+⏎';

// What the assistant wants to write. It stands where the message box was, so the member decides before typing again.
export function Proposal() {
    const chat = useChat();
    const t = useStrings();
    const dock = useProposalDock();
    const box = useRef<HTMLDivElement>(null);
    const isPending = chat.hasPendingProposal;

    useEffect(() => chat.syncActiveProposal());

    // The message box goes away while it holds the focus.
    useLayoutEffect(() => {
        if (isPending) {
            box.current?.focus({ preventScroll: true });
        }
    }, [isPending]);

    return (
        <div
            ref={box}
            role="group"
            tabIndex={-1}
            data-proposal-dock=""
            aria-label={isPending ? t('proposal.waiting') : undefined}
            className={cn(
                'mb-3 outline-none motion-safe:transition-[opacity,translate,display] motion-safe:transition-discrete',
                isPending
                    ? 'motion-safe:duration-(--duration-base) motion-safe:ease-(--ease-out-expo) motion-safe:starting:translate-y-2 motion-safe:starting:opacity-0'
                    : 'hidden motion-safe:translate-y-1 motion-safe:opacity-0 motion-safe:duration-(--duration-fast) motion-safe:ease-in',
            )}
        >
            <div className="flex max-h-[55vh] min-h-0 flex-col max-sm:max-h-[min(62dvh,calc(100dvh-var(--topbar-height)-var(--keyboard-height,0px)-3rem))]">
                {dock.card && <Card card={dock.card} dock={dock} />}
                {dock.hasFailed && !dock.card && (
                    <Notice tone="error" role="alert" className="items-center justify-between py-1 pe-1">
                        <span className="flex-1">{chat.client.settings.send.texts.networkError}</span>
                        <button type="button" className="chat-button" onClick={dock.retry}>
                            {t('message.retry')}
                        </button>
                    </Notice>
                )}
            </div>
        </div>
    );
}

function Card({ card, dock }: { card: ProposalCard; dock: ProposalDock }) {
    const t = useStrings();
    const first = card.steps[0];
    const problem = dock.errors.resolve && (
        <Notice tone="error" role="alert" className="mx-4 mb-3">
            <span>{dock.errors.resolve}</span>
        </Notice>
    );

    return (
        <div aria-busy={dock.running !== null} className="chat-block chat-block-elevated flex min-h-0 flex-col">
            {card.header && (
                <div className="chat-block-header">
                    <span className="chat-block-icon" aria-hidden="true">
                        <ListTodo />
                    </span>
                    <p className="chat-block-title flex-1 tabular-nums">{card.header.text}</p>
                    {card.header.ownApprovals > 0 && (
                        <span className="chat-block-meta inline-flex items-center gap-1 tabular-nums">
                            <Lock className="size-3 shrink-0" aria-hidden="true" />
                            <span>{`+${card.header.ownApprovals} · ${t('proposal.own')}`}</span>
                        </span>
                    )}
                </div>
            )}
            {card.webAccess && first ? (
                <WebAccess step={first} webAccess={card.webAccess} dock={dock} problem={problem} />
            ) : (
                <>
                    {/* A plan can be taller than the dock: its lines scroll, and the buttons stay in view. */}
                    <div className={cn('min-h-0 flex-1 overflow-y-auto overscroll-contain pb-2', card.isPlan && 'divide-y divide-(--border-subtle)')}>
                        {card.steps.map((step) => (step.ownLine ? <OwnLine key={step.id} step={step} line={step.ownLine} dock={dock} /> : <Step key={step.id} step={step} isPlan={card.isPlan} dock={dock} />))}
                    </div>
                    {problem}
                    <Footer key={`${card.waitsToArm}-${first?.id}`} card={card} dock={dock} />
                </>
            )}
        </div>
    );
}

function Footer({ card, dock }: { card: ProposalCard; dock: ProposalDock }) {
    const { primary, discard } = card;
    const [isArmed, setIsArmed] = useState(!card.waitsToArm);
    const isOff = !isArmed || dock.running !== null;

    useEffect(() => {
        const arming = setTimeout(() => setIsArmed(true), ARMED_AFTER);

        return () => clearTimeout(arming);
    }, []);

    return (
        <div className="chat-block-footer">
            <div className="ms-auto flex items-center gap-2">
                <button type="button" disabled={isOff || discard.isBlocked} title={discard.hint ?? undefined} className="chat-button motion-safe:active:scale-[0.98]" onClick={() => dock.act(discard.action)}>
                    {discard.label}
                </button>
                {primary && (
                    <button
                        type="button"
                        disabled={isOff || primary.isBlocked}
                        title={primary.hint ?? undefined}
                        data-proposal-shortcut={primary.hasShortcut ? '' : undefined}
                        className={cn('chat-button shadow-xs motion-safe:active:scale-[0.98]', primary.isDestructive ? 'chat-button-danger' : 'chat-button-primary')}
                        onClick={() => dock.act(primary.action)}
                    >
                        {dock.running === primary.action && <RefreshCw className="size-3 motion-safe:animate-spin" aria-hidden="true" />}
                        <span>{primary.label}</span>
                        {primary.hasShortcut && <kbd className="chat-kbd-on-primary">{shortcut}</kbd>}
                    </button>
                )}
            </div>
        </div>
    );
}

function WebAccess({ step, webAccess, dock, problem }: { step: ProposedStep; webAccess: NonNullable<ProposalCard['webAccess']>; dock: ProposalDock; problem: ReactNode }) {
    const t = useStrings();
    const isOff = dock.running !== null;
    const decide = (act: string) => () => dock.act(act, { step: step.id });

    return (
        <>
            <div data-web-access-dock="" className="px-4 pt-3 pb-2">
                <div className="flex items-start gap-2.5">
                    <span className="chat-block-icon mt-px" aria-hidden="true">
                        <Globe />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="text-sm leading-6 break-words text-gray-900 dark:text-white">
                            <span className="font-semibold">{t('proposal.search_web')}</span> <span data-web-access-query="">{step.summary}</span>
                        </p>
                        <p data-web-access-note="" className="mt-0.5 text-xs text-gray-600 dark:text-gray-300">
                            {webAccess.note}
                        </p>
                        {webAccess.reason && (
                            <p data-web-access-reason="" className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {webAccess.reason}
                            </p>
                        )}
                    </div>
                </div>
            </div>
            {problem}
            <div className="chat-block-footer justify-end">
                <button type="button" disabled={isOff} className="chat-button" onClick={decide('rejectStep')}>
                    {t('proposal.deny')}
                </button>
                <button type="button" disabled={isOff} className="chat-button chat-button-secondary" onClick={decide('approveAlways')}>
                    {t('proposal.always_allow')}
                </button>
                <button type="button" disabled={isOff} data-proposal-shortcut="" className="chat-button chat-button-primary shadow-xs" onClick={decide('approveStep')}>
                    {dock.running === 'approveStep' && <RefreshCw className="size-3 motion-safe:animate-spin" aria-hidden="true" />}
                    <span>{t('proposal.allow')}</span>
                    <kbd className="chat-kbd-on-primary">{shortcut}</kbd>
                </button>
            </div>
        </>
    );
}

// A step the member approves on its own, such as an email. Its own card comes once nothing else is left to approve.
function OwnLine({ step, line, dock }: { step: ProposedStep; line: NonNullable<ProposedStep['ownLine']>; dock: ProposalDock }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const details = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (isOpen) {
            details.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    }, [isOpen]);

    return (
        <div className="group/line bg-(--surface-subtle-bg)">
            <div className="relative flex items-start gap-2.5 px-4 py-2.5 transition-colors duration-150 hover:bg-(--surface-row-hover-bg)">
                <button type="button" aria-expanded={isOpen} aria-label={t('receipt.show', { line: `${line.verb} ${step.name}` })} className="chat-line-trigger" onClick={() => setIsOpen(!isOpen)} />
                {step.entityIcon && (
                    <span className="pointer-events-none relative mt-px chat-block-icon" aria-hidden="true">
                        <PathIcon d={step.entityIcon} />
                    </span>
                )}
                <span className="pointer-events-none relative min-w-0 flex-1">
                    <span className="block text-sm leading-6 break-words sm:truncate">
                        <span className="text-gray-500 dark:text-gray-400">{line.verb}</span> <span className="font-semibold text-gray-900 dark:text-white">{step.name}</span>
                    </span>
                    <span className="flex flex-wrap items-center gap-x-1 text-xs leading-5 text-gray-500 dark:text-gray-400">
                        {line.recipient && (
                            <>
                                <span className="truncate">{t('proposal.to', { recipient: line.recipient })}</span>
                                <span aria-hidden="true">·</span>
                            </>
                        )}
                        <Lock className="size-3 shrink-0" aria-hidden="true" />
                        <span>{t('proposal.own_next')}</span>
                    </span>
                </span>
                <span className="pointer-events-none relative -mt-1 flex size-8 shrink-0 items-center justify-center text-gray-400 dark:text-gray-500" aria-hidden="true">
                    <ChevronDown className={cn('size-3.5 transition-transform duration-150', isOpen && 'rotate-180')} />
                </span>
            </div>
            <div ref={details} hidden={!isOpen} className="mx-4 mb-3 divide-y divide-(--border-subtle) rounded-chat-control border border-(--border-subtle) bg-(--surface-block-bg) px-3 py-1">
                {line.rows.map((row, index) => (
                    <FieldRow key={index} row={row} dock={dock} stepId={step.id} isClamped={false} />
                ))}
            </div>
        </div>
    );
}

function Step({ step, isPlan, dock }: { step: ProposedStep; isPlan: boolean; dock: ProposalDock }) {
    const t = useStrings();
    const { isOut, taken } = step;
    const isChip = step.entityIcon !== null && step.name !== '';

    return (
        <div className="group/line">
            <div className="flex items-start gap-2.5 px-4 pt-3 pb-1.5">
                <span data-proposal-record-chip={isChip ? '' : undefined} data-record-type={isChip ? step.recordType : undefined} className="flex min-w-0 flex-1 items-start gap-2.5">
                    {step.entityIcon && (
                        <span className={cn('mt-px chat-block-icon', step.deletes && 'chat-block-icon-danger')} aria-hidden="true">
                            <PathIcon d={step.entityIcon} />
                        </span>
                    )}
                    <span className="min-w-0 flex-1">
                        <span className={cn('block text-sm leading-6 break-words sm:truncate', isOut && 'text-gray-400 line-through dark:text-gray-500')}>
                            {step.verb && <span className={isOut ? undefined : 'text-gray-500 dark:text-gray-400'}>{`${step.verb} `}</span>}
                            <span className={cn('font-semibold', !isOut && 'text-gray-900 dark:text-white')}>{step.name}</span>
                        </span>
                        {step.shared && !isOut && (
                            <span data-proposal-shared-values="" className="block pt-0.5">
                                <LineValues line={step.shared} dock={dock} stepId={step.id} />
                            </span>
                        )}
                    </span>
                </span>
                {step.needsOwnApproval && !isPlan && (
                    <span className="mt-1 inline-flex shrink-0 items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                        <Lock className="size-3" aria-hidden="true" />
                        {t('proposal.own')}
                    </span>
                )}
                {isPlan && !step.needsOwnApproval && !taken && (
                    <KeepOrLeave name={step.name} isLeftOut={step.isLeftOut} dock={dock} isOff={dock.openField !== null} className="-mt-1 pointer-coarse:-my-2.5" onToggle={() => dock.act('toggleLeftOut', { step: step.id })} />
                )}
            </div>
            {taken && (
                <p data-proposal-left-out-note="" className={cn('mb-3 chat-notice flex-wrap items-baseline gap-x-2 chat-notice-warning', UNDER_NAME)}>
                    <span>{taken.note}</span>
                    <button type="button" disabled={dock.running !== null} className="chat-link" onClick={() => dock.act('keepLeftOut', { steps: taken.steps })}>
                        {taken.keep}
                    </button>
                </p>
            )}
            {!isOut && (
                <>
                    {step.warnings.map((warning) => (
                        <p key={warning} data-proposal-warning="" className={cn('mb-2 flex items-start gap-1.5 text-xs leading-5 text-amber-700 dark:text-amber-400', UNDER_NAME)}>
                            <TriangleAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                            <span>{warning}</span>
                        </p>
                    ))}
                    <Warnings of={step} className={cn('mb-2', UNDER_NAME)} />
                    {step.isBatch ? (
                        <Batch step={step} dock={dock} />
                    ) : step.line ? (
                        <div className="ps-[3.125rem] pe-3 pb-2.5 text-sm">
                            <LineValues line={step.line} dock={dock} stepId={step.id} />
                        </div>
                    ) : (
                        step.rows.length > 0 && (
                            <div className="ps-[3.125rem] pe-2 pb-2">
                                {step.rows.map((row, index) => (
                                    <div key={row.code ?? index} data-proposal-field-row="">
                                        <FieldRow row={row} dock={dock} stepId={step.id} isClamped={!step.needsOwnApproval} />
                                    </div>
                                ))}
                            </div>
                        )
                    )}
                </>
            )}
        </div>
    );
}

function Batch({ step, dock }: { step: ProposedStep; dock: ProposalDock }) {
    return (
        <div className="ps-[3.125rem] pe-4 pb-2">
            {step.groups.map(({ title, items }) => (
                <div key={title}>
                    {title !== '' && (
                        <p data-proposal-batch-group="" className="pt-1.5 pb-0.5 text-xs font-medium text-gray-500 dark:text-gray-400">
                            {title} <span className="font-normal tabular-nums">{`· ${items.length}`}</span>
                        </p>
                    )}
                    <div className="divide-y divide-(--border-subtle)">
                        {items.map((item) => (
                            <BatchRow key={item.index} item={item} step={step} dock={dock} />
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}

function BatchRow({ item, step, dock }: { item: ProposedItem; step: ProposedStep; dock: ProposalDock }) {
    const t = useStrings();
    const { index, label, line, isLeftOut, linkedFrom } = item;
    const hasValues = line.pairs.length > 0 || line.long.length > 0 || line.editing !== null;

    return (
        <div className="group/row">
            <div className="flex min-h-8 items-start gap-x-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5 py-1.5">
                    <span data-proposal-batch-row="" className={cn('max-w-full min-w-0 text-sm font-medium break-words sm:truncate', isLeftOut ? 'text-gray-400 line-through dark:text-gray-500' : 'text-gray-900 dark:text-white')}>
                        {label}
                    </span>
                    {!isLeftOut && hasValues && (
                        <div className="max-w-full min-w-0 text-sm">
                            <LineValues line={line} dock={dock} stepId={step.id} index={index} />
                        </div>
                    )}
                </div>
                {linkedFrom !== null ? (
                    <span className="shrink-0 py-2 text-xs text-gray-500 dark:text-gray-400">{t('proposal.linked_from', { step: linkedFrom })}</span>
                ) : (
                    <KeepOrLeave name={label} isLeftOut={isLeftOut} dock={dock} isOff={dock.openField !== null} onToggle={() => dock.act('toggleLeftOutRow', { step: step.id, index })} />
                )}
            </div>
            {!isLeftOut && <Warnings of={item} className="my-1" />}
        </div>
    );
}

function Warnings({ of: { overwrite, repeat }, className }: { of: Pick<ProposedStep, 'overwrite' | 'repeat'>; className: string }) {
    const t = useStrings();

    return (
        <>
            {overwrite && (
                <p role="status" data-proposal-overwrite-notice="" className={cn('chat-notice leading-5 chat-notice-warning', className)}>
                    <TriangleExclamationPoint className="mt-0.5" aria-hidden="true" />
                    <span>{overwrite}</span>
                </p>
            )}
            {repeat && (
                <p role="status" data-proposal-repeat-notice="" className={cn('chat-notice leading-5 chat-notice-warning', className)}>
                    <TriangleExclamationPoint className="mt-0.5" aria-hidden="true" />
                    <span>
                        {`${repeat.text} `}
                        <a href={repeat.url} target="_blank" rel="noopener" className="font-medium underline underline-offset-2">
                            {t('proposal.open_it')}
                        </a>
                    </span>
                </p>
            )}
        </>
    );
}
