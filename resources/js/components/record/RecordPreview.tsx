import { Dialog as DialogPrimitive } from '@base-ui/react/dialog';
import { ChevronDown, ChevronUp, Maximize2, Sparkles, X, type LucideIcon } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Sheet, SheetClose, SheetTitle } from '@/components/ui/sheet';
import { openAutofill } from '../../lib/autofill';
import { useRelated } from '../../lib/related';
import { OwnStrings, useStrings, type Strings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';
import { ButtonLink } from '../ButtonLink';
import { RecordChip } from '../table/RecordChip';
import { Skeleton } from './layout';
import { LoadFailed } from './Message';
import { Overview, type OverviewPage } from './Overview';
import { OVERVIEW, Tabs } from './Tabs';
import type { RecordPage } from './types';

// The position is null for a record opened from somewhere without an order, such as a board.
export type Previewed = { id: string; position: number | null };

type Page = OverviewPage & Pick<RecordPage, 'tabs' | 'lateBadges'>;
type Place = { position: number; previous: string | null; next: string | null; label: string };
type Preview = { page: Page; place: Place | null; strings: Strings };

type Props = { shown: Previewed; listUrl: string; icon: string; onMove: (shown: Previewed) => void; onClose: (isLeaving: boolean) => void };

// The list behind the preview stays in use, so only a click on the page itself closes it.
const KEEPS_OPEN = '[data-preview-trigger], [role=dialog], [role=alertdialog], [role=menu], [role=listbox], [data-slot^=toast], [data-composer-window], .fi-modal, .fi-no';

export function RecordPreview({ shown, listUrl, icon, onMove, onClose }: Props) {
    const t = useStrings();
    const panel = useRef<HTMLDivElement>(null);
    const url = useMemo(() => {
        const query = new URLSearchParams(window.location.search);

        if (shown.position !== null) {
            query.set('position', String(shown.position));
        }

        return `${listUrl}/table/${shown.id}/preview?${query}`;
    }, [listUrl, shown]);
    const { answer, status, read } = useRelated<Preview>(url);

    useWindowEvent('record-overview-refresh', read);

    const close = (open: boolean, details: DialogPrimitive.Root.ChangeEventDetails) => {
        const isKept = details.reason === 'focus-out' || (details.reason === 'outside-press' && details.event.target instanceof Element && details.event.target.closest(KEEPS_OPEN));

        if (!open && !isKept) {
            onClose(details.reason === 'outside-press');
        } else {
            details.cancel();
        }
    };

    return (
        <Sheet open modal={false} onOpenChange={close}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Popup
                    ref={panel}
                    initialFocus={panel}
                    data-slot="record-preview"
                    aria-busy={status === 'loading'}
                    className="fixed inset-y-0 end-0 z-40 flex w-full max-w-4xl flex-col border-s border-gray-200/60 bg-white text-foreground shadow-xl transition duration-200 outline-none data-ending-style:translate-x-10 data-ending-style:opacity-0 data-starting-style:translate-x-10 data-starting-style:opacity-0 dark:border-white/10 dark:bg-gray-900"
                >
                    <Header place={answer?.place ?? null} recordUrl={answer?.page.record.url} onMove={onMove} strings={answer?.strings} />
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        {answer ? (
                            <OwnStrings value={answer.strings}>
                                <Content key={answer.page.record.id} page={answer.page} icon={icon} />
                            </OwnStrings>
                        ) : (
                            <div className="p-6">
                                <SheetTitle className="sr-only">{t('ui.preview')}</SheetTitle>
                                {status === 'failed' ? <LoadFailed onRetry={read} /> : <Skeleton rows={6} />}
                            </div>
                        )}
                    </div>
                </DialogPrimitive.Popup>
            </DialogPrimitive.Portal>
        </Sheet>
    );
}

function Header({ place, recordUrl, strings, onMove }: { place: Place | null; recordUrl?: string; strings?: Strings; onMove: Props['onMove'] }) {
    const t = useStrings();

    return (
        <header className="flex h-(--topbar-height) shrink-0 items-center gap-2 border-b border-gray-200/60 px-3 dark:border-white/10">
            <SheetClose render={<Button variant="outline" size="icon-sm" tabIndex={0} aria-label={t('ui.close')} title={t('ui.close')} className={headerButton} />}>
                <X className={headerIcon} />
            </SheetClose>
            {strings && (
                <OwnStrings value={strings}>
                    {place && <Steps place={place} onMove={onMove} />}
                    {recordUrl && <OpenRecord url={recordUrl} />}
                </OwnStrings>
            )}
        </header>
    );
}

const headerButton = 'pointer-coarse:size-11';

const headerIcon = 'text-muted-foreground group-hover/button:text-foreground';

function Steps({ place, onMove }: { place: Place; onMove: Props['onMove'] }) {
    const t = useStrings();

    const step = (Icon: LucideIcon, label: string, id: string | null, position: number) => (
        <Button variant="outline" size="icon-sm" tabIndex={0} aria-label={label} title={label} disabled={id === null} className={headerButton} onClick={() => id && onMove({ id, position })}>
            <Icon className={headerIcon} />
        </Button>
    );

    return (
        <>
            {step(ChevronUp, t('record.preview.previous'), place.previous, place.position - 1)}
            {step(ChevronDown, t('record.preview.next'), place.next, place.position + 1)}
            <span className="ms-2 truncate text-sm text-muted-foreground tabular-nums">{place.label}</span>
        </>
    );
}

function OpenRecord({ url }: { url: string }) {
    const t = useStrings();
    const label = t('record.actions.open_record');

    return (
        <ButtonLink variant="outline" size="icon-sm" href={url} aria-label={label} title={label} className={`ms-auto ${headerButton}`}>
            <Maximize2 className={`size-3 ${headerIcon}`} />
        </ButtonLink>
    );
}

function Content({ page, icon }: { page: Page; icon: string }) {
    const t = useStrings();
    const [open, setOpen] = useState(OVERVIEW);
    const { record, can, tabs, lateBadges } = page;

    return (
        <>
            <div className="flex items-center justify-between gap-3 px-6 pt-5 pb-5">
                <SheetTitle className="min-w-0 text-xl font-semibold tracking-tight">
                    <RecordChip name={record.name} image={record.image} icon={icon} shape={record.shape} size="lg" />
                </SheetTitle>
                {can.autofill && (
                    <Button variant="outline" tabIndex={0} onClick={() => openAutofill({ record: record.id })}>
                        <Sparkles />
                        {t('ui.autofill')}
                    </Button>
                )}
            </div>
            <Tabs record={record} can={can} tabs={tabs} lateBadges={lateBadges} open={open} onOpen={setOpen} overview={<Overview page={page} onTab={setOpen} />} />
        </>
    );
}
