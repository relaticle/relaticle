import { Head, router, usePage } from '@inertiajs/react';
import { ChevronLeft, Ellipsis, Star } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AutofillDialog } from '../../components/autofill/AutofillDialog';
import { RecordForm } from '../../components/form/RecordForm';
import { Questions } from '../../components/Questions';
import { TopbarSlot } from '../../components/PageHeading';
import { PathIcon } from '../../components/PathIcon';
import { Stack } from '../../components/record/layout';
import { Overview } from '../../components/record/Overview';
import { Rail, starred } from '../../components/record/Rail';
import { RailHandle } from '../../components/record/RailHandle';
import { RecordMenu, useFavorite } from '../../components/record/RecordMenu';
import { isReact, OVERVIEW, Tabs } from '../../components/record/Tabs';
import type { CompanyPage, RecordTab } from '../../components/record/types';
import { writeAddress } from '../../lib/address';
import { showLivewireTab } from '../../lib/record-dialogs';
import { RELATED_CHANGED, tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';

const LIVE = ['company', 'can', 'favorite', 'details', 'highlights', 'recordInfo', 'nextTask', 'tabs', 'lateBadges', 'activity', 'related'];

export default function Show() {
    const t = useStrings();
    const page = usePage<CompanyPage>().props;
    const { company, tabs, urls, icon } = page;
    const [menuAnchor, setMenuAnchor] = useState<HTMLElement | null>(null);
    const [sheetOpener, setSheetOpener] = useState<HTMLElement | null>(null);
    const layout = useRef<HTMLDivElement>(null);
    const { open, isLoading, show } = useOpenTab(tabs);

    useStacking(layout);

    const read = useLiveRecord(page.communication !== undefined);

    const closeSheet = useCallback(() => {
        setSheetOpener((opener) => {
            requestAnimationFrame(() => opener?.isConnected && opener.focus());

            return null;
        });
    }, []);
    const saved = () => {
        tellRelatedChanged();
        window.Livewire?.dispatch('related-record-created');
    };
    const toggleMenu = (anchor: HTMLElement) => setMenuAnchor(menuAnchor ? null : anchor);

    return (
        <div className={`fi-page fi-resource-view-record-page fi-resource-companies fi-resource-record-${company.id} fi-record-page`}>
            <Head title={company.name} />
            <TopbarSlot>
                <a href={urls.list} className="fi-record-breadcrumb-link">
                    <ChevronLeft className="fi-icon fi-size-md fi-record-breadcrumb-back" />
                    <PathIcon d={icon} className="lucide fi-icon fi-size-md fi-record-breadcrumb-icon" />
                    <span className="fi-record-breadcrumb-label">{t('ui.records')}</span>
                </a>
                <span className="fi-record-breadcrumb-separator" aria-hidden="true">
                    /
                </span>
                <span className="fi-phone-record-kind" aria-hidden="true">
                    {company.kind}
                </span>
                <h1 className="fi-topbar-page-title" title={company.name}>
                    {company.name}
                </h1>
                <PhoneActions page={page} isMenuOpen={menuAnchor !== null} onMenu={toggleMenu} />
            </TopbarSlot>
            <div className="fi-page-header-main-ctn">
                <div className="fi-page-main">
                    <div className="fi-page-content">
                        <Stack>
                            <div ref={layout} className="fi-record-layout fi-sc-flex fi-from-xl">
                                <div>
                                    <div className="fi-record-rail">
                                        <Rail
                                            page={page}
                                            menu={{ isOpen: menuAnchor !== null, toggle: toggleMenu }}
                                            sheet={{ isOpen: sheetOpener !== null, close: closeSheet }}
                                            onReadCommunication={() => router.reload({ only: ['communication'] })}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <RailHandle />
                                </div>
                                <div className="fi-growable">
                                    <div className="fi-record-pane">
                                        <Tabs
                                            company={company}
                                            can={page.can}
                                            tabs={tabs}
                                            lateBadges={page.lateBadges}
                                            open={open}
                                            isLoading={isLoading}
                                            onOpen={show}
                                            overview={<Overview page={page} onTab={show} onAllDetails={setSheetOpener} />}
                                        />
                                    </div>
                                </div>
                            </div>
                        </Stack>
                    </div>
                </div>
            </div>
            {menuAnchor && <RecordMenu page={page} anchor={menuAnchor} onClose={() => setMenuAnchor(null)} />}
            <Questions />
            <AutofillDialog url={urls.list} onStarted={read} />
            <RecordForm url={urls.list} onSaved={saved} />
        </div>
    );
}

function PhoneActions({ page, isMenuOpen, onMenu }: { page: CompanyPage; isMenuOpen: boolean; onMenu: (anchor: HTMLElement) => void }) {
    const t = useStrings();
    const { toggle } = useFavorite(page);
    const { isStarred } = page.favorite;

    return (
        <div className="fi-phone-heading-end sm:hidden">
            {!page.company.deleted && (
                <button type="button" aria-pressed={isStarred} aria-label={t(isStarred ? 'favorites.remove' : 'favorites.add')} className="fi-phone-bar-btn" onClick={toggle}>
                    <Star className={`fi-icon fi-size-md ${isStarred ? starred : ''}`} />
                </button>
            )}
            <button type="button" aria-haspopup="menu" aria-expanded={isMenuOpen} aria-label={t('record.phone.more')} className="fi-phone-bar-btn" onClick={(event) => onMenu(event.currentTarget)}>
                <Ellipsis className="fi-icon fi-size-md" />
            </button>
        </div>
    );
}

// The address names the open tab, and a table inside it adds its page number.
function useOpenTab(tabs: RecordTab[]) {
    const { url } = usePage();
    const [open, setOpen] = useState(() => new URL(url, window.location.origin).searchParams.get('relation') ?? OVERVIEW);
    const [isLoading, setIsLoading] = useState(false);
    const latest = useRef(open);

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

    const isReactKey = (key: string) => tabs.some((tab) => tab.key === key && isReact(tab));

    // Livewire takes the name of a tab it does not draw out of the address.
    useEffect(() => {
        const write = () => isReactKey(latest.current) && setTimeout(() => writeAddress({ relation: latest.current }));

        write();
        document.addEventListener('livewire:initialized', write);

        return () => document.removeEventListener('livewire:initialized', write);
    }, []);

    const show = (key: string) => {
        latest.current = key;
        setOpen(key);
        setIsLoading(key !== OVERVIEW && !isReactKey(key));
        void showLivewireTab(isReactKey(key) ? null : key || null).finally(() => {
            if (latest.current === key) {
                writeAddress({ relation: key || null });
                setIsLoading(false);
            }
        });
    };

    return { open: tabs.some((tab) => tab.key === open) ? open : OVERVIEW, isLoading, show };
}

function useLiveRecord(hasCommunication: boolean) {
    const running = useRef<{ cancel: () => void } | null>(null);

    const read = () => {
        running.current?.cancel();
        router.reload({ only: hasCommunication ? [...LIVE, 'communication'] : LIVE, onCancelToken: (token) => (running.current = token), onFinish: () => (running.current = null) });
    };

    useWindowEvent(RELATED_CHANGED, read);
    useWindowEvent('record-overview-refresh', read);
    useWindowEvent('value-written', read);
    useWindowEvent('favorites-updated', () => router.reload({ only: ['favorite'] }));

    return read;
}

function useStacking(layout: React.RefObject<HTMLDivElement | null>) {
    useEffect(() => {
        const page = document.documentElement;
        const main = layout.current?.closest('.fi-main-ctn');
        const needed = window.resizableWidths['record-rail-width']!.min + parseFloat(getComputedStyle(page).getPropertyValue('--record-pane-min-width'));
        const observer = new ResizeObserver(([entry]) => page.classList.toggle('fi-record-stacked', entry !== undefined && entry.contentRect.width < needed));

        if (main) {
            observer.observe(main);
        }

        return () => {
            observer.disconnect();
            page.classList.remove('fi-record-stacked');
        };
    }, [layout]);
}
