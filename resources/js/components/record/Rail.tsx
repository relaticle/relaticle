import { ArrowRightLeft, ClipboardCheck, Ellipsis, FileText, Lock, Mail, Phone, Sparkles, SquarePen, Star, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetFooter } from '@/components/ui/sheet';
import { openAutofill } from '../../lib/autofill';
import { openComposer } from '../../lib/composer';
import { openForm } from '../../lib/record-form';
import { fieldUrl, saveField } from '../../lib/record-field';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellProblem } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { ButtonLink } from '../ButtonLink';
import { MoveTo, type Place } from '../MoveTo';
import { SheetBar } from '../SheetBar';
import { RecordChip, RecordTile } from '../table/RecordChip';
import { askToRestore } from './changes';
import { EditableLine } from './EditableLine';
import { DetailValue, Line } from './Entry';
import { Section, Skeleton, sectionLook } from './layout';
import { RecordMenu, useFavorite } from './RecordMenu';
import type { Detail, RecordPage } from './types';

const SHOWN_DETAILS = 8;

type Props = { page: RecordPage; sheet: { isOpen: boolean; close: () => void }; onHeaderLeaves: (isAway: boolean) => void; onReadCommunication: () => void };

export function Rail({ page, sheet, onHeaderLeaves, onReadCommunication }: Props) {
    const isPhone = useIsPhone();
    const sections = <Sections page={page} isInSheet={isPhone} onReadCommunication={onReadCommunication} />;

    if (isPhone) {
        return (
            <>
                <PhoneHeader page={page} onLeaves={onHeaderLeaves} />
                {page.record.deleted ? <Deleted page={page} /> : <QuickActions page={page} />}
                <DetailsSheet page={page} sheet={sheet}>
                    {sections}
                </DetailsSheet>
            </>
        );
    }

    return (
        <div className="flex flex-col gap-6">
            <NameRow page={page} />
            <QuickActions page={page} />
            {sections}
        </div>
    );
}

// The phone's top bar says what kind of record this is while this header is in view, and the name once it has scrolled away.
function PhoneHeader({ page: { record, icon }, onLeaves }: { page: RecordPage; onLeaves: Props['onHeaderLeaves'] }) {
    const header = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const observer = new IntersectionObserver(([entry]) => onLeaves(!entry?.isIntersecting));

        observer.observe(header.current!);

        return () => observer.disconnect();
    }, [onLeaves]);

    return (
        <div ref={header} className="flex items-center gap-3 py-3">
            <RecordTile image={record.image} icon={icon} shape={record.shape} size="xl" />
            <div className="min-w-0">
                <p className="line-clamp-2 text-xl/6 font-semibold wrap-break-word">{record.name}</p>
                {record.phoneLine && <p className="mt-0.5 truncate text-sm/5 text-muted-foreground">{record.phoneLine}</p>}
            </div>
        </div>
    );
}

function Deleted({ page }: { page: RecordPage }) {
    const t = useStrings();

    return (
        <div className="mb-2 flex items-center justify-between gap-3 rounded-xl bg-danger-50 py-1 pr-2 pl-4 dark:bg-danger-400/10">
            <p className="text-base/6 text-danger-700 dark:text-danger-400">{t('record.phone.deleted')}</p>
            {page.can.restore && (
                <Button variant="outline" className="h-11" onClick={() => askToRestore(page, t)}>
                    {t('ui.restore')}
                </Button>
            )}
        </div>
    );
}

export const starred = 'fill-warning-400 text-warning-500!';

function NameRow({ page }: { page: RecordPage }) {
    const t = useStrings();
    const { record, can, favorite, icon } = page;
    const { toggle } = useFavorite(page);
    const starLabel = t(favorite.isStarred ? 'favorites.remove' : 'favorites.add');

    return (
        <div className="flex items-center gap-4">
            <dl className="min-w-0 flex-1 text-lg font-semibold">
                <dt className="sr-only">{t('ui.name')}</dt>
                <dd>
                    <RecordChip name={record.name} image={record.image} icon={icon} shape={record.shape} size="lg" />
                </dd>
            </dl>
            <div className="flex shrink-0 items-center gap-3">
                {!record.deleted && (
                    <Button variant="ghost" size="icon" title={starLabel} aria-label={starLabel} aria-pressed={favorite.isStarred} className="-mx-2" onClick={toggle}>
                        <Star className={favorite.isStarred ? starred : 'text-gray-400 dark:text-gray-500'} />
                    </Button>
                )}
                {can.update && (
                    <Button variant="outline" onClick={() => openForm({ entity: record.entity, record: record.id })}>
                        <SquarePen />
                        {t('ui.edit')}
                    </Button>
                )}
                <RecordMenu
                    page={page}
                    trigger={
                        <Button variant="outline" aria-label={t('ui.actions')}>
                            <Ellipsis />
                        </Button>
                    }
                />
            </div>
        </div>
    );
}

const quickLook =
    'max-sm:h-14 max-sm:min-w-0 max-sm:flex-col max-sm:gap-1 max-sm:rounded-xl max-sm:border-0 max-sm:bg-gray-100 max-sm:px-1 max-sm:text-foreground max-sm:active:bg-gray-200 dark:max-sm:bg-white/5 dark:max-sm:active:bg-white/10 max-sm:[&_svg]:size-5! max-sm:[&_svg]:text-gray-700! dark:max-sm:[&_svg]:text-gray-200!';

// One word stands under each icon on a phone, because an icon alone does not say what it does.
const Word = ({ children }: { children: string }) => <span className="max-w-full truncate text-xs/4 sm:hidden">{children}</span>;

function QuickActions({ page }: { page: RecordPage }) {
    const t = useStrings();
    const { record, can, compose } = page;
    const composing = (
        <>
            <Mail />
            <span className="max-sm:sr-only">{t('ui.compose')}</span>
            <Word>{t('record.phone.email')}</Word>
        </>
    );
    const action = (Icon: LucideIcon, label: string, word: string, run: () => void) => (
        <Button variant="outline" title={label} aria-label={label} className={quickLook} onClick={run}>
            <Icon />
            <Word>{word}</Word>
        </Button>
    );

    return (
        <div className="flex gap-3 max-sm:grid max-sm:auto-cols-fr max-sm:grid-flow-col max-sm:gap-2 max-sm:pb-2">
            {can.update && <Move page={page} />}
            {record.call && (
                <ButtonLink variant="outline" href={record.call} className={`${quickLook} sm:hidden`}>
                    <Phone />
                    <Word>{t('record.phone.call')}</Word>
                </ButtonLink>
            )}
            {compose?.settingsUrl && (
                <ButtonLink variant="outline" href={compose.settingsUrl} className={quickLook}>
                    {composing}
                </ButtonLink>
            )}
            {compose && !compose.settingsUrl && (
                <Button variant="outline" className={quickLook} onClick={() => openComposer()}>
                    {composing}
                </Button>
            )}
            {can.createNote && action(FileText, t('record.actions.new_note'), t('record.phone.note'), () => openForm({ entity: 'note', owner: record }))}
            {can.createTask && action(ClipboardCheck, t('record.actions.new_task'), t('record.phone.task'), () => openForm({ entity: 'task', owner: record }))}
            {can.autofill && action(Sparkles, t('ui.autofill'), t('record.phone.autofill'), () => openAutofill({ record: record.id }))}
        </div>
    );
}

// Moves the record to another stage without opening its form.
function Move({ page: { record, highlights } }: { page: RecordPage }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const bar = highlights.find((highlight) => typeof highlight !== 'string' && highlight.cell.steps);
    const { cell, field, seen } = typeof bar === 'object' ? bar : {};
    const stages = cell?.steps ?? [];
    const current = stages.find((stage) => stage.current);

    if (stages.length === 0 || !field || !seen) {
        return null;
    }

    const move = async (to: Place, held: string, from?: Place) => {
        setIsOpen(false);

        try {
            const now = await saveField(fieldUrl(record.url, field), to.id, held);

            if (now !== null) {
                showToast({ status: 'success', title: t('move_to.moved', { column: to.label }), action: from && { label: t('ui.undo'), run: () => void move(from, now) } });
            }
        } catch (failure) {
            tellProblem(failure);
        }
    };

    return (
        <>
            <Button variant="outline" aria-label={t('move_to.label')} aria-haspopup="dialog" className={`${quickLook} sm:hidden`} onClick={() => setIsOpen(true)}>
                <ArrowRightLeft />
                <Word>{t('record.phone.move')}</Word>
            </Button>
            {isOpen && <MoveTo places={stages} current={current?.id ?? null} onPick={(stage) => void move(stage, seen, current)} onClose={() => setIsOpen(false)} />}
        </>
    );
}

function DetailsSheet({ page: { record, can }, sheet: { isOpen, close }, children }: { page: RecordPage; sheet: Props['sheet']; children: ReactNode }) {
    const t = useStrings();
    const hasValueMenu = useRef(false);

    // The Escape or the tap that closes the menu of a value must not reach the sheet as well.
    useWindowEvent<boolean>('value-menu', (hasMenu) => {
        if (hasMenu) {
            hasValueMenu.current = true;
        } else {
            setTimeout(() => (hasValueMenu.current = false));
        }
    });

    return (
        <Sheet open={isOpen} onOpenChange={(open, details) => (hasValueMenu.current ? details.cancel() : !open && close())}>
            <SheetContent
                side="bottom"
                showCloseButton={false}
                aria-label={t('record.sections.details')}
                className="max-h-[92dvh] gap-0 overflow-y-auto overscroll-contain rounded-t-2xl px-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] has-data-[slot=sheet-footer]:pb-0"
            >
                <SheetBar title={t('record.sections.details')} onClose={close} className="-mx-2" />
                {children}
                {can.update && !record.deleted && (
                    <SheetFooter className="sticky bottom-0 -mx-2 mt-1 bg-popover px-4 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                        <Button
                            className="h-11"
                            onClick={() => {
                                close();
                                openForm({ entity: record.entity, record: record.id });
                            }}
                        >
                            {t('record.phone.edit')}
                        </Button>
                    </SheetFooter>
                )}
            </SheetContent>
        </Sheet>
    );
}

function Sections({ page, isInSheet, onReadCommunication }: { page: RecordPage; isInSheet: boolean; onReadCommunication: () => void }) {
    const t = useStrings();
    const { can, lock, details, recordInfo, hasEmail, communication } = page;
    const lines = (all: Detail[]) => (
        <dl className="grid gap-3">
            {all.map((detail) => (
                <Line key={detail.name} label={detail.label} icon={detail.icon}>
                    <DetailValue detail={detail} palettes={details.palettes} isFolded={!isInSheet} />
                </Line>
            ))}
        </dl>
    );
    // On a phone the whole form opens, because a thumb needs more room than one line.
    const editors = (all: Detail[]) => (
        <dl className="grid gap-3">
            {all.map((detail) => (
                <EditableLine key={detail.name} detail={detail} palettes={details.palettes} page={page} />
            ))}
        </dl>
    );
    const fields = (
        <>
            {lock && (
                <p className="mb-3 flex items-start gap-2 text-sm text-muted-foreground">
                    <Lock className="mt-0.5 size-4 shrink-0" />
                    {lock}
                </p>
            )}
            <Details fields={details.fields} lines={can.update && !isInSheet ? editors : lines} />
        </>
    );

    return (
        <>
            {isInSheet ? (
                <div className={cn(sectionLook, 'border-t-0 max-sm:pt-0')}>{fields}</div>
            ) : (
                <Section heading={t('record.sections.details')} remembers="record-details">
                    {fields}
                </Section>
            )}
            {hasEmail && (
                <Section heading={t('communication')} startsClosed onOpen={communication ? undefined : onReadCommunication}>
                    {communication ? lines(communication) : <Skeleton rows={3} />}
                </Section>
            )}
            <Section heading={t('record.sections.record_info')} startsClosed>
                {lines(recordInfo)}
            </Section>
        </>
    );
}

function Details({ fields, lines }: { fields: Detail[]; lines: (fields: Detail[]) => ReactNode }) {
    const t = useStrings();
    const [showsAll, setShowsAll] = useState(false);

    return (
        <>
            {lines(showsAll ? fields : fields.slice(0, SHOWN_DETAILS))}
            {fields.length > SHOWN_DETAILS && (
                <button
                    type="button"
                    tabIndex={0}
                    aria-expanded={showsAll}
                    className="mt-3 rounded-sm text-sm font-medium text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11 tablet:min-h-11"
                    onClick={() => setShowsAll(!showsAll)}
                >
                    {t(showsAll ? 'record.show_less' : 'record.view_all')}
                </button>
            )}
        </>
    );
}
