import { createContext, useState, type ReactNode } from 'react';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useFrame } from '../../lib/frame';
import { useInbox } from '../../lib/inbox';
import { useSidebar } from '../../lib/sidebar';
import { OwnStrings } from '../../lib/strings';
import { ComposerWindow } from '../composer/ComposerWindow';
import { AllChats } from './AllChats';
import { BottomTabs } from './BottomTabs';
import { ChatPanel } from './ChatPanel';
import { InboxPanel } from './Inbox';
import { closeDrawer, Sidebar } from './Sidebar';
import { Topbar } from './Topbar';

// Where the open page draws its heading.
export const HeadingPlace = createContext<HTMLElement | null>(null);

export function Frame({ children }: { children: ReactNode }) {
    const { strings, hasEmail } = useFrame();
    const inbox = useInbox();
    const { isWide, isOpen } = useSidebar();
    const [heading, setHeading] = useState<HTMLElement | null>(null);
    const isCovered = !isWide && isOpen;

    return (
        <OwnStrings value={strings}>
            <TooltipProvider>
                <div data-slot="frame" className="flex h-full overflow-hidden">
                    <Sidebar inbox={inbox} />
                    {isCovered && <div aria-hidden="true" className="fixed inset-0 z-29 animate-in bg-black/50 fade-in-0" onClick={closeDrawer} />}
                    <div
                        data-slot="frame-main"
                        inert={isCovered}
                        className="flex min-h-0 min-w-0 flex-1 flex-col in-[.fi-chat-docked]:pr-(--chat-panel-width) in-[.fi-resizing]:transition-none motion-safe:transition-[padding] motion-safe:duration-200 motion-safe:ease-out"
                    >
                        <Topbar heading={setHeading} />
                        <HeadingPlace value={heading}>
                            <OwnStrings value={null}>
                                <main scroll-region="" className="min-h-0 flex-1 sm:overflow-y-auto">
                                    {children}
                                </main>
                            </OwnStrings>
                        </HeadingPlace>
                        <BottomTabs hasNews={inbox.count > 0} />
                    </div>
                    <InboxPanel inbox={inbox} />
                    <AllChats />
                    <ChatPanel />
                    {hasEmail && <ComposerWindow />}
                </div>
            </TooltipProvider>
        </OwnStrings>
    );
}
