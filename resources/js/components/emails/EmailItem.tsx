import { Clock, FileText, Lock, Mail, Paperclip, Reply } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Face } from '../meetings/Faces';
import { CategoryBadge } from './CategoryBadge';
import type { AccessForm, EmailRow } from './types';

type Props = { email: EmailRow; onOpen: () => void; onAsk: () => void; onWithdraw: () => void };

const headingLook = 'block min-w-0 flex-1 truncate text-left text-sm/5 font-medium text-gray-800 max-sm:text-base/6 dark:text-gray-200';

export function EmailItem({ email, onOpen, onAsk, onWithdraw }: Props) {
    const { sender, subject, people, snippet, isReply, category, hasFiles, time, fullTime, canRead, ask } = email;
    const Kind = isReply ? Reply : FileText;
    const heading = (
        <>
            <span className="max-sm:hidden">{subject}</span>
            <span className="sm:hidden">{sender.name}</span>
            <span className="sr-only sm:hidden">: {subject}</span>
        </>
    );

    return (
        <li className="relative flex items-start gap-3 px-6 py-3 transition-colors hover:bg-gray-50 active:bg-gray-50 max-sm:px-4 dark:hover:bg-white/5 dark:active:bg-white/5">
            <Face src={sender.image ?? ''} />
            <div className="min-w-0 flex-1">
                <div className="flex items-center justify-between gap-3">
                    {canRead ? (
                        <button type="button" tabIndex={0} className={`${headingLook} cursor-pointer outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset`} onClick={onOpen}>
                            {heading}
                        </button>
                    ) : (
                        <span className={headingLook}>{heading}</span>
                    )}
                    <div className="flex shrink-0 items-center gap-2 text-xs text-muted-foreground max-sm:text-sm">
                        <Via email={email} />
                        <span className="flex items-center gap-1.5 whitespace-nowrap">
                            {hasFiles && <Paperclip className="size-3.5" />}
                            <time title={fullTime ?? undefined} className="tabular-nums">
                                {time}
                            </time>
                        </span>
                    </div>
                </div>
                <p className="mt-0.5 truncate text-xs text-muted-foreground max-sm:mt-0 max-sm:text-sm/5 max-sm:text-foreground">
                    <span className="max-sm:hidden">{people}</span>
                    <span aria-hidden="true" className="sm:hidden">
                        {subject}
                    </span>
                </p>
                {(snippet || category) && (
                    <div className="mt-0.5 flex items-center justify-between gap-3">
                        {snippet && (
                            <p className="flex min-w-0 items-center gap-1 text-xs/5 text-muted-foreground max-sm:text-sm/5">
                                <Kind className="size-3.5 shrink-0" />
                                <span className="truncate">{snippet}</span>
                            </p>
                        )}
                        {category && <CategoryBadge label={category} className="ml-auto" />}
                    </div>
                )}
                {ask && <Access form={ask} onAsk={onAsk} onWithdraw={onWithdraw} />}
            </div>
        </li>
    );
}

function Via({ email: { via, mailboxes } }: Pick<Props, 'email'>) {
    const t = useStrings();

    if (via === null) {
        return null;
    }

    if (mailboxes.length === 0) {
        return (
            <span title={via} className="flex min-w-0 items-center gap-1 max-sm:hidden">
                <Mail className="size-3.5 shrink-0" />
                <span className="max-w-28 truncate">{via}</span>
            </span>
        );
    }

    return (
        <Popover>
            <PopoverTrigger openOnHover delay={150} render={<button type="button" tabIndex={0} className="z-1 flex items-center gap-1 rounded-sm whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:hidden" />}>
                <Mail className="size-3.5 shrink-0" />
                {via}
            </PopoverTrigger>
            <PopoverContent align="end" aria-label={t('emails.list_row.access_granted_via')} className="w-64 gap-2">
                <p className="text-xs font-medium text-muted-foreground">{t('emails.list_row.access_granted_via')}</p>
                <ul className="flex flex-col gap-2">
                    {mailboxes.map(({ name, mailbox_email }) => (
                        <li key={mailbox_email} className="flex items-center gap-2">
                            <span aria-hidden="true" className="flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-[10px] font-semibold uppercase">
                                {Array.from(name)[0]}
                            </span>
                            <span className="min-w-0">
                                <span className="block truncate text-xs font-medium">{name}</span>
                                <span className="block truncate text-[11px] text-muted-foreground">{mailbox_email}</span>
                            </span>
                        </li>
                    ))}
                </ul>
            </PopoverContent>
        </Popover>
    );
}

function Access({ form: { owner, request }, onAsk, onWithdraw }: { form: AccessForm; onAsk: () => void; onWithdraw: () => void }) {
    const t = useStrings();

    if (!request) {
        return (
            <Button variant="outline" size="xs" tabIndex={0} className="mt-1 h-auto min-h-6 max-w-full text-left whitespace-normal text-muted-foreground max-sm:min-h-11 max-sm:text-sm" onClick={onAsk}>
                <Lock />
                <span className="wrap-anywhere">{t('emails.list_row.request_access', { name: owner })}</span>
            </Button>
        );
    }

    return (
        <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground max-sm:text-sm">
            <span className="inline-flex items-center gap-1 font-medium">
                <Clock className="size-3.5 shrink-0" />
                {t('emails.list_row.requested_level', { level: request.level })}
            </span>
            <span className="wrap-anywhere">{t('record_emails.actions.request_access.waiting', { name: owner })}</span>
            <Button variant="link" size="xs" tabIndex={0} className="px-0 max-sm:min-h-11 max-sm:text-sm" onClick={onWithdraw}>
                {t('access_requests.cancel.label')}
            </Button>
        </p>
    );
}
