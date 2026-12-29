import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { CircleArrowUp, UserPlus, X } from 'lucide-react';
import { useEffect, useRef, type KeyboardEvent, type RefObject } from 'react';
import { Button } from '@/components/ui/button';
import { useFrame } from '../../lib/frame';
import type { Inbox } from '../../lib/inbox';
import { focusSoon } from '../../lib/screen';
import { setSidebarOpen, useSidebar } from '../../lib/sidebar';
import { useStrings } from '../../lib/strings';
import { useWindowKey } from '../../lib/window-event';
import { PathIcon } from '../PathIcon';
import { ResizeHandle } from '../ResizeHandle';
import { Chats, useChatKeys } from './Chats';
import { Favorites } from './Favorites';
import { InboxButton } from './Inbox';
import { SearchBox } from './SearchBox';
import { SidebarGroup } from './SidebarGroup';
import { SidebarRow } from './SidebarRow';
import { SidebarToggle, useSidebarKey } from './SidebarToggle';
import { WorkspaceMenu } from './WorkspaceMenu';

const STOPS = 'a[href], button:not(:disabled), input, [tabindex="0"]';
const RAIL_WIDTH = 48;

// Beside the page on a wide screen, where it folds to a rail of icons. On a tablet it is a drawer, and the top bar
// covers its first row, so the X there is the picture of the button under it.
export function Sidebar({ inbox }: { inbox: Inbox }) {
    const t = useStrings();
    const root = useRef<HTMLDivElement>(null);
    const { isWide, isOpen } = useSidebar();
    const isRail = isWide && !isOpen;
    const keepFocus = useDrawer(root, !isWide && isOpen);
    const shutBelow = (RAIL_WIDTH + window.resizableWidths['sidebar-width']!.min) / 2;

    useSidebarKey();
    useChatKeys();

    return (
        <div
            ref={root}
            id="sidebar"
            data-slot="sidebar"
            inert={!isWide && !isOpen}
            className={cn(
                'fixed inset-y-0 left-0 z-30 flex h-dvh w-[min(90vw,18rem)] flex-col border-r border-gray-200/60 bg-(--surface-sidebar-bg) in-[.fi-resizing]:transition-none max-lg:transition-transform max-lg:duration-200 lg:sticky lg:z-31 lg:h-full lg:shrink-0 lg:transition-[width] lg:duration-(--sidebar-motion-duration) lg:ease-(--sidebar-motion-easing) dark:border-white/10',
                isOpen ? 'max-lg:shadow-xl max-lg:ring-1 max-lg:ring-gray-950/5 lg:w-(--sidebar-width) dark:max-lg:ring-white/10' : 'max-lg:-translate-x-full lg:w-(--sidebar-collapsed-width)',
            )}
            onKeyDown={keepFocus}
        >
            <ResizeHandle storageKey="sidebar-width" label={t('ui.resize')} shut={{ below: shutBelow, onChange: (isShut) => setSidebarOpen(!isShut) }} className="lg:block" />
            <div className="flex h-(--topbar-height) shrink-0 items-center px-4 lg:hidden">
                <Button variant="ghost" size="icon-lg" aria-label={t('ui.collapse')} className="pointer-coarse:size-11" onClick={closeDrawer}>
                    <X />
                </Button>
            </div>
            <div className={cn('mt-2 flex shrink-0 transition-[margin-left] duration-(--sidebar-motion-duration) ease-(--sidebar-motion-easing) in-[.fi-resizing]:transition-none', isRail ? 'mx-1' : 'mx-4 lg:mr-14')}>
                <WorkspaceMenu isRail={isRail} />
            </div>
            {isWide && isOpen && <SidebarToggle opens={false} />}
            <div className={cn('mt-2 flex h-13.75 shrink-0 items-start justify-end gap-2 border-t border-gray-200/60 pt-3 dark:border-white/10', isRail ? 'px-2' : 'px-6')}>
                {!isRail && <SearchBox onLeave={leaveDrawer} />}
                <InboxButton
                    inbox={inbox}
                    onOpen={() => {
                        leaveDrawer();
                        inbox.open();
                    }}
                />
            </div>
            <Navigation isRail={isRail} />
            <Footer isRail={isRail} />
        </div>
    );
}

const leaveDrawer = () => {
    if (!window.matchMedia('(min-width: 64rem)').matches) {
        setSidebarOpen(false);
    }
};

export const closeDrawer = () => {
    setSidebarOpen(false);
    focusSoon('[data-drawer-toggle]');
};

// The page behind the drawer takes no focus, so Tab goes round inside it. Safari's own Tab skips links and plain buttons.
function useDrawer(root: RefObject<HTMLDivElement | null>, isDrawer: boolean) {
    const { url } = usePage();
    const path = url.split('?')[0];

    useEffect(leaveDrawer, [path]);

    useEffect(() => {
        if (isDrawer) {
            root.current?.querySelector<HTMLElement>('nav a')?.focus({ preventScroll: true });
        }
    }, [root, isDrawer]);

    useWindowKey((event) => {
        const focused = document.activeElement;

        if (isDrawer && event.key === 'Escape' && !event.defaultPrevented && (focused === document.body || root.current?.contains(focused))) {
            closeDrawer();
        }
    });

    return (event: KeyboardEvent<HTMLDivElement>) => {
        if (!isDrawer || event.key !== 'Tab' || !(event.target instanceof Node) || !event.currentTarget.contains(event.target)) {
            return;
        }

        const stops = [...event.currentTarget.querySelectorAll<HTMLElement>(STOPS)].filter((stop) => stop.tabIndex >= 0 && stop.checkVisibility());
        const focused = stops.findIndex((stop) => stop === document.activeElement);

        event.preventDefault();
        stops.at((focused + (event.shiftKey ? -1 : 1)) % stops.length)?.focus();
    };
}

function Navigation({ isRail }: { isRail: boolean }) {
    const t = useStrings();
    const { navigation } = useFrame();

    return (
        <nav
            aria-label={t('ui.navigation')}
            className={cn(
                'flex min-h-0 grow flex-col gap-5 overflow-x-hidden overflow-y-auto pt-2.5 pb-8 transition-[padding] duration-(--sidebar-motion-duration) ease-(--sidebar-motion-easing)',
                isRail ? 'px-4 [scrollbar-width:none]' : 'px-6 [scrollbar-color:var(--color-gray-300)_transparent] [scrollbar-gutter:stable] [scrollbar-width:thin] dark:[scrollbar-color:var(--color-gray-700)_transparent]',
            )}
        >
            {navigation.map(({ label, items }) => {
                const rows = items.map((item) => (
                    <li key={item.url}>
                        <SidebarRow icon={<PathIcon d={item.icon} />} label={item.label} href={item.url} isActive={item.isActive} isRail={isRail} />
                    </li>
                ));

                return label === null ? (
                    <ul key="" className="-mx-2 flex flex-col gap-0.5">
                        {rows}
                    </ul>
                ) : (
                    <SidebarGroup key={label} label={label} isRail={isRail}>
                        {rows}
                    </SidebarGroup>
                );
            })}
            <Favorites isRail={isRail} />
            <Chats isRail={isRail} onLeave={leaveDrawer} />
        </nav>
    );
}

function Footer({ isRail }: { isRail: boolean }) {
    const t = useStrings();
    const { canInvite, billing } = useFrame();

    if (!canInvite && !billing) {
        return null;
    }

    return (
        <div className={cn('shrink-0 border-t border-gray-200/60 py-2 dark:border-white/10', isRail && 'hidden')}>
            <div ref={placeGuide} />
            {canInvite && (
                <div className="mx-4">
                    <SidebarRow icon={<UserPlus />} label={t('ui.invite')} onClick={() => window.dispatchEvent(new CustomEvent('open-invite-workspace-members'))} />
                </div>
            )}
            {billing && (
                <div className="mt-2 border-t border-gray-200/60 pt-2 dark:border-white/10">
                    <div className="mx-4">
                        <SidebarRow
                            icon={<CircleArrowUp />}
                            label={billing.label}
                            href={billing.url ?? undefined}
                            onClick={billing.modal ? () => window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: billing.modal } })) : undefined}
                            end={<span className={cn('shrink-0 rounded-md border text-xs font-medium transition', billing.isUrgent ? urgentLook : offerLook)}>{billing.action}</span>}
                        />
                    </div>
                </div>
            )}
        </div>
    );
}

// A failure gets a solid button, and an offer keeps the quieter outline.
const urgentLook = 'border-transparent bg-danger-600 px-2 py-1 text-white group-hover/row:bg-danger-500';
const offerLook =
    'border-gray-200 px-1.5 py-0.5 text-gray-600 group-hover/row:border-gray-300 group-hover/row:text-gray-900 dark:border-white/10 dark:text-gray-300 dark:group-hover/row:text-white';

// The guide for a new workspace is a Livewire part of the page, which the sidebar borrows while it is drawn.
const placeGuide = (place: HTMLDivElement) => {
    const home = document.querySelector('[data-page-guide]');
    const guide = home?.firstElementChild;

    if (!home || !guide) {
        return;
    }

    place.append(guide);

    return () => home.append(guide);
};
