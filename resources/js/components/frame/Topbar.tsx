import { cn } from 'cn';
import { Menu, MessagesSquare, X } from 'lucide-react';
import type { Ref } from 'react';
import { Button } from '@/components/ui/button';
import { announce } from '../../../../packages/Chat/resources/js/chat/events';
import { useFrame, useIsChat, useIsHome } from '../../lib/frame';
import type { Inbox } from '../../lib/inbox';
import { setSidebarOpen, useSidebar } from '../../lib/sidebar';
import { useStrings } from '../../lib/strings';
import { HomeActions } from './HomeActions';
import { SidebarToggle } from './SidebarToggle';
import { UserMenu } from './UserMenu';
import { WorkspaceMenu } from './WorkspaceMenu';

// On a phone Home alone carries the workspace, the Inbox and the account.
export function Topbar({ heading, inbox }: { heading: Ref<HTMLDivElement>; inbox: Inbox }) {
    const t = useStrings();
    const { isWide, isOpen } = useSidebar();
    const isRail = isWide && !isOpen;
    const isHome = useIsHome();
    const isChat = useIsChat();
    const member = useFrame();

    return (
        <nav
            aria-label={t('ui.topbar')}
            data-slot="topbar"
            className={cn(
                'sticky top-0 z-30 box-content flex h-(--topbar-height) shrink-0 items-center bg-(--surface-page-bg) px-4 ring-1 ring-(--border-subtle) max-sm:pt-[env(safe-area-inset-top)] lg:pr-6 lg:transition-[padding] lg:duration-(--sidebar-motion-duration) lg:ease-(--sidebar-motion-easing)',
                isRail ? 'lg:pl-14' : 'lg:pl-6',
            )}
        >
            {isRail && <SidebarToggle opens />}
            <Button
                variant="ghost"
                size="icon-lg"
                data-drawer-toggle=""
                aria-label={t('ui.expand')}
                aria-expanded={isOpen}
                aria-controls="sidebar"
                className="mr-4 text-gray-500 aria-expanded:bg-transparent dark:aria-expanded:bg-transparent aria-expanded:text-gray-500 dark:aria-expanded:text-gray-400 max-sm:hidden lg:hidden pointer-coarse:size-11 dark:text-gray-400 [&_svg]:size-6!"
                onClick={() => setSidebarOpen(true)}
            >
                {isOpen ? <X /> : <Menu />}
            </Button>
            {isHome && (
                <div className="-ml-2 flex min-w-0 flex-1 sm:hidden">
                    <WorkspaceMenu isInBar />
                </div>
            )}
            <div ref={heading} className={cn('flex w-full min-w-0 items-center gap-3 text-base font-semibold text-gray-950 sm:mr-6 sm:max-w-[50vw] sm:text-sm dark:text-white', isHome && 'max-sm:hidden')} />
            <div className={cn('ml-auto flex shrink-0 items-center gap-4', isHome ? 'max-sm:-mr-2 max-sm:gap-0' : 'max-sm:hidden')}>
                {isHome && <HomeActions inbox={inbox} />}
                {!isHome && !isChat && (
                    <>
                        <Button
                            variant="outline"
                            title={t('ask')}
                            className="h-7 gap-1 px-2.25 bg-transparent dark:bg-transparent [&_svg]:text-gray-500! dark:[&_svg]:text-gray-400! max-lg:pointer-coarse:h-11"
                            onClick={() => announce('chat:toggle-panel')}
                        >
                            <MessagesSquare />
                            {t('ask')}
                        </Button>
                        <span aria-hidden="true" className="h-5 w-px bg-gray-200 dark:bg-white/10" />
                    </>
                )}
                <UserMenu {...member} />
            </div>
        </nav>
    );
}
