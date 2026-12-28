import { LayoutGrid } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, type KeyboardEvent, type ReactNode } from 'react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Meetings } from '../meetings/Meetings';
import { Activity } from './Activity';
import { Stack } from './layout';
import { RelatedTable } from './RelatedTable';
import type { CompanyPage, RecordTab } from './types';

declare global {
    interface Window {
        showOpenTab?: () => void;
    }
}

export const OVERVIEW = '';

export const isReact = ({ name, table }: RecordTab) => table !== null || name === 'activities' || name === 'meetings';

type Props = { company: CompanyPage['company']; can: CompanyPage['can']; tabs: RecordTab[]; lateBadges?: Record<string, string | null>; open: string; isLoading: boolean; onOpen: (key: string) => void; overview: ReactNode };

const tabId = (key: string) => `record-tab-${key || 'overview'}`;
const panelId = (key: string) => (key === OVERVIEW ? 'record-overview' : 'record-tab-panel');

export function Tabs({ company, can, tabs, lateBadges, open, isLoading, onOpen, overview }: Props) {
    const t = useStrings();
    const shown = tabs.find(({ key }) => key === open);

    useEffect(() => void window.showOpenTab?.(), [open]);

    const move = (event: KeyboardEvent<HTMLDivElement>) => {
        const all = [...event.currentTarget.querySelectorAll<HTMLElement>('[role=tab]')];
        const at = all.indexOf(event.target as HTMLElement);
        const step = document.dir === 'rtl' ? -1 : 1;
        const next = { ArrowLeft: at - step, ArrowRight: at + step, Home: 0, End: all.length - 1 }[event.key];

        if (next !== undefined) {
            event.preventDefault();
            all.at(next % all.length)?.focus();
        }
    };

    const tab = (key: string, label: string, icon: ReactNode, badge?: string | null) => (
        <button
            key={key}
            type="button"
            role="tab"
            id={tabId(key)}
            aria-controls={panelId(key)}
            aria-selected={open === key}
            tabIndex={open === key ? 0 : -1}
            className={`fi-tabs-item ${key === OVERVIEW ? 'fi-record-overview-tab' : ''} ${open === key ? 'fi-active' : ''}`}
            onClick={() => onOpen(key)}
        >
            {icon}
            <span className="fi-tabs-item-label">{label}</span>
            {badge && (
                <span className="fi-badge fi-size-sm">
                    <span className="fi-badge-label-ctn">
                        <span className="fi-badge-label">{badge}</span>
                    </span>
                </span>
            )}
        </button>
    );

    return (
        <Stack>
            <div className="fi-sc-tabs">
                <div className="fi-tabs">
                    <div role="tablist" aria-label={t('ui.tabs')} className="fi-sc-tabs-tablist" onKeyDown={move}>
                        {tab(OVERVIEW, t('record.overview.label'), <LayoutGrid className="fi-icon fi-size-md" />)}
                        {tabs.map(({ key, label, icon, badge }) => tab(key, label, <PathIcon d={icon} className="lucide fi-icon fi-size-md" />, badge ?? lateBadges?.[key]))}
                    </div>
                </div>
                <div role="tabpanel" id={panelId(OVERVIEW)} aria-labelledby={tabId(OVERVIEW)} tabIndex={0} className={`fi-record-overview-tab fi-sc-tabs-tab ${open === OVERVIEW ? 'fi-active' : ''}`}>
                    {overview}
                </div>
                {shown && isReact(shown) && (
                    <div role="tabpanel" id={panelId(open)} aria-labelledby={tabId(open)} tabIndex={0} className="fi-sc-tabs-tab fi-active">
                        {shown.table && <RelatedTable key={open} company={company} tab={shown} info={shown.table} />}
                        {shown.name === 'activities' && <Activity company={company} />}
                        {shown.name === 'meetings' && <Meetings company={company} tab={shown} can={can} />}
                    </div>
                )}
                <LivewireTab open={shown && isReact(shown) ? OVERVIEW : open} isLoading={isLoading} />
            </div>
        </Stack>
    );
}

// Livewire keeps a child only while it sits inside its parent's element, so the hidden page moves here whole, with its
// dialogs. They open over the overview as well, which is why this place is never hidden.
function LivewireTab({ open, isLoading }: { open: string; isLoading: boolean }) {
    const place = useRef<HTMLDivElement>(null);
    const panel = open === OVERVIEW ? {} : { role: 'tabpanel', 'aria-labelledby': tabId(open), 'aria-busy': isLoading, tabIndex: 0, className: 'fi-sc-tabs-tab fi-active' };

    useLayoutEffect(() => {
        const page = document.querySelector('[data-record-dialogs]');

        if (page) {
            place.current?.append(page);
        }
    }, []);

    return <div ref={place} id={panelId('open')} {...panel} />;
}
