import { cn } from 'cn';
import { ChevronUp } from 'lucide-react';
import type { ReactNode, Ref } from 'react';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent } from '@/components/ui/collapsible';
import { toggleGroup, useSidebar } from '../../lib/sidebar';

export const foldLook = 'h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 data-ending-style:h-0 data-starting-style:h-0 motion-reduce:transition-none';
export const headButton = '-my-2 max-lg:pointer-coarse:size-11 in-data-inline:my-0 in-data-inline:size-11 text-gray-400 hover:bg-transparent hover:text-gray-500 aria-expanded:bg-transparent dark:aria-expanded:bg-transparent aria-expanded:text-gray-400 aria-expanded:hover:text-gray-500 dark:text-gray-500 dark:hover:bg-transparent dark:hover:text-gray-400 dark:aria-expanded:text-gray-500';

type Props = { label: string; isRail: boolean; tool?: ReactNode; list?: Ref<HTMLUListElement>; children: ReactNode };

// The rail has no room for the name of a group, so there its rows always show.
export function SidebarGroup({ label, isRail, tool, list, children }: Props) {
    const isClosed = useSidebar().closedGroups.includes(label);
    const toggle = () => toggleGroup(label);

    return (
        <Collapsible open={isRail || !isClosed} className={cn('flex flex-col gap-0.5', isRail ? '-mx-2' : '-ml-2 in-data-inline:ml-0')}>
            {!isRail && (
                <div className="flex cursor-pointer items-center px-2 py-1 in-data-inline:min-h-11 in-data-inline:px-0 in-data-inline:pt-4 in-data-inline:pb-0" onClick={toggle}>
                    <span className="flex-1 truncate text-xs/5 font-medium text-gray-500 in-data-inline:text-sm dark:text-gray-400">{label}</span>
                    {tool}
                    <Button
                        variant="ghost"
                        size="icon-lg"
                        aria-label={label}
                        aria-expanded={!isClosed}
                        className={`${headButton} in-data-inline:-mr-3 [&_svg]:size-5!`}
                        onClick={(event) => {
                            event.stopPropagation();
                            toggle();
                        }}
                    >
                        <ChevronUp className={isClosed ? '-rotate-180 transition-transform' : 'transition-transform'} />
                    </Button>
                </div>
            )}
            <CollapsibleContent className={foldLook}>
                <ul ref={list} className="flex flex-col gap-0.5">
                    {children}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}
