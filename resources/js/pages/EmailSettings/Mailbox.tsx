import { Tabs } from '@base-ui/react/tabs';
import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DefaultBadge, SyncBadge } from '../../components/emails/settings/MailboxBadges';
import { Blocklist } from '../../components/emails/settings/Blocklist';
import { MailboxGeneral } from '../../components/emails/settings/MailboxGeneral';
import { MailboxMenu } from '../../components/emails/settings/MailboxMenu';
import { Nothing, Part } from '../../components/emails/settings/Part';
import { MenuIcon, menuItemLook, menuLook } from '../../components/emails/settings/SideMenu';
import { Signatures } from '../../components/emails/settings/Signatures';
import type { MailboxPage } from '../../components/emails/settings/types';
import { useSyncPoll } from '../../components/emails/settings/useSyncPoll';
import { Questions } from '../../components/Questions';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { goTo } from '../../lib/visits';

const TABS = ['general', 'blocklist', 'signatures'] as const;

export default function Mailbox() {
    const t = useStrings();
    const { reactPages } = useFrame();
    const { accounts, mailbox, settings, levels, confirmation, blocklist, signatures, tabIcons } = usePage<MailboxPage>().props;
    const { email, icon, isDefault, isSyncing, progress } = mailbox;

    useSyncPoll(isSyncing, ['mailbox']);

    return (
        <WorkspacePage title={email} trail={accounts}>
            <header className="flex items-start gap-4">
                <span aria-hidden="true" className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white p-3 shadow-xs ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10 [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: icon }} />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-xl font-semibold tracking-tight break-all text-gray-950 max-sm:hidden dark:text-white">{email}</h2>
                        {isDefault && <DefaultBadge />}
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">{t('mailbox.subheading')}</p>
                </div>
                <div className="flex shrink-0 items-center gap-3">
                    {progress && (
                        <span className="max-sm:hidden">
                            <SyncBadge progress={progress} />
                        </span>
                    )}
                    <MailboxMenu mailbox={mailbox} only={['mailbox']} className="-mt-1.5 -mr-1.5 text-muted-foreground max-sm:-mr-2.5 max-sm:size-11" onDisconnected={() => goTo(accounts.url, reactPages)} />
                </div>
            </header>
            <Tabs.Root defaultValue={TABS[0]} orientation="vertical" className="flex flex-col gap-6 md:flex-row">
                <Tabs.List aria-label={email} className={menuLook}>
                    {TABS.map((tab) => (
                        <Tabs.Tab
                            key={tab}
                            value={tab}
                            className={({ active }) => menuItemLook(active)}
                            // The strip on a phone is wider than the screen.
                            onClick={(event) => event.currentTarget.scrollIntoView({ block: 'nearest', inline: 'nearest' })}
                        >
                            <MenuIcon d={tabIcons[tab]} />
                            {t(`mailbox.tabs.${tab}`)}
                        </Tabs.Tab>
                    ))}
                </Tabs.List>
                <Panel tab="general">
                    <MailboxGeneral mailbox={mailbox} settings={settings} levels={levels} confirmation={confirmation} />
                </Panel>
                <Panel tab="blocklist">
                    <Blocklist mailboxId={mailbox.id} addresses={blocklist} />
                </Panel>
                <Panel tab="signatures">
                    <Signatures signatures={signatures} mailbox={mailbox.id} create={t('mailbox.signatures.add')}>
                        {(add, cards) => (
                            <Part heading={t('mailbox.signatures.label')} description={t('mailbox.signatures.hint')} action={signatures.length > 0 && add}>
                                {signatures.length > 0 ? (
                                    cards
                                ) : (
                                    <Nothing heading={t('mailbox.signatures.empty_heading')} text={t('mailbox.signatures.empty_description')}>
                                        {add}
                                    </Nothing>
                                )}
                            </Part>
                        )}
                    </Signatures>
                </Panel>
            </Tabs.Root>
            <Questions />
        </WorkspacePage>
    );
}

// What was typed in one tab stays while another is open.
const Panel = ({ tab, children }: { tab: (typeof TABS)[number]; children: ReactNode }) => (
    <Tabs.Panel value={tab} keepMounted className="min-w-0 flex-1 outline-none">
        {children}
    </Tabs.Panel>
);
