import { Dialog as DialogPrimitive } from '@base-ui/react/dialog';
import { ChevronDown, FileText, Forward, Key, Lock, Mail, Reply, ReplyAll, Share2, Sparkles, X, type LucideIcon } from 'lucide-react';
import { Suspense, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogOverlay, DialogPortal, DialogTitle } from '@/components/ui/dialog';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { Question } from '../../lib/ask';
import { REQUESTS_CHANGED, tellRequestsChanged, type ReplyMode } from '../../lib/emails';
import { request } from '../../lib/http';
import { part } from '../../lib/part';
import { useRelated } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { SheetBar } from '../SheetBar';
import { Face } from '../meetings/Faces';
import { QuestionDialog } from '../Questions';
import { Skeleton } from '../record/layout';
import { LoadFailed } from '../record/Message';
import { CategoryBadge } from './CategoryBadge';
import { EmailBody } from './EmailBody';
import { Files } from './Files';
import { SharingDialog } from './SharingDialog';
import { SummaryDialog } from './SummaryDialog';
import type { AccessRequest, Email } from './types';
import { useReplies } from './useReplies';

const MODES: { mode: ReplyMode; icon: LucideIcon }[] = [
    { mode: 'reply', icon: Reply },
    { mode: 'reply_all', icon: ReplyAll },
    { mode: 'forward', icon: Forward },
];

const row = 'shrink-0 border-b border-gray-100 py-3 dark:border-gray-800';
const iconButton = 'text-muted-foreground max-sm:size-11 max-sm:[&_svg]:size-5';

const InlineReply = part(() => import('../composer/InlineReply'));

// With `request` only that one is up for a decision, and the decision closes the email.
export function Reader({ url, id, request: reviewed, onClose }: { url: string; id: string; request?: string; onClose: () => void }) {
    const t = useStrings();
    const { answer: email, status, read } = useRelated<Email>(reviewed ? `${url}?request=${reviewed}` : url);
    const [question, setQuestion] = useState<Question | null>(null);
    const [shown, setShown] = useState<'sharing' | 'summary' | null>(null);
    const panel = useRef<HTMLDivElement>(null);
    const { state, reply } = useReplies(id, panel);
    const isLeaving = useRef(false);

    useWindowEvent(REQUESTS_CHANGED, read);

    // A reply that could not be saved keeps the email open.
    const leave = async () => {
        if (isLeaving.current) {
            return;
        }

        isLeaving.current = true;

        if (await state.save()) {
            onClose();
        }

        isLeaving.current = false;
    };

    const decide = async (asked: AccessRequest, decision: 'approved' | 'denied') => {
        showToast(await request<Toast>(`${url}/requests/${asked.id}`, { method: 'PUT', body: { decision } }));
        tellRequestsChanged();

        if (reviewed) {
            await leave();
        }
    };

    const close = (open: boolean, details: DialogPrimitive.Root.ChangeEventDetails) => {
        if (open) {
            return;
        }

        if (details.reason !== 'close-press' && details.event.defaultPrevented) {
            details.cancel();
            details.allowPropagation();

            return;
        }

        void leave();
    };

    const askToDeny = (asked: AccessRequest) =>
        setQuestion({ title: t('access_requests.deny.modal_heading'), body: asked.question, submit: t('access_requests.deny.modal_submit_label'), tone: 'danger', run: () => decide(asked, 'denied') });

    return (
        <Dialog open onOpenChange={close}>
            <DialogPortal>
                <DialogOverlay />
                <DialogPrimitive.Viewport className="ei-reader fixed inset-0 z-50 flex items-center justify-center p-6">
                    <DialogPrimitive.Popup
                        ref={panel}
                        initialFocus={panel}
                        data-slot="email-reader"
                        aria-busy={status === 'loading'}
                        className="fi-email-reader-panel relative flex h-[85vh] w-full max-w-5xl flex-col overflow-clip rounded-xl bg-white text-sm text-foreground shadow-2xl ring-1 ring-foreground/10 outline-none dark:bg-gray-900"
                    >
                        <div className="flex h-11 shrink-0 items-center justify-between gap-2 border-b pr-2 pl-4">
                            <DialogTitle className="flex items-center gap-2 text-sm">
                                <Mail className="size-4 text-muted-foreground" />
                                {t('emails.reader.heading')}
                            </DialogTitle>
                            <DialogClose render={<Button variant="ghost" size="icon-sm" tabIndex={0} aria-label={t('ui.close')} className={iconButton} />}>
                                <X />
                            </DialogClose>
                        </div>
                        <div className="ei-reader-scroll flex min-h-0 flex-1 flex-col overflow-y-auto wrap-anywhere">
                            {!email && <div className="p-6">{status === 'failed' ? <LoadFailed onRetry={read} /> : <Skeleton rows={6} />}</div>}
                            {email && (
                                <>
                                    <Requests email={email} onShare={(asked) => void decide(asked, 'approved').catch(tellFailure)} onDeny={askToDeny} />
                                    {email.isInternal && (
                                        <p className="flex shrink-0 items-center gap-2.5 border-b border-blue-100 bg-blue-50 px-6 py-2.5 font-medium text-blue-700 max-sm:px-4 dark:border-blue-900/40 dark:bg-blue-950/30 dark:text-blue-300">
                                            <Lock className="size-4 shrink-0" />
                                            {t('emails.reader.internal')}
                                        </p>
                                    )}
                                    <Subject email={email}>
                                        {email.canShare && <IconButton icon={Share2} label={t('record_emails.actions.manage_sharing.label')} onClick={() => setShown('sharing')} />}
                                        <IconButton icon={Sparkles} label={t('record_emails.actions.summarize_thread.label')} onClick={() => setShown('summary')} />
                                    </Subject>
                                    <div className={`${row} flex items-start gap-3 px-6 max-sm:px-4`}>
                                        <Face src={email.sender.image ?? ''} />
                                        <People email={email} />
                                        <div className="ei-reader-replies flex shrink-0 items-center gap-2">
                                            {MODES.map(({ mode, icon: Icon }) => {
                                                const label = t(`emails.reply_forward.modal_headings.${mode}`);

                                                return (
                                                    <Button key={mode} variant="ghost" size="icon-sm" tabIndex={0} aria-label={label} title={label} className="text-muted-foreground max-sm:[&_svg]:size-5" onClick={() => void reply(mode)}>
                                                        <Icon />
                                                        <span aria-hidden="true" className="min-w-0 truncate sm:hidden">
                                                            {label}
                                                        </span>
                                                    </Button>
                                                );
                                            })}
                                            {email.time && <time className="text-xs text-muted-foreground max-sm:mt-0.5 max-sm:max-w-24 max-sm:text-end sm:ml-2 sm:whitespace-nowrap">{email.time}</time>}
                                        </div>
                                    </div>
                                    <div data-email-scroll-region className="flex min-h-0 flex-1 flex-col overflow-y-auto motion-safe:scroll-smooth">
                                        <Files files={email.files} />
                                        <EmailBody html={email.html} text={email.text} />
                                        <Suspense>{state.email && <InlineReply key={state.email.draft.replyMode} state={state} email={state.email} />}</Suspense>
                                    </div>
                                </>
                            )}
                            {question && <QuestionDialog question={question} onClose={() => setQuestion(null)} />}
                            {shown === 'sharing' && <SharingDialog url={url} onClose={() => setShown(null)} />}
                            {shown === 'summary' && <SummaryDialog url={url} onClose={() => setShown(null)} />}
                        </div>
                    </DialogPrimitive.Popup>
                </DialogPrimitive.Viewport>
            </DialogPortal>
        </Dialog>
    );
}

function IconButton({ icon: Icon, label, onClick }: { icon: LucideIcon; label: string; onClick: () => void }) {
    return (
        <Button variant="ghost" size="icon-sm" tabIndex={0} aria-label={label} title={label} className={iconButton} onClick={onClick}>
            <Icon />
        </Button>
    );
}

function Requests({ email: { requests, sharingBlocked }, onShare, onDeny }: { email: Email; onShare: (asked: AccessRequest) => void; onDeny: (asked: AccessRequest) => void }) {
    const t = useStrings();

    if (!requests) {
        return null;
    }

    return (
        <section aria-label={requests.heading} className="shrink-0 border-b border-amber-200 bg-amber-50 px-6 py-3 text-amber-800 max-sm:px-4 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">
            {sharingBlocked && <p className="mb-2 font-medium text-amber-950 dark:text-amber-100">{sharingBlocked}</p>}
            {requests.items.length > 1 && (
                <p className="mb-2 flex items-center gap-2 text-xs font-semibold">
                    <Key className="size-4 shrink-0" />
                    {requests.heading}
                </p>
            )}
            <ul className="flex max-h-40 flex-col gap-3 overflow-y-auto">
                {requests.items.map((asked) => (
                    <li key={asked.id} className="flex items-center justify-between gap-2 max-sm:flex-col max-sm:items-stretch">
                        <div className="min-w-0">
                            <p className="font-semibold text-amber-950 dark:text-amber-100">{asked.name}</p>
                            <p className="text-xs">{asked.level}</p>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            {asked.canShare && !sharingBlocked && (
                                <Button tabIndex={0} aria-label={asked.shareWith} className="max-sm:h-11 max-sm:flex-1" onClick={() => onShare(asked)}>
                                    {asked.share}
                                </Button>
                            )}
                            <Button variant="outline" tabIndex={0} aria-label={asked.denyFrom} className="text-foreground max-sm:h-11 max-sm:flex-1" onClick={() => onDeny(asked)}>
                                {t('emails.pending_access.deny')}
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Subject({ email: { subject, category, snippet, isReply }, children }: { email: Email; children: ReactNode }) {
    const Kind = isReply ? Reply : FileText;

    return (
        <div className={`${row} px-6 max-sm:pr-1 max-sm:pl-4`}>
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1">
                    <h2 className="min-w-0 text-base/snug font-semibold">{subject}</h2>
                    {category && <CategoryBadge label={category} />}
                </div>
                <div className="flex shrink-0 items-center gap-2 max-sm:-mt-2 max-sm:gap-0">{children}</div>
            </div>
            {snippet && (
                <p className="mt-1.5 flex items-start gap-1.5 leading-snug text-muted-foreground max-sm:hidden">
                    <Kind className="mt-0.5 size-4 shrink-0" />
                    <span>{snippet}</span>
                </p>
            )}
        </div>
    );
}

function People({ email: { sender, to, people } }: { email: Email }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('emails.recipients.details');

    if (people.length === 0) {
        return <span className="min-w-0 flex-1 font-medium">{sender.name}</span>;
    }

    const arrow = <ChevronDown className={`size-3.5 shrink-0 transition-transform ${isOpen ? 'rotate-180' : ''}`} />;

    return (
        <div className="min-w-0 flex-1">
            <Popover open={isOpen} onOpenChange={setIsOpen}>
                <PopoverTrigger render={<button type="button" tabIndex={0} aria-label={label} className="block max-w-full rounded-md text-left outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11 tablet:min-h-11" />}>
                    <span className="flex items-center gap-1 font-medium">
                        {sender.name}
                        {to === null && arrow}
                    </span>
                    {to !== null && (
                        <span className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground">
                            <span className="truncate">{to}</span>
                            {arrow}
                        </span>
                    )}
                </PopoverTrigger>
                <PopoverContent align="start" aria-label={label} className="w-max max-w-xl gap-0 p-0">
                    <SheetBar title={label} onClose={() => setIsOpen(false)} />
                    <dl className="flex flex-col gap-1.5 px-3.5 py-2.5 max-sm:px-4 max-sm:py-4">
                        {people.map((group) => (
                            <div key={group.label} className="flex items-baseline gap-4">
                                <dt className="w-10 shrink-0 text-xs font-medium text-muted-foreground">{group.label}</dt>
                                <dd className="flex min-w-0 flex-col gap-1.5">
                                    {group.people.map(({ name, email }, index) => (
                                        <span key={index} className="wrap-anywhere">
                                            {name && <span className="mr-1.5 font-medium">{name}</span>}
                                            {email && <span className={`text-muted-foreground ${name ? 'max-sm:block' : ''}`}>{email}</span>}
                                        </span>
                                    ))}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </PopoverContent>
            </Popover>
        </div>
    );
}
