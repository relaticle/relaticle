import { usePage } from '@inertiajs/react';
import { ChevronRight, CircleArrowUp, Info } from 'lucide-react';
import { ButtonLink } from '../../components/ButtonLink';
import { ConnectButtons } from '../../components/emails/ConnectButtons';
import { CannotSend, DefaultBadge, StatusBadge, SyncBadge } from '../../components/emails/settings/MailboxBadges';
import { MailboxMenu } from '../../components/emails/settings/MailboxMenu';
import { Part } from '../../components/emails/settings/Part';
import { Sections } from '../../components/emails/settings/Sections';
import type { Mailbox, MailboxesPage } from '../../components/emails/settings/types';
import { useSyncPoll } from '../../components/emails/settings/useSyncPoll';
import { PathIcon } from '../../components/PathIcon';
import { Questions } from '../../components/Questions';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { useStrings } from '../../lib/strings';

export default function Mailboxes() {
    const t = useStrings();
    const { accounts, mailboxes, connect, limit, sections } = usePage<MailboxesPage>().props;

    useSyncPoll(
        mailboxes.some(({ isSyncing }) => isSyncing),
        ['mailboxes'],
    );

    return (
        <WorkspacePage title={accounts.label}>
            <Sections>
                <Part heading={t('mailboxes.title')} description={t('mailboxes.subheading')}>
                    {mailboxes.length > 0 && (
                        <ul className="flex flex-col gap-3">
                            {mailboxes.map((mailbox) => (
                                <Row key={mailbox.id} mailbox={mailbox} />
                            ))}
                        </ul>
                    )}
                    {connect && (
                        <div className="rounded-xl border border-dashed border-gray-300 p-4 dark:border-white/20">
                            <ConnectButtons providers={connect} className="max-sm:text-sm" />
                        </div>
                    )}
                    {limit && (
                        <div className="mt-3 flex items-center gap-3 rounded-lg bg-info-50 px-3 py-2 text-sm text-info-700 ring-1 ring-info-600/15 dark:bg-info-400/10 dark:text-info-300 dark:ring-info-400/20">
                            <Info className="size-5 shrink-0" />
                            <p className="min-w-0 flex-1">{limit.message}</p>
                            {limit.upgradeUrl && (
                                <ButtonLink variant="outline" size="sm" href={limit.upgradeUrl} className="max-sm:h-11">
                                    <CircleArrowUp />
                                    {t('mailboxes.notifications.limit_reached.upgrade')}
                                </ButtonLink>
                            )}
                        </div>
                    )}
                </Part>
                <PhoneSections sections={sections} />
            </Sections>
            <Questions />
        </WorkspacePage>
    );
}

// On a phone the badges stand under the address, and the menu beside it.
function Row({ mailbox }: { mailbox: Mailbox }) {
    const { email, icon, capabilities, isDefault, progress, cannotSend, urls } = mailbox;

    return (
        <li
            data-mailbox={email}
            className="relative grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 rounded-lg border border-gray-200 px-4 py-3 transition hover:bg-gray-50 sm:grid-cols-[auto_minmax(0,1fr)_auto_auto] sm:gap-x-4 dark:border-white/10 dark:hover:bg-white/5"
        >
            <span aria-hidden="true" className="size-5 shrink-0 max-sm:mt-0.5 max-sm:self-start [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: icon }} />
            <div className="min-w-0">
                <div className="flex items-center gap-2">
                    <a href={urls.settings} className="text-sm font-medium break-all text-gray-950 outline-none after:absolute after:inset-0 after:rounded-lg focus-visible:after:ring-2 focus-visible:after:ring-ring dark:text-white">
                        {email}
                    </a>
                    {isDefault && <DefaultBadge className="max-sm:hidden" />}
                </div>
                <p className="truncate text-xs text-muted-foreground">{capabilities}</p>
            </div>
            <div className="z-1 flex flex-wrap items-center gap-2 justify-self-start max-sm:col-start-2 max-sm:row-start-2 sm:justify-end sm:gap-3 sm:justify-self-end">
                {isDefault && <DefaultBadge className="sm:hidden" />}
                {progress ? <SyncBadge progress={progress} /> : <StatusBadge mailbox={mailbox} />}
                {cannotSend && <CannotSend email={email} text={cannotSend} />}
            </div>
            <MailboxMenu mailbox={mailbox} only={['mailboxes', 'connect', 'limit']} className="z-1 -mr-1.5 text-muted-foreground max-sm:-my-2 max-sm:-mr-2.5 max-sm:size-11 max-sm:self-start" />
        </li>
    );
}

function PhoneSections({ sections }: Pick<MailboxesPage, 'sections'>) {
    const others = sections.filter(({ isActive }) => !isActive);

    return (
        others.length > 0 && (
            <ul className="-mx-4 divide-y divide-(--border-subtle) border-y border-(--border-subtle) sm:hidden">
                {others.map(({ label, icon, url }) => (
                    <li key={url}>
                        <a href={url} className="flex min-h-13 items-center gap-3 px-4 py-2 text-base text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset active:bg-gray-100 dark:active:bg-white/5">
                            <PathIcon d={icon} className="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
                            <span className="min-w-0 flex-1">{label}</span>
                            <ChevronRight className="-me-1 size-4 shrink-0 text-gray-400 dark:text-gray-500" />
                        </a>
                    </li>
                ))}
            </ul>
        )
    );
}
