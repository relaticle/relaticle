import { cn } from 'cn';
import { Archive, ChevronDown, Inbox as InboxIcon, Mail, MailOpen } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import type { Inbox, InboxAction, InboxNotification, InboxRequest } from '../../lib/inbox';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { PathIcon } from '../PathIcon';
import type { Tone } from '../ToneBadge';

export type Act = (run: () => Promise<unknown>, element: Element, selector: string) => Promise<void>;
type RowProps<Row> = { row: Row; inbox: Inbox; act: Act; onLeave: () => void };

const MAIN = '[data-inbox-main]';
const rowLook = 'flex w-full gap-3 px-4 py-3 text-left transition';
const pressable = 'cursor-pointer outline-none hover:bg-gray-50 focus-visible:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset dark:hover:bg-white/5 dark:focus-visible:bg-white/5';

const TONES: Record<Tone, string> = {
    primary: 'text-primary-600 dark:text-primary-400',
    success: 'text-success-600 dark:text-success-400',
    warning: 'text-warning-600 dark:text-warning-400',
    danger: 'text-danger-600 dark:text-danger-400',
    info: 'text-info-600 dark:text-info-400',
    gray: 'text-gray-500 dark:text-gray-400',
};

const dispatch = ({ event, data, to }: InboxAction) => {
    if (event && to) {
        window.Livewire?.dispatchTo(to, event, data);
    } else if (event) {
        window.Livewire?.dispatch(event, data);
    }
};

function Face({ image, children }: { image: string | null; children: ReactNode }) {
    return image ? <img src={image} alt="" className="size-8 shrink-0 rounded-full object-cover" /> : <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">{children}</span>;
}

export function NotificationRow({ row, inbox, act, onLeave }: RowProps<InboxNotification>) {
    const t = useStrings();
    const { main } = row;

    const markRead = () => {
        if (row.isUnread) {
            void inbox.mark(row.id, true).catch(() => {});
        }
    };

    const run = (action: InboxAction) => {
        markRead();
        onLeave();
        dispatch(action);
    };

    const content = (
        <>
            <Face image={row.image}>
                <PathIcon d={row.icon} className={cn('size-4', TONES[row.tone])} />
            </Face>
            <span className="min-w-0 flex-1 wrap-anywhere">
                {/* The server cleans the title and the body. */}
                <span className={cn('block text-sm text-gray-950 dark:text-white', row.isUnread ? 'font-semibold' : 'font-medium')} dangerouslySetInnerHTML={{ __html: row.title }} />
                {row.body && <span className="mt-0.5 line-clamp-2 text-sm wrap-anywhere text-gray-500 has-[br]:line-clamp-none dark:text-gray-400" dangerouslySetInnerHTML={{ __html: row.body }} />}
                <span className="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                    <time dateTime={row.at ?? undefined}>{row.age}</time>
                    {main && row.isHint && <span className="font-medium text-primary-600 dark:text-primary-400">{main.label}</span>}
                </span>
            </span>
            {row.isUnread && (
                <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary-600 dark:bg-primary-400">
                    <span className="sr-only">{t('inbox.row.unread')}</span>
                </span>
            )}
        </>
    );

    const face = () => {
        if (main?.url) {
            return (
                <a href={main.url} target={main.isNewTab ? '_blank' : undefined} rel={main.isNewTab ? 'noopener' : undefined} data-inbox-main="" className={cn(rowLook, pressable)} onClick={markRead}>
                    {content}
                </a>
            );
        }

        return main || row.isUnread ? (
            <button type="button" data-inbox-main="" className={cn(rowLook, pressable)} onClick={(event) => (main ? run(main) : void act(() => inbox.mark(row.id, true), event.currentTarget, MAIN))}>
                {content}
            </button>
        ) : (
            <div className={rowLook}>{content}</div>
        );
    };

    const markLabel = t(row.isUnread ? 'inbox.row.mark_read' : 'inbox.row.mark_unread');

    return (
        <li data-inbox-key={`notification-${row.id}`} className="group relative">
            {face()}
            {row.actions.length > 0 && (
                <div className="flex flex-wrap gap-3 pr-4 pb-3 pl-15">
                    {row.actions.map((action) =>
                        action.url ? (
                            <ButtonLink key={action.label} variant="link" href={action.url} target={action.isNewTab ? '_blank' : undefined} rel={action.isNewTab ? 'noopener' : undefined} className="h-auto px-0" onClick={action.marksRead ? markRead : undefined}>
                                {action.label}
                            </ButtonLink>
                        ) : (
                            <Button key={action.label} variant="link" className="h-auto px-0" onClick={() => run(action)}>
                                {action.label}
                            </Button>
                        ),
                    )}
                </div>
            )}
            {/* A finger cannot hover, so there the controls stand under the row instead of over its title. */}
            <div className="absolute top-2 right-3 flex gap-0.5 rounded-lg bg-white p-0.5 opacity-0 shadow-xs ring-1 ring-gray-950/10 transition group-focus-within:opacity-100 group-hover:opacity-100 dark:bg-gray-900 dark:ring-white/10 [@media(hover:none)]:static [@media(hover:none)]:mr-3 [@media(hover:none)]:mb-2 [@media(hover:none)]:ml-auto [@media(hover:none)]:w-max [@media(hover:none)]:opacity-100">
                <Button variant="ghost" size="icon-xs" aria-label={markLabel} title={markLabel} className={control} onClick={() => void inbox.mark(row.id, row.isUnread).catch(() => {})}>
                    {row.isUnread ? <MailOpen className="size-4" /> : <Mail className="size-4" />}
                </Button>
                <Button variant="ghost" size="icon-xs" aria-label={t('inbox.row.archive')} title={t('inbox.row.archive')} className={control} onClick={(event) => void act(() => inbox.archive(row.id), event.currentTarget, MAIN)}>
                    <Archive className="size-4" />
                </Button>
            </div>
        </li>
    );
}

const control = 'text-gray-500 max-lg:pointer-coarse:size-11 dark:text-gray-400';

export function RequestRow({ row, inbox, act, onLeave }: RowProps<InboxRequest>) {
    const t = useStrings();
    const [isExpanded, setIsExpanded] = useState(false);
    const [busy, setBusy] = useState(false);
    const { outcome, reviewEvent } = row;
    const details = `request-${row.id}`;

    const decide = async (approve: boolean, element: Element) => {
        setBusy(true);
        await act(() => inbox.decide(row, approve), element, MAIN);
        setBusy(false);
    };

    const review = () => {
        onLeave();
        window.Livewire?.dispatch(reviewEvent!, { requestId: row.id });
    };

    const content = (
        <>
            <Face image={row.image}>
                <InboxIcon className="size-4" />
            </Face>
            <span className="min-w-0 flex-1 text-sm wrap-anywhere">
                <span className="block font-medium text-gray-950 dark:text-white">{row.title}</span>
                {row.body && <span className={cn('mt-0.5 block text-gray-500 dark:text-gray-400', !isExpanded && 'truncate')}>{row.body}</span>}
                {outcome && (
                    <span className={cn('mt-1 flex items-center gap-1 text-xs font-medium', outcome.isGood ? 'text-success-700 dark:text-success-400' : 'text-gray-500 dark:text-gray-400')}>
                        <PathIcon d={outcome.icon} className="size-4" />
                        {outcome.label}
                    </span>
                )}
            </span>
        </>
    );

    if (outcome) {
        return (
            <li data-inbox-key={`request-${row.id}`}>
                <div className={rowLook}>{content}</div>
            </li>
        );
    }

    return (
        <li data-inbox-key={`request-${row.id}`}>
            <button type="button" data-inbox-main="" aria-controls={details} aria-expanded={isExpanded} className={cn(rowLook, pressable)} onClick={() => setIsExpanded(!isExpanded)}>
                {content}
                <ChevronDown className={cn('size-4 shrink-0 self-center text-gray-500 dark:text-gray-400', isExpanded && 'rotate-180')} />
            </button>
            {isExpanded && (
                <div id={details} className="pr-4 pb-3 pl-15">
                    {row.detail && <p className="text-xs wrap-anywhere whitespace-pre-line text-gray-500 dark:text-gray-400">{row.detail}</p>}
                    <p className="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                        <time dateTime={row.at}>{row.age}</time>
                        {row.expires && (
                            <>
                                <span aria-hidden="true">&middot;</span>
                                <span>{row.expires}</span>
                            </>
                        )}
                    </p>
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        {row.primary && (
                            <Button disabled={busy} focusableWhenDisabled onClick={(event) => (reviewEvent ? review() : void decide(true, event.currentTarget))}>
                                {row.primary}
                            </Button>
                        )}
                        <Button variant="outline" disabled={busy} focusableWhenDisabled onClick={(event) => void decide(false, event.currentTarget)}>
                            {t('inbox.requests.deny')}
                        </Button>
                    </div>
                </div>
            )}
        </li>
    );
}
