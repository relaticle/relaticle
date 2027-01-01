import { cn } from 'cn';
import { ChevronDown, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { Hint } from '@/components/ui/tooltip';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { actionText, itemLook, Panel, PanelItem, PanelRule, PanelSearch } from '../Panel';
import { openInvite } from './InviteMembers';
import { MenuLinks, WorkspaceImage } from './MenuLinks';

const SEARCHED_FROM = 10;

// In the top bar of a phone it stands on Home, where a finger needs more room.
export function WorkspaceMenu({ isRail = false, isInBar = false }: { isRail?: boolean; isInBar?: boolean }) {
    const t = useStrings();
    const { workspace, workspaces, workspaceMenu, canInvite } = useFrame();
    const [isOpen, setIsOpen] = useState(false);
    const [query, setQuery] = useState('');
    const found = workspaces.filter(({ name }) => name.toLowerCase().includes(query.trim().toLowerCase()));

    const change = (open: boolean) => {
        setIsOpen(open);
        setQuery('');
    };

    return (
        <Popover open={isOpen} onOpenChange={change}>
            <Hint text={isRail && !isOpen && workspace.name} isHoverable={false}>
                <PopoverTrigger
                    render={<Button variant="ghost" />}
                    aria-label={isRail ? workspace.name : undefined}
                    className={cn(
                        'h-8 w-full justify-start gap-3 overflow-hidden px-2 hover:bg-gray-100 aria-expanded:bg-gray-100 dark:hover:bg-white/5 dark:aria-expanded:bg-white/5',
                        isInBar && 'h-11 w-auto max-w-full gap-1.5 hover:bg-transparent aria-expanded:bg-transparent dark:hover:bg-transparent dark:aria-expanded:bg-transparent',
                    )}
                >
                    <WorkspaceImage workspace={workspace} />
                    <span className={cn('min-w-0 flex-1 truncate text-left text-sm font-medium text-gray-950 transition-opacity duration-75 dark:text-white', isRail && 'opacity-0', isInBar && 'text-base')}>{workspace.name}</span>
                    <ChevronDown className={cn('size-5! text-gray-400 dark:text-gray-500', isRail && 'opacity-0')} />
                </PopoverTrigger>
            </Hint>
            <Panel title={workspace.name} onClose={() => change(false)} className="w-56">
                {workspaces.length >= SEARCHED_FROM && <PanelSearch label={t('ui.find_workspace')} value={query} onSearch={setQuery} />}
                <MenuLinks rows={workspaceMenu.before} onChosen={() => change(false)} />
                {workspaceMenu.before.length > 0 && workspaces.length > 0 && <PanelRule className="mx-0" />}
                {found.map((other) => (
                    <ButtonLink key={other.url} variant="ghost" href={other.url} data-panel-item="" className={cn(itemLook, actionText)}>
                        <WorkspaceImage workspace={other} />
                        <span className="truncate">{other.name}</span>
                    </ButtonLink>
                ))}
                {found.length > 0 && workspaceMenu.after.length > 0 && <PanelRule className="mx-0" />}
                <MenuLinks rows={workspaceMenu.after} onChosen={() => change(false)} />
                {isInBar && canInvite && (
                    <>
                        <PanelRule className="mx-0" />
                        <PanelItem
                            className={actionText}
                            onClick={() => {
                                change(false);
                                openInvite();
                            }}
                        >
                            <UserPlus />
                            {t('ui.invite')}
                        </PanelItem>
                    </>
                )}
            </Panel>
        </Popover>
    );
}
