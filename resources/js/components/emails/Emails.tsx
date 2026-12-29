import { ChevronLeft, ChevronRight, Mail, Search, ShieldCheck, SquarePen } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { ask } from '../../lib/ask';
import { EMAIL_SENT, openComposer } from '../../lib/composer';
import { REQUESTS_CHANGED, tellRequestsChanged } from '../../lib/emails';
import { request } from '../../lib/http';
import { tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { showToast, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { ButtonLink } from '../ButtonLink';
import { LoadingList, SearchBox, useListing } from '../record/listing';
import { LoadFailed, Message } from '../record/Message';
import type { CompanyPage, RecordTab } from '../record/types';
import { EmailItem } from './EmailItem';
import { Reader } from './Reader';
import { RequestDialog } from './RequestDialog';
import type { AccessForm, EmailRows } from './types';

export function Emails({ company, tab }: { company: CompanyPage['company']; tab: RecordTab }) {
    const t = useStrings();
    const url = `${company.url}/emails`;
    const { asked, change, rows, status, read } = useListing<EmailRows>(url, 'emailsRelationManagerPage');
    const [opened, setOpened] = useState<string | null>(null);
    const [asking, setAsking] = useState<{ email: string; form: AccessForm } | null>(null);
    const [sent, setSent] = useState(0);
    const isLoading = status === 'loading';

    useWindowEvent(REQUESTS_CHANGED, read);

    // A sent email opens here when it belongs to this company.
    useWindowEvent<{ emailId?: string }>(EMAIL_SENT, ({ emailId }) => {
        change({ search: '', page: 1 });
        setSent((count) => count + 1);
        tellRelatedChanged();

        if (emailId) {
            request(`${url}/${emailId}`)
                .then(() => setOpened(emailId))
                .catch(() => undefined);
        }
    });

    const askToWithdraw = (email: string, { id, question }: NonNullable<AccessForm['request']>) =>
        ask({
            title: t('access_requests.cancel.modal_heading'),
            body: question,
            submit: t('access_requests.cancel.modal_submit_label'),
            keep: t('access_requests.cancel.keep'),
            tone: 'danger',
            run: async () => {
                showToast(await request<Toast>(`${url}/${email}/requests/${id}`, { method: 'DELETE' }));
                tellRequestsChanged();
            },
        });

    if (rows?.hidden) {
        return <Message icon={<ShieldCheck className="size-5" />} heading={rows.hidden.heading} text={rows.hidden.description} />;
    }

    if (rows?.connect) {
        return <Connect providers={rows.connect} />;
    }

    return (
        <div data-slot="emails" className="flex flex-col max-sm:-mx-4">
            <div className="flex items-center justify-between gap-4 px-6 py-3 max-sm:gap-2 max-sm:px-4">
                <SearchBox key={sent} placeholder={t('emails.search.placeholder')} className="w-full sm:max-w-sm" onSearch={(search) => change({ search, page: 1 })} />
                {rows?.canCompose && (
                    <Button tabIndex={0} className="max-sm:h-11 max-sm:text-base" onClick={() => openComposer()}>
                        <SquarePen />
                        {t('emails.compose.label')}
                    </Button>
                )}
            </div>
            {!rows && isLoading && <LoadingList />}
            {!rows && status === 'failed' && <LoadFailed onRetry={read} />}
            {rows && rows.data.length > 0 && (
                <ul aria-label={tab.label} aria-busy={isLoading} className={`divide-y border-y ${isLoading ? 'opacity-60' : ''}`}>
                    {rows.data.map((email) => (
                        <EmailItem
                            key={email.id}
                            email={email}
                            onOpen={() => setOpened(email.id)}
                            onAsk={() => email.ask && setAsking({ email: email.id, form: email.ask })}
                            onWithdraw={() => email.ask?.request && askToWithdraw(email.id, email.ask.request)}
                        />
                    ))}
                </ul>
            )}
            {rows?.data.length === 0 &&
                (asked.search ? (
                    <Message icon={<Search className="size-5" />} heading={t('emails.list_empty.no_results', { search: asked.search })} />
                ) : (
                    <Message icon={<Mail className="size-5" />} heading={t('record_emails.empty.heading')} text={t('record_emails.empty.description')}>
                        {rows.canCompose && (
                            <Button tabIndex={0} className="max-sm:h-11 max-sm:text-base" onClick={() => openComposer()}>
                                <Mail />
                                {t('record_emails.empty.compose')}
                            </Button>
                        )}
                    </Message>
                ))}
            {rows && rows.lastPage > 1 && (
                <nav aria-label={t('ui.pagination')} className="flex items-center justify-between px-6 py-3 text-xs text-muted-foreground max-sm:px-4 max-sm:text-sm">
                    <Button variant="ghost" size="sm" tabIndex={0} disabled={rows.page <= 1 || isLoading} className="max-sm:h-11" onClick={() => change({ page: rows.page - 1 })}>
                        <ChevronLeft />
                        {t('emails.pagination.previous')}
                    </Button>
                    <span>{rows.overview}</span>
                    <Button variant="ghost" size="sm" tabIndex={0} disabled={rows.page >= rows.lastPage || isLoading} className="max-sm:h-11" onClick={() => change({ page: rows.page + 1 })}>
                        {t('emails.pagination.next')}
                        <ChevronRight />
                    </Button>
                </nav>
            )}
            {opened && <Reader key={opened} url={`${url}/${opened}`} id={opened} onClose={() => setOpened(null)} />}
            {asking && <RequestDialog url={`${url}/${asking.email}`} form={asking.form} onSent={tellRequestsChanged} onClose={() => setAsking(null)} />}
        </div>
    );
}

function Connect({ providers }: { providers: NonNullable<EmailRows['connect']> }) {
    const t = useStrings();

    return (
        <Message icon={<Mail className="size-5" />} heading={t('mailbox.heading')} text={t('mailbox.description')}>
            <div className="flex flex-wrap justify-center gap-3">
                {providers.map(({ provider, label, icon, url }) => (
                    <ButtonLink key={provider} variant="outline" className="max-sm:h-11 max-sm:text-base" href={url}>
                        <span aria-hidden="true" className="size-4 [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: icon }} />
                        {label}
                    </ButtonLink>
                ))}
            </div>
        </Message>
    );
}
