import { ClipboardCheck, Ellipsis, FileText, Mail, Sparkles, SquarePen, Star, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { openRowAction } from '../../lib/record-dialogs';
import { askToRestore } from './changes';
import { openForm } from '../../lib/record-form';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';
import { SheetBar } from '../SheetBar';
import { RecordChip } from '../table/RecordChip';
import { Button, MenuButton } from '../ui';
import { DetailEntry } from './Entry';
import { Section, Skeleton, Stack } from './layout';
import { useFavorite } from './RecordMenu';
import type { CompanyPage, Detail } from './types';

const SHOWN_DETAILS = 8;
const RAIL_SECTION = 'fi-record-rail-section';

export type MenuState = { isOpen: boolean; toggle: (anchor: HTMLElement) => void };
type Props = { page: CompanyPage; menu: MenuState; sheet: { isOpen: boolean; close: () => void }; onReadCommunication: () => void };

export function Rail({ page, menu, sheet, onReadCommunication }: Props) {
    const { company, can } = page;
    const t = useStrings();

    return (
        <Stack>
            <Stack className="lg:fi-grid-cols">
                <PhoneHeader page={page} />
                {company.deleted && (
                    <div className="fi-phone-record-deleted fi-sc-flex fi-from-default">
                        <div className="fi-growable">
                            <p className="fi-sc-text">{t('record.phone.deleted')}</p>
                        </div>
                        {can.restore && <Button onClick={() => askToRestore(page, t)}>{t('ui.restore')}</Button>}
                    </div>
                )}
                <NameRow page={page} menu={menu} />
                <QuickActions page={page} />
                <DetailsSheet page={page} sheet={sheet} onReadCommunication={onReadCommunication} />
            </Stack>
        </Stack>
    );
}

// The phone's top bar says "Company" while this header is in view, and the name once it has scrolled away.
function PhoneHeader({ page: { company, icon } }: { page: CompanyPage }) {
    const header = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const observer = new IntersectionObserver(([entry]) => document.documentElement.toggleAttribute('data-record-named', !entry?.isIntersecting));

        observer.observe(header.current!);

        return () => observer.disconnect();
    }, []);

    return (
        <div ref={header} className="fi-phone-record-header">
            <RecordChip name={company.name} image={company.image} icon={icon} shape="rounded" size="lg" />
            {company.phoneLine && <p className="fi-phone-record-line">{company.phoneLine}</p>}
        </div>
    );
}

export const starred = 'fill-warning-400 text-warning-500';

function NameRow({ page, menu }: { page: CompanyPage; menu: MenuState }) {
    const t = useStrings();
    const { company, can, favorite, icon } = page;
    const { toggle } = useFavorite(page);
    const starLabel = t(favorite.isStarred ? 'favorites.remove' : 'favorites.add');

    return (
        <div className="fi-record-header fi-sc-flex fi-from-default fi-vertical-align-center">
            <div className="fi-growable">
                <div className="fi-in-entry">
                    <div className="fi-in-entry-label fi-sr-only" role="term">
                        {t('ui.name')}
                    </div>
                    <div className="fi-in-entry-content-col">
                        <div className="fi-in-entry-content-ctn" role="definition">
                            <div className="fi-in-entry-content">
                                <div className="fi-in-text-item fi-size-lg fi-font-semibold fi-record-title fi-in-text fi-wrapped">
                                    <RecordChip name={company.name} image={company.image} icon={icon} shape="rounded" size="lg" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div>
                <div className="fi-record-rail-actions fi-sc-actions">
                    <div className="fi-ac">
                        {!company.deleted && (
                            <button type="button" title={starLabel} aria-label={starLabel} aria-pressed={favorite.isStarred} className="fi-ac-link-action fi-link fi-size-sm" onClick={toggle}>
                                <Star className={`fi-icon fi-size-sm ${favorite.isStarred ? starred : ''}`} />
                            </button>
                        )}
                        {can.update && (
                            <Button icon={SquarePen} onClick={() => openForm({ entity: 'company', record: company.id })}>
                                {t('ui.edit')}
                            </Button>
                        )}
                        <MenuButton icon={Ellipsis} isOpen={menu.isOpen} aria-label={t('ui.actions')} onClick={(event) => menu.toggle(event.currentTarget)} />
                    </div>
                </div>
            </div>
        </div>
    );
}

function QuickActions({ page: { company, can, compose } }: { page: CompanyPage }) {
    const t = useStrings();
    const action = (icon: LucideIcon, label: string, phoneLabel: string, run: () => void) => <Button icon={icon} title={label} aria-label={label} data-phone-label={phoneLabel} onClick={run} />;

    return (
        <div className="fi-record-rail-quick-actions fi-sc-actions">
            <div className="fi-ac">
                {compose?.settingsUrl && (
                    <a href={compose.settingsUrl} className="fi-btn fi-size-sm" data-phone-label={t('record.phone.email')}>
                        <Mail className="fi-icon fi-size-sm" />
                        {t('ui.compose')}
                    </a>
                )}
                {compose && !compose.settingsUrl && (
                    <Button icon={Mail} data-composes data-phone-label={t('record.phone.email')} onClick={() => window.Livewire?.dispatch('composer:open')}>
                        {t('ui.compose')}
                    </Button>
                )}
                {can.createNote && action(FileText, t('record.actions.new_note'), t('record.phone.note'), () => openForm({ entity: 'note', company: company.id }))}
                {can.createTask && action(ClipboardCheck, t('record.actions.new_task'), t('record.phone.task'), () => openForm({ entity: 'task', company: company.id }))}
                {can.autofill && action(Sparkles, t('ui.autofill'), t('record.phone.autofill'), () => openRowAction('autofill', company.id))}
            </div>
        </div>
    );
}

function DetailsSheet({ page, sheet, onReadCommunication }: Pick<Props, 'page' | 'sheet' | 'onReadCommunication'>) {
    const t = useStrings();
    const root = useRef<HTMLDivElement>(null);
    const hasValueMenu = useRef(false);
    const { isOpen, close } = sheet;
    const { company, can, details, recordInfo, hasEmail, communication } = page;

    // The Escape or the tap that closes the menu of a value must not reach the sheet as well.
    useWindowEvent<boolean>('value-menu', (hasMenu) => {
        if (hasMenu) {
            hasValueMenu.current = true;
        } else {
            setTimeout(() => (hasValueMenu.current = false));
        }
    });
    useWindowEvent('phone-details-close', close);

    useEffect(() => {
        const element = root.current!;

        if (!isOpen) {
            return;
        }

        const escaped = (event: globalThis.KeyboardEvent) => event.key === 'Escape' && !hasValueMenu.current && close();

        element.querySelector<HTMLElement>('.fi-sheet-bar button')?.focus();
        element.addEventListener('sheet-close', close);
        window.addEventListener('keydown', escaped);

        return () => {
            element.removeEventListener('sheet-close', close);
            window.removeEventListener('keydown', escaped);
        };
    }, [isOpen, close]);

    const keepFocus = (event: KeyboardEvent) => {
        if (!isOpen || event.key !== 'Tab') {
            return;
        }

        const stops = [...root.current!.querySelectorAll<HTMLElement>('a[href], button, [tabindex="0"]')].filter((stop) => stop.checkVisibility({ visibilityProperty: true }));
        const [first, last] = [stops[0], stops.at(-1)];

        if (document.activeElement === (event.shiftKey ? first : last)) {
            event.preventDefault();
            (event.shiftKey ? last : first)?.focus();
        }
    };

    const line = (detail: Detail) => <DetailEntry key={detail.name} detail={detail} palettes={details.palettes} isInline />;

    return (
        <div
            ref={root}
            data-sheet="react"
            data-open={isOpen || undefined}
            className="fi-record-details-sheet"
            {...(isOpen && isPhone() ? { role: 'dialog', 'aria-modal': true, 'aria-label': t('record.sections.details') } : {})}
            onKeyDown={keepFocus}
        >
            <Stack>
                <SheetBar title={t('record.sections.details')} onClose={close} />
                <Section heading={t('record.sections.details')} className={RAIL_SECTION} remembers="record-details">
                    <Details lines={details.fields.map(line)} />
                </Section>
                {hasEmail && (
                    <Section heading={t('communication')} className={RAIL_SECTION} startsClosed onOpen={communication ? undefined : onReadCommunication}>
                        {communication ? <Stack className="fi-sc-dense">{communication.map(line)}</Stack> : <Skeleton rows={3} />}
                    </Section>
                )}
                <Section heading={t('record.sections.record_info')} className={RAIL_SECTION} startsClosed isDense>
                    {recordInfo.map(line)}
                </Section>
                {can.update && !company.deleted && (
                    <div className="fi-sheet-footer">
                        <Button
                            tone="primary"
                            className="w-full"
                            onClick={() => {
                                close();
                                openForm({ entity: 'company', record: company.id });
                            }}
                        >
                            {t('record.phone.edit')}
                        </Button>
                    </div>
                )}
            </Stack>
        </div>
    );
}

function Details({ lines }: { lines: React.ReactNode[] }) {
    const t = useStrings();
    const [showsAll, setShowsAll] = useState(false);

    return (
        <Stack className="fi-sc-dense">
            {(showsAll ? lines : lines.slice(0, SHOWN_DETAILS)).concat(
                lines.length > SHOWN_DETAILS ? (
                    <button key="toggle" type="button" className="fi-record-details-toggle" aria-expanded={showsAll} onClick={() => setShowsAll(!showsAll)}>
                        {t(showsAll ? 'record.show_less' : 'record.view_all')}
                    </button>
                ) : (
                    []
                ),
            )}
        </Stack>
    );
}
