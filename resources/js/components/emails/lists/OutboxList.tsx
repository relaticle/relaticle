import { cn } from 'cn';
import { Clock, RefreshCw, X } from 'lucide-react';
import { lazy, Suspense, useState, type ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { ask } from '../../../lib/ask';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import { ToneBadge } from '../../ToneBadge';
import { ListTable, Subject } from './ListTable';
import { ListTools } from './ListTools';
import { NoRows } from './NoRows';
import type { OutboxRow } from './types';
import type { EmailLists } from './useEmailLists';

// The calendar in it is large, and few open it.
const loadDialog = async () => await import('./RescheduleDialog');
const RescheduleDialog = lazy(loadDialog);

export function OutboxList({ lists }: { lists: EmailLists }) {
    const t = useStrings();
    const [moving, setMoving] = useState<OutboxRow | null>(null);
    const { shown, list, page, firstStatus } = lists;
    const rows = list.data as OutboxRow[];
    const status = page.statuses.find(({ id }) => id === shown.status)?.label ?? '';
    // Something can still wait under another status, and then the outbox is not empty.
    const isEmpty = shown.status === firstStatus && page.tabs.find(({ name }) => name === 'outbox')?.count === '0';
    const move = async (row: OutboxRow) => {
        try {
            await loadDialog();
            setMoving(row);
        } catch {
            tellFailure();
        }
    };
    const actionsOf = (row: OutboxRow) => <Actions row={row} lists={lists} onMove={() => void move(row)} />;

    return (
        <>
            <ListTools lists={lists} />
            <ListTable<OutboxRow>
                lists={lists}
                label={t('emails.tabs.outbox')}
                nameOf={({ subject }) => subject}
                columns={[
                    { name: 'subject', label: t('template.fields.subject.label'), cell: ({ subject }) => <Subject>{subject}</Subject> },
                    { name: 'recipients', label: t('outbox.columns.recipients'), cell: ({ recipients }) => <span className="block max-w-96 truncate" title={recipients}>{recipients}</span> },
                    { name: 'status', label: t('outbox.filters.status'), cell: ({ status }) => <ToneBadge tone={status.tone}>{status.label}</ToneBadge> },
                    { name: 'scheduled_for', label: t('outbox.columns.scheduled_for'), cell: ({ scheduled }) => scheduled.text },
                    { name: 'priority', label: t('outbox.columns.type'), cell: ({ type }) => <ToneBadge tone={type.tone}>{type.label}</ToneBadge> },
                    ...(rows.some(({ error }) => error) ? [{ name: 'last_error', label: t('outbox.columns.last_error'), className: 'min-w-56 whitespace-normal', cell: ({ error }: OutboxRow) => error }] : []),
                ]}
                tools={actionsOf}
                phone={(row) => ({
                    lines: [row.recipients, row.status.label].filter(Boolean),
                    date: row.scheduled.phone,
                    below: (
                        <div className="-mt-1.5">
                            {row.error && <p className="pr-4 text-sm/5 text-destructive">{row.error}</p>}
                            {actionsOf(row)}
                        </div>
                    ),
                })}
                empty={
                    <NoRows
                        lists={lists}
                        icon={<Clock className="size-5" />}
                        heading={t(isEmpty ? 'emails.outbox.empty.heading' : 'emails.list_empty.all')}
                        text={isEmpty ? t('emails.outbox.empty.description') : t('outbox.filters.status_indicator', { status })}
                    />
                }
            />
            {moving && (
                <Suspense>
                    <RescheduleDialog row={moving} lists={lists} onClose={() => setMoving(null)} />
                </Suspense>
            )}
        </>
    );
}

function Actions({ row: { id, can }, lists, onMove }: { row: OutboxRow; lists: EmailLists; onMove: () => void }) {
    const t = useStrings();
    const [isRetrying, setIsRetrying] = useState(false);

    const askToCancel = () =>
        ask({
            title: t('outbox.cancel_confirmation.heading'),
            body: t('outbox.cancel_confirmation.description'),
            submit: t('outbox.cancel_confirmation.submit'),
            keep: t('outbox.cancel_confirmation.keep'),
            tone: 'danger',
            run: () => lists.change([id], 'outbox', { method: 'DELETE', body: { ids: [id] } }),
        });

    const retry = async () => {
        setIsRetrying(true);

        try {
            await lists.change([id], `outbox/${id}/retry`, { method: 'POST' });
        } catch {
            tellFailure();
        } finally {
            setIsRetrying(false);
        }
    };

    return (
        <div className="flex items-center gap-3 max-sm:-ml-1.5 max-sm:gap-2">
            {can.cancel && (
                <Action className="text-danger-600 dark:text-danger-400" onClick={askToCancel}>
                    <X />
                    {t('outbox.actions.cancel')}
                </Action>
            )}
            {can.reschedule && (
                <Action onClick={onMove}>
                    <Clock />
                    {t('outbox.actions.reschedule')}
                </Action>
            )}
            {can.retry && (
                <Action className="text-warning-700 dark:text-warning-400" disabled={isRetrying} focusableWhenDisabled onClick={() => void retry()}>
                    <RefreshCw className={isRetrying ? 'motion-safe:animate-spin' : undefined} />
                    {t('outbox.actions.retry')}
                </Action>
            )}
        </div>
    );
}

const Action = ({ className, ...props }: ComponentProps<typeof Button>) => <Button variant="link" className={cn('gap-1 px-0 max-sm:relative max-sm:z-1 max-sm:h-11 max-sm:px-1.5 max-lg:pointer-coarse:h-11', className as string)} {...props} />;
