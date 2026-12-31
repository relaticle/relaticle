import { router } from '@inertiajs/react';
import { createContext, useRef, useState, type MouseEvent, type ReactNode } from 'react';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useFramePage, useTimezone } from '../../lib/frame';
import { useInbox } from '../../lib/inbox';
import { useSidebar } from '../../lib/sidebar';
import { OwnStrings, useStrings } from '../../lib/strings';
import { useVisits } from '../../lib/visits';
import { Boundary } from '../Boundary';
import { ComposerWindow } from '../composer/ComposerWindow';
import { InboxEmails } from '../emails/InboxEmails';
import { AccountTopbar } from './AccountTopbar';
import { AllChats } from './AllChats';
import { Banners } from './Banners';
import { BottomTabs } from './BottomTabs';
import { ChatPanel } from './ChatPanel';
import { InboxPanel } from './Inbox';
import { InviteMembers } from './InviteMembers';
import { PendingInvitation } from './PendingInvitation';
import { closeDrawer, Sidebar } from './Sidebar';
import { Topbar } from './Topbar';
import { Upgrade } from './Upgrade';

// Where the open page draws its heading.
export const HeadingPlace = createContext<HTMLElement | null>(null);

// The pages of the account leave the workspace out: no sidebar, and a top bar that leads back to the app.
export function Frame({ isAccount, children }: { isAccount: boolean; children: ReactNode }) {
    const t = useStrings();
    const { frame, invitation } = useFramePage();
    const { hasEmail, upgrade, timezoneUrl } = frame;
    const inbox = useInbox();
    const { isWide, isOpen } = useSidebar();
    const [heading, setHeading] = useState<HTMLElement | null>(null);
    const content = useRef<HTMLElement>(null);
    const links = useVisits();
    const isCovered = !isAccount && !isWide && isOpen;

    useTimezone(timezoneUrl);

    // An address with a hash would be one more step back, and that step loses what was typed.
    const skip = (event: MouseEvent) => {
        event.preventDefault();
        content.current?.focus({ preventScroll: true });
    };

    return (
        <TooltipProvider>
            <div data-slot="frame" className="flex h-full flex-col overflow-hidden" {...links}>
                <a
                    href="#content"
                    inert={isCovered}
                    className="sr-only rounded-lg bg-white text-sm font-medium text-gray-950 shadow-lg ring-2 ring-primary-600 outline-none focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:px-4 focus:py-2 dark:bg-gray-900 dark:text-white"
                    onClick={skip}
                >
                    {t('ui.skip_to_content')}
                </a>
                <Banners {...frame} onKept={() => router.replaceProp('frame.deletion', null)} />
                <div className="flex min-h-0 flex-1">
                    {!isAccount && <Sidebar inbox={inbox} />}
                    {isCovered && <div aria-hidden="true" className="fixed inset-0 z-29 animate-in bg-black/50 fade-in-0" onClick={closeDrawer} />}
                    <div
                        data-slot="frame-main"
                        inert={isCovered}
                        className="flex min-h-0 min-w-0 flex-1 flex-col in-[.fi-chat-docked]:pr-(--chat-panel-width) in-[.fi-resizing]:transition-none motion-safe:transition-[padding] motion-safe:duration-200 motion-safe:ease-out"
                    >
                        {isAccount ? <AccountTopbar heading={setHeading} /> : <Topbar heading={setHeading} inbox={inbox} />}
                        <HeadingPlace value={heading}>
                            <main ref={content} id="content" tabIndex={-1} scroll-region="" className="min-h-0 flex-1 outline-none sm:overflow-y-auto">
                                <Boundary retryWith={children}>
                                    <OwnStrings value={null}>{children}</OwnStrings>
                                </Boundary>
                            </main>
                        </HeadingPlace>
                        <BottomTabs hasNews={inbox.count > 0} />
                    </div>
                </div>
                <Boundary isWindow>
                    <InboxPanel inbox={inbox} />
                </Boundary>
                <Boundary isWindow>
                    <AllChats />
                </Boundary>
                <Boundary isWindow>
                    <ChatPanel />
                </Boundary>
                {hasEmail && (
                    <Boundary isWindow>
                        <ComposerWindow />
                    </Boundary>
                )}
                {hasEmail && (
                    <Boundary isWindow>
                        <InboxEmails />
                    </Boundary>
                )}
                <Boundary isWindow>
                    <InviteMembers />
                    {invitation && <PendingInvitation invitation={invitation} />}
                    {upgrade && <Upgrade offer={upgrade} />}
                </Boundary>
            </div>
        </TooltipProvider>
    );
}
