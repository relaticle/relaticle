import { LayoutGrid } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, type KeyboardEvent, type ReactNode } from 'react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Stack } from './layout';
import type { RecordTab } from './types';

declare global {
    interface Window {
        showOpenTab?: () => void;
    }
}

export const OVERVIEW = '';

type Props = { tabs: RecordTab[]; lateBadges?: Record<string, string | null>; open: string; isLoading: boolean; onOpen: (key: string) => void; overview: ReactNode };

const tabId = (key: string) => `record-tab-${key || 'overview'}`;
const panelId = (key: string) => (key === OVERVIEW ? 'record-overview' : 'record-tab-panel');

export function Tabs({ tabs, lateBadges, open, isLoading, onOpen, overview }: Props) {
    const t = useStrings();

    useEffect(() => window.showOpenTab?.(), [open]);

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
                <div role="tabpanel" id={panelId('open')} aria-labelledby={open === OVERVIEW ? undefined : tabId(open)} tabIndex={0} className={`fi-sc-tabs-tab ${open === OVERVIEW ? '' : 'fi-active'}`}>
                    <LivewireTab isHidden={isLoading} />
                </div>
            </div>
        </Stack>
    );
}

/** The open tab is a Livewire table the layout draws beside React. It moves here and stays alive. */
function LivewireTab({ isHidden }: { isHidden: boolean }) {
    const place = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const tab = document.getElementById('company-tab');

        if (tab) {
            place.current?.append(tab);
        }
    }, []);

    return <div ref={place} hidden={isHidden} />;
}
