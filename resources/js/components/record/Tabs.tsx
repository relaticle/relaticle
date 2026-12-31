import { LayoutGrid } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { cn } from 'cn';
import { Tabs as TabsRoot, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Emails } from '../emails/Emails';
import { PathIcon } from '../PathIcon';
import { Meetings } from '../meetings/Meetings';
import { Activity } from './Activity';
import { RelatedTable } from './RelatedTable';
import type { RecordPage, RecordTab } from './types';

export const OVERVIEW = '';

type Props = { record: RecordPage['record']; can: RecordPage['can']; tabs: RecordTab[]; lateBadges?: Record<string, string | null>; open: string; onOpen: (key: string) => void; overview: ReactNode };

const listLook = cn(
    'w-full justify-start gap-0.5 overflow-x-auto rounded-none border-b border-gray-200/60 px-4 py-0 group-data-horizontal/tabs:h-auto record-split:pt-2 dark:border-white/10',
    // On a phone the row runs past the edge, and stays under the top bar while a long tab scrolls by.
    'phone-under-bar max-sm:z-20 max-sm:-mx-4 max-sm:w-auto max-sm:scroll-px-4 max-sm:gap-5 max-sm:bg-white max-sm:no-scrollbar max-sm:mask-[linear-gradient(to_left,transparent,#000_1.5rem)] max-sm:after:w-2 max-sm:after:shrink-0 max-sm:after:content-[""] max-sm:dark:bg-gray-900',
);

const tabLook = cn(
    'my-1.5 h-auto flex-none border-0 px-2.5 py-1 text-gray-600 focus-visible:ring-2 focus-visible:outline-none sm:hover:bg-gray-100/80 sm:data-active:bg-gray-100/80! dark:text-gray-400 dark:sm:hover:bg-white/5 dark:sm:data-active:bg-white/10! [&_svg]:text-gray-400 data-active:[&_svg]:text-foreground dark:[&_svg]:text-gray-500 dark:data-active:[&_svg]:text-foreground',
    'after:rounded-full group-data-horizontal/tabs:after:-bottom-[calc(0.375rem+1px)]',
    'max-sm:my-0 max-sm:h-11 max-sm:gap-1 max-sm:rounded-none max-sm:data-active:bg-transparent max-sm:px-0 max-sm:group-data-horizontal/tabs:after:bottom-0 max-sm:[&_svg]:hidden',
);

const overviewLook = 'sm:mr-3 sm:before:absolute sm:before:inset-y-1 sm:before:-right-2 sm:before:w-px sm:before:bg-current sm:before:opacity-15';

export function Tabs({ record, can, tabs, lateBadges, open, onOpen, overview }: Props) {
    const t = useStrings();
    const list = useRef<HTMLDivElement>(null);
    const shown = tabs.find(({ key }) => key === open);

    useOpenTabInReach(list, open);

    return (
        <TabsRoot value={open} onValueChange={onOpen} className="gap-0">
            <TabsList ref={list} variant="line" aria-label={t('ui.tabs')} className={listLook}>
                <TabsTrigger value={OVERVIEW} className={cn(tabLook, overviewLook)}>
                    <LayoutGrid />
                    {t('record.overview.label')}
                </TabsTrigger>
                {tabs.map(({ key, label, icon, badge }) => {
                    const count = badge ?? lateBadges?.[key];

                    return (
                        <TabsTrigger key={key} value={key} className={tabLook}>
                            <PathIcon d={icon} />
                            {label}
                            {count && <span className={countLook}>{count}</span>}
                        </TabsTrigger>
                    );
                })}
            </TabsList>
            <TabsContent value={OVERVIEW} keepMounted className={panelLook}>
                {overview}
            </TabsContent>
            {shown && (
                <TabsContent key={open} value={open} className={cn(panelLook, 'sm:mt-6')}>
                    {shown.table && <RelatedTable record={record} tab={shown} info={shown.table} />}
                    {shown.name === 'activities' && <Activity record={record} />}
                    {shown.name === 'emails' && <Emails record={record} tab={shown} />}
                    {shown.name === 'meetings' && <Meetings record={record} tab={shown} can={can} />}
                </TabsContent>
            )}
        </TabsRoot>
    );
}

const countLook =
    'min-w-5 rounded-md bg-gray-50 px-1.5 py-0.5 text-center text-xs/4 font-medium text-gray-600 ring-1 ring-gray-600/10 ring-inset max-sm:min-w-0 max-sm:bg-transparent max-sm:p-0 max-sm:text-sm max-sm:font-normal max-sm:text-muted-foreground max-sm:ring-0 dark:bg-gray-400/10 dark:text-gray-200 dark:ring-gray-400/20 max-sm:dark:bg-transparent max-sm:dark:text-muted-foreground';

const panelLook = 'focus-visible:ring-2 focus-visible:ring-ring';

function useOpenTabInReach(list: React.RefObject<HTMLDivElement | null>, open: string) {
    const isFirst = useRef(true);

    useEffect(() => {
        const row = list.current;
        const tab = isPhone() && row?.querySelector<HTMLElement>('[aria-selected=true]');

        if (!tab || !row) {
            return;
        }

        const above = row.parentElement!.getBoundingClientRect().top - parseFloat(getComputedStyle(row).top);

        row.scrollTo({ left: tab.offsetLeft - (row.offsetWidth - tab.offsetWidth) / 2, behavior: isFirst.current ? 'auto' : 'smooth' });

        if (!isFirst.current && above < 0) {
            window.scrollBy({ top: above });
        }

        isFirst.current = false;
    }, [list, open]);
}
