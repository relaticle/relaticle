import { Head, router, usePage } from '@inertiajs/react';
import { ChevronLeft, Ellipsis, Star } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type MouseEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { AutofillDialog } from '../../components/autofill/AutofillDialog';
import { RecordForm } from '../../components/form/RecordForm';
import { Questions } from '../../components/Questions';
import { barButton, TopbarSlot } from '../../components/PageHeading';
import { PathIcon } from '../../components/PathIcon';
import { Overview } from '../../components/record/Overview';
import { Rail, starred } from '../../components/record/Rail';
import { RecordMenu, useFavorite } from '../../components/record/RecordMenu';
import { OVERVIEW, Tabs } from '../../components/record/Tabs';
import type { RecordPage, RecordTab } from '../../components/record/types';
import { ResizeHandle } from '../../components/ResizeHandle';
import { writeAddress } from '../../lib/address';
import { openComposer } from '../../lib/composer';
import { RELATED_CHANGED, tellRelatedChanged } from '../../lib/related';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { VALUE_WRITTEN } from '../../lib/values';
import { useWindowEvent } from '../../lib/window-event';

const LIVE = ['record', 'can', 'favorite', 'details', 'highlights', 'recordInfo', 'nextTask', 'tabs', 'lateBadges', 'activity', 'related'];

export default function Show() {
    const t = useStrings();
    const page = usePage<RecordPage>().props;
    const { record, tabs, urls, icon } = page;
    const [isSheetOpen, setIsSheetOpen] = useState(false);
    const [isHeaderAway, setIsHeaderAway] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    const { open, show } = useOpenTab(tabs);

    useStacking(root);

    const read = useLiveRecord(page.communication !== undefined);
    const closeSheet = useCallback(() => setIsSheetOpen(false), []);

    // On a phone an address opens the composer, when a mailbox is connected to send from.
    const compose = (event: MouseEvent) => {
        const address = event.target instanceof Element && event.target.closest('a[href^="mailto:"]');

        if (!address || !isPhone() || !page.compose || page.compose.settingsUrl) {
            return;
        }

        event.preventDefault();
        closeSheet();
        openComposer({ to: [address.getAttribute('href')!.slice('mailto:'.length)] });
    };

    return (
        <div ref={root} className="px-4 sm:py-6 md:px-6 lg:px-8 record-split:p-0" onClick={compose}>
            <Head title={record.name} />
            <TopbarSlot>
                <a href={urls.list} className={backLook}>
                    <ChevronLeft className="size-6 sm:hidden" />
                    <PathIcon d={icon} className="size-4 max-sm:hidden" />
                    <span className="max-sm:sr-only">{t('ui.records')}</span>
                </a>
                <span className="-mr-1 -ml-2.5 text-gray-300 max-sm:hidden dark:text-gray-600" aria-hidden="true">
                    /
                </span>
                {!isHeaderAway && (
                    <span className="min-w-0 truncate sm:hidden" aria-hidden="true">
                        {record.kind}
                    </span>
                )}
                <h1 className={cn('min-w-0 truncate', !isHeaderAway && 'max-sm:sr-only')} title={record.name}>
                    {record.name}
                </h1>
                <PhoneActions page={page} />
            </TopbarSlot>
            <div className="flex flex-col sm:gap-6 record-split:min-h-[calc(100dvh-var(--topbar-height))] record-split:flex-row record-split:gap-0">
                <div className="relative record-split:w-(--record-rail-width) record-split:max-w-[calc(100%-var(--record-pane-min-width))] record-split:shrink-0 record-split:border-r record-split:border-gray-200/60 dark:record-split:border-white/10">
                    <div className="record-split:sticky record-split:top-0 record-split:max-h-[calc(100dvh-var(--topbar-height))] record-split:overflow-y-auto record-split:p-5">
                        <Rail
                            page={page}
                            sheet={{ isOpen: isSheetOpen, close: closeSheet }}
                            onHeaderLeaves={setIsHeaderAway}
                            onReadCommunication={() => router.reload({ only: ['communication'] })}
                        />
                    </div>
                    <ResizeHandle storageKey="record-rail-width" label={t('record.resize_details')} room={besideTabs} className="record-split:block" />
                </div>
                <div className="min-w-0 flex-1">
                    <Tabs
                        record={record}
                        can={page.can}
                        tabs={tabs}
                        lateBadges={page.lateBadges}
                        open={open}
                        onOpen={show}
                        overview={<Overview page={page} onTab={show} onAllDetails={() => setIsSheetOpen(true)} />}
                    />
                </div>
            </div>
            <Questions />
            <AutofillDialog url={urls.list} onStarted={read} />
            <RecordForm url={urls.list} onSaved={tellRelatedChanged} />
        </div>
    );
}

const besideTabs = (rail: HTMLElement) => rail.parentElement!.clientWidth - parseFloat(getComputedStyle(rail).getPropertyValue('--record-pane-min-width'));

// On a phone the link is a back button, and its label stays for screen readers.
const backLook =
    'touch-target relative -ml-1.5 inline-flex shrink-0 items-center gap-1.5 rounded-md px-1.5 py-0.5 font-normal text-muted-foreground transition-colors outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring max-sm:-mr-2 max-sm:-ml-3 max-sm:size-11 max-sm:justify-center max-sm:p-0';

function PhoneActions({ page }: { page: RecordPage }) {
    const t = useStrings();
    const { toggle } = useFavorite(page);
    const { isStarred } = page.favorite;

    return (
        <div className="-mr-3 ml-auto flex shrink-0 items-center sm:hidden">
            {!page.record.deleted && (
                <Button variant="ghost" aria-pressed={isStarred} aria-label={t(isStarred ? 'favorites.remove' : 'favorites.add')} className={barButton} onClick={toggle}>
                    <Star className={isStarred ? starred : undefined} />
                </Button>
            )}
            <RecordMenu
                page={page}
                trigger={
                    <Button variant="ghost" aria-label={t('record.phone.more')} className={barButton}>
                        <Ellipsis />
                    </Button>
                }
            />
        </div>
    );
}

// The address names the open tab, and a table inside it adds its page number.
function useOpenTab(tabs: RecordTab[]) {
    const { url } = usePage();
    const [open, setOpen] = useState(() => new URL(url, window.location.origin).searchParams.get('relation') ?? OVERVIEW);

    useEffect(
        () =>
            router.on('beforeUpdate', ({ detail }) => {
                const { origin, pathname, search, hash } = window.location;

                if (new URL(detail.page.url, origin).pathname === pathname) {
                    detail.page.url = `${pathname}${search}${hash}`;
                }
            }),
        [],
    );

    const show = (key: string) => {
        setOpen(key);
        writeAddress({ relation: key || null });
    };

    return { open: tabs.some((tab) => tab.key === open) ? open : OVERVIEW, show };
}

function useLiveRecord(hasCommunication: boolean) {
    const running = useRef<{ cancel: () => void } | null>(null);

    const read = () => {
        running.current?.cancel();
        router.reload({ only: hasCommunication ? [...LIVE, 'communication'] : LIVE, onCancelToken: (token) => (running.current = token), onFinish: () => (running.current = null) });
    };

    useWindowEvent(RELATED_CHANGED, read);
    useWindowEvent('record-overview-refresh', read);
    useWindowEvent(VALUE_WRITTEN, read);
    useWindowEvent('ai-write-completed', tellRelatedChanged);

    return read;
}

// The details stand beside the record only where both keep their smallest width.
function useStacking(root: React.RefObject<HTMLDivElement | null>) {
    useEffect(() => {
        const page = document.documentElement;
        const needed = window.resizableWidths['record-rail-width']!.min + parseFloat(getComputedStyle(page).getPropertyValue('--record-pane-min-width'));
        const observer = new ResizeObserver(([entry]) => page.classList.toggle('fi-record-stacked', entry !== undefined && entry.borderBoxSize[0]!.inlineSize < needed));

        observer.observe(root.current!);

        return () => {
            observer.disconnect();
            page.classList.remove('fi-record-stacked');
        };
    }, [root]);
}
